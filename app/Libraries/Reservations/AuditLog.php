<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * 管理員的操作紀錄：寫入 reservation_audit_logs，借用管理的「操作紀錄」頁讀取。
 *
 * 等級（level）
 *   info    一般：正常流程（送出、核准、領用、歸還、器材新增修改）
 *   warning 注意：退件、取消、申請被擋（分原因）、畫面過期或同時操作、庫存調得比已借出還少
 *   danger  異常：越權（非管理員進管理頁、處理別人的預約、審自己的申請）、不可能發生的狀態變更
 *
 * 隱私：被擋下的申請只記原因代碼、教室、時段，不記使用者填的用途。
 * 寫紀錄失敗不能讓使用者的操作跟著失敗（例如還沒跑 migration），只寫系統 log。
 */
final class AuditLog
{
    public const TABLE = 'reservation_audit_logs';

    public const LEVELS = ['info' => '一般', 'warning' => '注意', 'danger' => '異常'];

    public const CATEGORIES = [
        'reservation' => '預約流程',
        'blocked'     => '被擋下的操作',
        'access'      => '權限',
        'item'        => '器材',
    ];

    public const EVENTS = [
        'created'            => '送出申請',
        'approved'           => '核准',
        'rejected'           => '退件',
        'checked_out'        => '領用',
        'returned'           => '歸還',
        'cancelled'          => '取消',
        'booking_blocked'    => '申請被擋',
        'action_blocked'     => '處理被擋',
        'forbidden_page'     => '闖入管理頁',
        'rate_limited'       => '操作太頻繁',
        'forbidden_action'   => '越權操作',
        'invalid_transition' => '不合流程的狀態變更',
        'item_created'       => '新增器材',
        'item_updated'       => '修改器材',
    ];

    /** 原因代碼：被擋下的操作用來細分「為什麼」 */
    public const REASONS = [
        'room_booked'        => '時段已被預約',
        'course_conflict'    => '撞課',
        'stock_short'        => '器材不足',
        'pending_limit'      => '待審超過上限',
        'past_time'          => '時段已過',
        'too_far'            => '超過可預約天數',
        'invalid_date'       => '日期錯誤',
        'invalid_time'       => '時段錯誤',
        'invalid_room'       => '教室不存在',
        'invalid_input'      => '欄位錯誤',
        'comment_required'   => '退件未填原因',
        'stale'              => '已被處理（畫面過期或重複送出）',
        'race'               => '兩人同時處理',
        'not_owner'          => '不是本人的預約',
        'self_review'        => '審核自己的申請',
        'not_staff'          => '沒有管理權限',
        'never_in_state'     => '狀態不可能走到這一步',
        'stock_below_booked' => '庫存少於已借出',
        'too_many'           => '超過次數限制',
    ];

    private const FIELDS = ['level', 'category', 'event', 'reasons', 'actor_id', 'reservation_id', 'item_id', 'room_id', 'date', 'start_time', 'end_time', 'message', 'method', 'path', 'ip_address'];

    private BaseConnection $db;

    private static ?bool $tableReady = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * 寫一筆紀錄。$entry 至少要有 level、category、event、message。
     * reasons 可以給陣列；date／時間沒給就是空的。
     *
     * @param array<string, mixed> $entry
     */
    public function record(array $entry): void
    {
        try {
            if (! $this->ready()) {
                return;
            }
            $row = array_intersect_key($entry, array_flip(self::FIELDS));
            if (isset($row['reasons']) && is_array($row['reasons'])) {
                $row['reasons'] = $row['reasons'] === [] ? null : implode(',', array_unique($row['reasons']));
            }
            // 換行與控制字元換成空白：使用者輸入的內容（教室名、器材名、網址）不能偽造出假的紀錄行
            $row['message']    = mb_substr(self::oneLine((string) ($row['message'] ?? '')), 0, 500);
            $row['path']       = isset($row['path']) ? mb_substr(self::oneLine((string) $row['path']), 0, 255) : null;
            $row['ip_address'] = isset($row['ip_address']) ? substr((string) $row['ip_address'], 0, 45) : null;
            $row['created_at'] = TimeSlot::now()->toDateTimeString();
            $this->db->table(self::TABLE)->insert($row);
        } catch (Throwable $e) {
            log_message('error', '[reservations] 操作紀錄寫入失敗：{msg}', ['msg' => $e->getMessage()]);
        }
    }

    public static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $text));
    }

    /** 原因代碼轉成中文，給畫面用 */
    public static function reasonLabels(?string $reasons): array
    {
        if ($reasons === null || $reasons === '') {
            return [];
        }

        return array_map(static fn (string $code) => self::REASONS[$code] ?? $code, explode(',', $reasons));
    }

    private function ready(): bool
    {
        if (self::$tableReady !== true) {
            $this->db->resetDataCache();
            self::$tableReady = $this->db->tableExists(self::TABLE) ? true : null;
        }

        return self::$tableReady === true;
    }
}
