<?php

namespace App\Libraries\Reservations;

use App\Models\ItemModel;
use App\Models\ReservationItemModel;
use App\Models\ReservationLogModel;
use App\Models\ReservationModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * 預約流程。所有寫入都經過這裡：欄位由程式組出（不直接存表單）、
 * 狀態只能照流程轉換、每次變更都寫一筆 reservation_logs。
 * 成功和被擋下的操作都寫進操作紀錄（AuditLog），並依原因分等級。
 *
 * pending ─▶ approved ─▶ checked_out ─▶ returned
 *    ├──▶ rejected（管理員退件，需填原因）
 *    └──▶ cancelled（本人取消，只限待審）
 */
class ReservationService
{
    /** 每人同時最多幾筆待審預約，避免洗單佔用時段。 */
    public const MAX_PENDING_PER_USER = 5;

    /** 每項物品一次最多借幾個。 */
    public const MAX_ITEM_QTY = 20;

    public const MAX_PURPOSE_LENGTH = 200;
    public const MAX_COMMENT_LENGTH = 200;

    /** 目標狀態 => 允許的原狀態、記錄處理人與時間的欄位。 */
    private const TRANSITIONS = [
        'approved'    => ['from' => 'pending', 'by' => 'reviewed_by', 'at' => 'reviewed_at'],
        'rejected'    => ['from' => 'pending', 'by' => 'reviewed_by', 'at' => 'reviewed_at'],
        'checked_out' => ['from' => 'approved', 'by' => 'checked_out_by', 'at' => 'checked_out_at'],
        'returned'    => ['from' => 'checked_out', 'by' => 'returned_by', 'at' => 'returned_at'],
        'cancelled'   => ['from' => 'pending', 'by' => null, 'at' => null],
    ];

    private BaseConnection $db;
    private ReservationModel $reservations;
    private ReservationItemModel $reservationItems;
    private ReservationLogModel $logs;
    private ItemModel $items;
    private RoomDirectory $rooms;
    private ReservationAvailability $availability;
    private AuditLog $audit;

    public function __construct(?BaseConnection $db = null, ?RoomDirectory $rooms = null, ?ReservationAvailability $availability = null)
    {
        $this->db               = $db ?? db_connect();
        $this->reservations     = new ReservationModel($this->db);
        $this->reservationItems = new ReservationItemModel($this->db);
        $this->logs             = new ReservationLogModel($this->db);
        $this->items            = new ItemModel($this->db);
        $this->rooms            = $rooms ?? new RoomDirectory($this->db);
        $this->availability     = $availability ?? new ReservationAvailability($this->db);
        $this->audit            = new AuditLog($this->db);
    }

    /**
     * 送出預約，成功回傳預約 ID。
     *
     * @param array<string, mixed> $input room_id, date, start_period, end_period（節次代碼，含頭含尾）, purpose, items[物品ID]=數量
     *
     * @throws ReservationException
     */
    public function create(int $userId, array $input, ?string $ip = null): int
    {
        try {
            return $this->oneAtATime(fn (): int => $this->tryCreate($userId, $input, $ip));
        } catch (ReservationException $e) {
            // 被擋下的申請：只記原因、教室、時段，不記使用者填的用途
            $this->audit->record($this->snapshot(self::inputSnapshot($input)) + [
                'level'      => 'warning',
                'category'   => 'blocked',
                'event'      => 'booking_blocked',
                'reasons'    => $e->reasons,
                'actor_id'   => $userId,
                'message'    => '申請被擋：' . implode(' ', $e->messages),
                'ip_address' => $ip,
            ]);

            throw $e;
        }
    }

    /**
     * 送出預約排隊一個一個處理（檔案鎖）。
     *
     * 不排隊時兩個人同時搶同一間、同一節：兩邊都先查到「沒人借」再寫入。
     * MySQL 會兩筆都成功（重複借出）；SQLite 會互相卡住，其中一方 500「database is locked」
     * （2026-12-13 用兩個伺服器同時送出 24 輪實測：24 輪都有一方 500）。
     * 只鎖送出預約這一步，查詢、審核不受影響。部署成多台伺服器時要改用資料庫的鎖。
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function oneAtATime(callable $work)
    {
        $handle = @fopen(WRITEPATH . 'reservations-booking.lock', 'c');
        if ($handle === false) {
            return $work();
        }

        try {
            flock($handle, LOCK_EX);

            return $work();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function tryCreate(int $userId, array $input, ?string $ip): int
    {
        [$data, $wanted] = $this->validateRequest($input);

        if ($this->reservations->where('user_id', $userId)->where('status', 'pending')->countAllResults() >= self::MAX_PENDING_PER_USER) {
            throw new ReservationException([sprintf('您已有 %d 筆待審核的預約，請等審核後再申請。', self::MAX_PENDING_PER_USER)], ['pending_limit']);
        }

        $now = TimeSlot::now()->toDateTimeString();
        $this->db->transException(true)->transStart();
        // SQLite：交易先讀後寫時，遇到別人正在寫入不會等，直接「database is locked」。
        // 先做一個不改任何資料的寫入，一開始就拿到寫入權（等同 BEGIN IMMEDIATE），之後才查空位。
        $this->db->table('reservations')->where('id', 0)->update(['updated_at' => $now]);

        [$roomMessages, $reasons] = $this->availability->roomProblems($data['room_id'], $data['date'], $data['start_time'], $data['end_time']);
        $stockMessages            = $this->availability->stockShortageMessages($wanted, $data['date'], $data['start_time'], $data['end_time']);
        if ($stockMessages !== []) {
            $reasons[] = 'stock_short';
        }
        if ($roomMessages !== [] || $stockMessages !== []) {
            $this->db->transRollback();
            throw new ReservationException(array_merge($roomMessages, $stockMessages), $reasons);
        }

        $id = (int) $this->reservations->insert($data + [
            'user_id'    => $userId,
            'status'     => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ($wanted as $itemId => $qty) {
            $this->reservationItems->insert(['reservation_id' => $id, 'item_id' => $itemId, 'qty' => $qty]);
        }
        $this->log($data + ['id' => $id], 'created', null, 'pending', $userId, null, $ip, $now);

        $this->db->transComplete();

        return $id;
    }

    /** 本人取消自己的待審預約。不是本人的預約一律當作不存在。 */
    public function cancel(int $userId, int $id, ?string $ip = null): void
    {
        $this->transition($id, 'cancelled', $userId, null, $ip, $userId);
    }

    public function approve(int $adminId, int $id, ?string $comment = null, ?string $ip = null): void
    {
        $this->transition($id, 'approved', $adminId, $comment, $ip);
    }

    public function reject(int $adminId, int $id, ?string $comment, ?string $ip = null): void
    {
        $this->transition($id, 'rejected', $adminId, (string) $comment, $ip);
    }

    public function checkOut(int $adminId, int $id, ?string $ip = null): void
    {
        $this->transition($id, 'checked_out', $adminId, null, $ip);
    }

    public function markReturned(int $adminId, int $id, ?string $ip = null): void
    {
        $this->transition($id, 'returned', $adminId, null, $ip);
    }

    /**
     * @param int|null $ownerId 有值時只允許處理這位使用者自己的預約
     *
     * @throws ReservationException|PageNotFoundException
     */
    private function transition(int $id, string $to, int $actorId, ?string $comment, ?string $ip, ?int $ownerId = null): void
    {
        $rule    = self::TRANSITIONS[$to];
        $current = $this->reservations->find($id);
        if ($current === null) {
            throw PageNotFoundException::forPageNotFound('找不到這筆預約。');
        }
        $blocked = function (string $level, string $event, array $reasons, string $message) use ($current, $actorId, $ip, $to): void {
            $this->audit->record($this->snapshot($current) + [
                'level'      => $level,
                'category'   => $level === 'danger' ? 'access' : 'blocked',
                'event'      => $event,
                'reasons'    => $reasons,
                'actor_id'   => $actorId,
                'message'    => sprintf('想%s預約 #%d：%s', ReservationLogModel::ACTION_LABELS[$to], (int) $current['id'], $message),
                'ip_address' => $ip,
            ]);
        };
        // 處理別人的預約：對外一律當作不存在，但紀錄要標成異常
        if ($ownerId !== null && (int) $current['user_id'] !== $ownerId) {
            $blocked('danger', 'forbidden_action', ['not_owner'], '這筆預約不是本人的。');
            throw PageNotFoundException::forPageNotFound('找不到這筆預約。');
        }

        $comment = $comment === null ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            $blocked('warning', 'action_blocked', ['invalid_input'], '意見超過字數。');
            throw new ReservationException([sprintf('意見最多 %d 字。', self::MAX_COMMENT_LENGTH)]);
        }
        // 職責分離：申請人不能審核自己的申請（管理員自己借也要由另一位管理員審）。畫面不會給這個按鈕，送得出來就是異常。
        if (in_array($to, ['approved', 'rejected'], true) && (int) $current['user_id'] === $actorId) {
            $blocked('danger', 'forbidden_action', ['self_review'], '審核自己的申請。');
            throw new ReservationException(['不能審核自己的申請，請由其他管理員處理。'], ['self_review']);
        }
        if ($current['status'] !== $rule['from']) {
            $message = sprintf(
                '這筆預約目前是「%s」，不能%s。',
                ReservationModel::STATUS_LABELS[$current['status']] ?? $current['status'],
                ReservationLogModel::ACTION_LABELS[$to],
            );
            // 曾經是可以處理的狀態 → 畫面過期或重複送出；從來沒到過 → 有人自己組請求
            if ($this->wasEverIn($current, $rule['from'])) {
                $blocked('warning', 'action_blocked', ['stale'], $message);
                throw new ReservationException([$message], ['stale']);
            }
            $blocked('danger', 'invalid_transition', ['never_in_state'], $message);
            throw new ReservationException([$message], ['never_in_state']);
        }
        if ($to === 'rejected' && $comment === '') {
            $blocked('warning', 'action_blocked', ['comment_required'], '退件沒有填原因。');
            throw new ReservationException(['退件請填寫原因。'], ['comment_required']);
        }
        if ($to === 'approved') {
            try {
                $this->assertStillAvailable($current);
            } catch (ReservationException $e) {
                $blocked('warning', 'action_blocked', $e->reasons, implode(' ', $e->messages));
                throw $e;
            }
        }

        $now     = TimeSlot::now()->toDateTimeString();
        $changes = ['status' => $to, 'updated_at' => $now];
        if ($rule['by'] !== null) {
            $changes[$rule['by']] = $actorId;
            $changes[$rule['at']] = $now;
        }
        if (in_array($to, ['approved', 'rejected'], true)) {
            $changes['review_comment'] = $comment === '' ? null : $comment;
        }

        $this->db->transException(true)->transStart();
        // 帶上原狀態當條件：兩個人同時操作時只有一個會成功。
        $this->db->table('reservations')->where('id', $id)->where('status', $rule['from'])->update($changes);
        if ($this->db->affectedRows() !== 1) {
            $this->db->transRollback();
            $blocked('warning', 'action_blocked', ['race'], '同時有其他人處理這筆預約。');
            throw new ReservationException(['這筆預約剛被其他人處理過，請重新整理後再試。'], ['race']);
        }
        $this->log($current, $to, $rule['from'], $to, $actorId, $comment === '' ? null : $comment, $ip, $now);
        $this->db->transComplete();
    }

    /** 這筆預約是否曾經處於某個狀態（所有預約都從待審開始）。 */
    private function wasEverIn(array $reservation, string $status): bool
    {
        return $status === 'pending'
            || $this->logs->where('reservation_id', (int) $reservation['id'])->where('to_status', $status)->countAllResults() > 0;
    }

    /** 核准前再檢查一次：送出後可能新增了課程，或庫存被調低。 */
    private function assertStillAvailable(array $reservation): void
    {
        $id     = (int) $reservation['id'];
        $wanted = [];
        foreach ($this->reservationItems->where('reservation_id', $id)->findAll() as $row) {
            $wanted[(int) $row['item_id']] = (int) $row['qty'];
        }

        [$roomMessages, $reasons] = $this->availability->roomProblems((int) $reservation['room_id'], $reservation['date'], $reservation['start_time'], $reservation['end_time'], $id);
        $stockMessages            = $this->availability->stockShortageMessages($wanted, $reservation['date'], $reservation['start_time'], $reservation['end_time'], $id);
        if ($stockMessages !== []) {
            $reasons[] = 'stock_short';
        }
        if ($roomMessages !== [] || $stockMessages !== []) {
            throw new ReservationException(array_merge(['無法核准：'], $roomMessages, $stockMessages), $reasons);
        }
    }

    /**
     * 驗證並整理表單，只取出允許的欄位。
     *
     * @return array{0: array{room_id: int, date: string, start_time: string, end_time: string, purpose: string}, 1: array<int, int>}
     *
     * @throws ReservationException
     */
    private function validateRequest(array $input): array
    {
        $errors  = [];
        $reasons = [];

        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($roomId === false) {
            $errors[]  = '請選擇教室。';
            $reasons[] = 'invalid_room';
        } elseif (! $this->rooms->exists($roomId)) {
            $errors[]  = '找不到這間教室。';
            $reasons[] = 'invalid_room';
        }

        [$window, $problems] = TimeSlot::checkWindow($input['date'] ?? null, $input['start_period'] ?? null, $input['end_period'] ?? null);
        array_push($errors, ...array_values($problems));
        array_push($reasons, ...array_keys($problems));

        $purpose = is_string($input['purpose'] ?? null) ? trim($input['purpose']) : '';   // 被改成陣列時當作沒填
        if ($purpose === '') {
            $errors[]  = '請填寫用途。';
            $reasons[] = 'invalid_input';
        } elseif (mb_strlen($purpose) > self::MAX_PURPOSE_LENGTH) {
            $errors[]  = sprintf('用途最多 %d 字。', self::MAX_PURPOSE_LENGTH);
            $reasons[] = 'invalid_input';
        }

        $before = count($errors);
        $wanted = $this->parseItems($input['items'] ?? [], $errors);
        if (count($errors) > $before) {
            $reasons[] = 'invalid_input';
        }

        if ($errors !== []) {
            throw new ReservationException($errors, array_values(array_unique($reasons)));
        }

        return [[
            'room_id'    => $roomId,
            'date'       => $window['date'],
            'start_time' => $window['start'],
            'end_time'   => $window['end'],
            'purpose'    => $purpose,
        ], $wanted];
    }

    /**
     * @param list<string> $errors
     *
     * @return array<int, int> 物品 ID => 數量（只含數量大於 0 的）
     */
    private function parseItems(mixed $raw, array &$errors): array
    {
        if (! is_array($raw)) {
            $errors[] = '物品資料格式不正確。';

            return [];
        }

        $wanted = [];
        foreach ($raw as $itemId => $qty) {
            if ($qty === '' || $qty === null) {
                continue;
            }
            $itemId = filter_var($itemId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty    = filter_var($qty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_ITEM_QTY]]);
            if ($itemId === false || $qty === false) {
                $errors[] = sprintf('物品數量需是 0 到 %d 的整數。', self::MAX_ITEM_QTY);

                return [];
            }
            if ($qty > 0) {
                $wanted[$itemId] = $qty;
            }
        }

        if ($wanted !== [] && count($this->items->find(array_keys($wanted))) !== count($wanted)) {
            $errors[] = '選擇的物品不存在。';

            return [];
        }

        return $wanted;
    }

    /** 單筆預約的處理歷程（reservation_logs），同時寫一筆操作紀錄。 */
    private function log(array $reservation, string $action, ?string $from, string $to, int $actorId, ?string $comment, ?string $ip, string $at): void
    {
        $this->logs->insert([
            'reservation_id' => (int) $reservation['id'],
            'action'         => $action,
            'from_status'    => $from,
            'to_status'      => $to,
            'actor_id'       => $actorId,
            'comment'        => $comment,
            'ip_address'     => $ip === null ? null : substr($ip, 0, 45),
            'created_at'     => $at,
        ]);
        $this->audit->record($this->snapshot($reservation) + [
            'level'      => in_array($action, ['rejected', 'cancelled'], true) ? 'warning' : 'info',
            'category'   => 'reservation',
            'event'      => $action,
            'actor_id'   => $actorId,
            'message'    => ReservationLogModel::ACTION_LABELS[$action] . ($comment ? '：' . $comment : ''),
            'ip_address' => $ip,
        ]);
    }

    /** 操作紀錄要記的預約資訊：哪一筆、哪間教室、哪個時段（不含用途）。 */
    private function snapshot(array $reservation): array
    {
        return [
            'reservation_id' => isset($reservation['id']) ? (int) $reservation['id'] : null,
            'room_id'        => isset($reservation['room_id']) ? (int) $reservation['room_id'] : null,
            'date'           => $reservation['date'] ?? null,
            'start_time'     => $reservation['start_time'] ?? null,
            'end_time'       => $reservation['end_time'] ?? null,
        ];
    }

    /** 被擋下的申請：表單裡格式正確的部分才記下來。 */
    private static function inputSnapshot(array $input): array
    {
        $from = $input['start_period'] ?? null;
        $to   = $input['end_period'] ?? null;
        $room = TimeSlot::positiveInt($input['room_id'] ?? null);

        return [
            'room_id'    => $room > 0 ? $room : null,
            'date'       => TimeSlot::isValidDate($input['date'] ?? null) ? $input['date'] : null,
            'start_time' => TimeSlot::isPeriod($from) ? TimeSlot::periodStart($from) : null,
            'end_time'   => TimeSlot::isPeriod($to) ? TimeSlot::periodEnd($to) : null,
        ];
    }
}
