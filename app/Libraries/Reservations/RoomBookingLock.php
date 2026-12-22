<?php

namespace App\Libraries\Reservations;

/**
 * 佔用教室時段的寫入排隊一個一個處理（檔案鎖）。預約送出和排課新增／修改／拖曳共用同一把鎖。
 *
 * 不排隊時兩個請求同時搶同一間、同一時段：兩邊都先查到「沒人用」再寫入。
 * MySQL 會兩筆都成功（重複佔用）；SQLite 會互相卡住，其中一方 500「database is locked」。
 * 排課和預約也要共用：不然老師排課和會員預約同一瞬間送出，一樣會撞在一起。
 * 只鎖「檢查衝突＋寫入」這一步，查詢、審核不受影響。部署成多台伺服器時要改用資料庫的鎖。
 */
final class RoomBookingLock
{
    public const FILE = 'reservations-booking.lock';

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public static function run(callable $work)
    {
        $handle = @fopen(WRITEPATH . self::FILE, 'c');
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
}
