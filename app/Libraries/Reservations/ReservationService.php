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

    public function __construct(?BaseConnection $db = null, ?RoomDirectory $rooms = null, ?ReservationAvailability $availability = null)
    {
        $this->db               = $db ?? db_connect();
        $this->reservations     = new ReservationModel($this->db);
        $this->reservationItems = new ReservationItemModel($this->db);
        $this->logs             = new ReservationLogModel($this->db);
        $this->items            = new ItemModel($this->db);
        $this->rooms            = $rooms ?? new RoomDirectory($this->db);
        $this->availability     = $availability ?? new ReservationAvailability($this->db);
    }

    /**
     * 送出預約，成功回傳預約 ID。
     *
     * @param array<string, mixed> $input room_id, date, start_hour, end_hour, purpose, items[物品ID]=數量
     *
     * @throws ReservationException
     */
    public function create(int $userId, array $input, ?string $ip = null): int
    {
        [$data, $wanted] = $this->validateRequest($input);

        if ($this->reservations->where('user_id', $userId)->where('status', 'pending')->countAllResults() >= self::MAX_PENDING_PER_USER) {
            throw new ReservationException([sprintf('您已有 %d 筆待審核的預約，請等審核後再申請。', self::MAX_PENDING_PER_USER)]);
        }

        $now = TimeSlot::now()->toDateTimeString();
        $this->db->transException(true)->transStart();

        $problems = array_merge(
            $this->availability->roomConflictMessages($data['room_id'], $data['date'], $data['start_time'], $data['end_time']),
            $this->availability->stockShortageMessages($wanted, $data['date'], $data['start_time'], $data['end_time']),
        );
        if ($problems !== []) {
            $this->db->transRollback();
            throw new ReservationException($problems);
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
        $this->log($id, 'created', null, 'pending', $userId, null, $ip, $now);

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
        if (trim((string) $comment) === '') {
            throw new ReservationException(['退件請填寫原因。']);
        }
        $this->transition($id, 'rejected', $adminId, $comment, $ip);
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
        if ($current === null || ($ownerId !== null && (int) $current['user_id'] !== $ownerId)) {
            throw PageNotFoundException::forPageNotFound('找不到這筆預約。');
        }

        $comment = $comment === null ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            throw new ReservationException([sprintf('意見最多 %d 字。', self::MAX_COMMENT_LENGTH)]);
        }
        // 職責分離：申請人不能審核自己的申請（管理員自己借也要由另一位管理員審）
        if (in_array($to, ['approved', 'rejected'], true) && (int) $current['user_id'] === $actorId) {
            throw new ReservationException(['不能審核自己的申請，請由其他管理員處理。']);
        }
        if ($current['status'] !== $rule['from']) {
            throw new ReservationException([sprintf(
                '這筆預約目前是「%s」，不能%s。',
                ReservationModel::STATUS_LABELS[$current['status']] ?? $current['status'],
                ReservationLogModel::ACTION_LABELS[$to],
            )]);
        }
        if ($to === 'approved') {
            $this->assertStillAvailable($current);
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
            throw new ReservationException(['這筆預約剛被其他人處理過，請重新整理後再試。']);
        }
        $this->log($id, $to, $rule['from'], $to, $actorId, $comment === '' ? null : $comment, $ip, $now);
        $this->db->transComplete();
    }

    /** 核准前再檢查一次：送出後可能新增了課程，或庫存被調低。 */
    private function assertStillAvailable(array $reservation): void
    {
        $id     = (int) $reservation['id'];
        $wanted = [];
        foreach ($this->reservationItems->where('reservation_id', $id)->findAll() as $row) {
            $wanted[(int) $row['item_id']] = (int) $row['qty'];
        }

        $problems = array_merge(
            $this->availability->roomConflictMessages((int) $reservation['room_id'], $reservation['date'], $reservation['start_time'], $reservation['end_time'], $id),
            $this->availability->stockShortageMessages($wanted, $reservation['date'], $reservation['start_time'], $reservation['end_time'], $id),
        );
        if ($problems !== []) {
            throw new ReservationException(array_merge(['無法核准：'], $problems));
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
        $errors = [];

        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($roomId === false) {
            $errors[] = '請選擇教室。';
        } elseif (! $this->rooms->exists($roomId)) {
            $errors[] = '找不到這間教室。';
        }

        $date = $input['date'] ?? null;
        if (! TimeSlot::isValidDate($date)) {
            $errors[] = '請選擇正確的日期。';
            $date = null;
        }

        $hourRange = ['options' => ['min_range' => TimeSlot::OPEN_HOUR, 'max_range' => TimeSlot::CLOSE_HOUR]];
        $startHour = filter_var($input['start_hour'] ?? null, FILTER_VALIDATE_INT, $hourRange);
        $endHour   = filter_var($input['end_hour'] ?? null, FILTER_VALIDATE_INT, $hourRange);
        if ($startHour === false || $endHour === false || $endHour <= $startHour) {
            $errors[] = sprintf('時段需在 %02d:00–%02d:00 之間，且結束時間要晚於開始時間。', TimeSlot::OPEN_HOUR, TimeSlot::CLOSE_HOUR);
        } elseif ($date !== null) {
            $now   = TimeSlot::now();
            $start = $date . ' ' . TimeSlot::hourToTime($startHour);
            if ($start <= $now->toDateTimeString()) {
                $errors[] = '不能預約已經開始或過去的時段。';
            } elseif ($date > $now->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString()) {
                $errors[] = sprintf('最多只能預約 %d 天內的時段。', TimeSlot::MAX_DAYS_AHEAD);
            }
        }

        $purpose = trim((string) ($input['purpose'] ?? ''));
        if ($purpose === '') {
            $errors[] = '請填寫用途。';
        } elseif (mb_strlen($purpose) > self::MAX_PURPOSE_LENGTH) {
            $errors[] = sprintf('用途最多 %d 字。', self::MAX_PURPOSE_LENGTH);
        }

        $wanted = $this->parseItems($input['items'] ?? [], $errors);

        if ($errors !== []) {
            throw new ReservationException($errors);
        }

        return [[
            'room_id'    => $roomId,
            'date'       => $date,
            'start_time' => TimeSlot::hourToTime($startHour),
            'end_time'   => TimeSlot::hourToTime($endHour),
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

    private function log(int $reservationId, string $action, ?string $from, string $to, int $actorId, ?string $comment, ?string $ip, string $at): void
    {
        $this->logs->insert([
            'reservation_id' => $reservationId,
            'action'         => $action,
            'from_status'    => $from,
            'to_status'      => $to,
            'actor_id'       => $actorId,
            'comment'        => $comment,
            'ip_address'     => $ip === null ? null : substr($ip, 0, 45),
            'created_at'     => $at,
        ]);
    }
}
