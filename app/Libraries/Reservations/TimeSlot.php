<?php

namespace App\Libraries\Reservations;

use CodeIgniter\I18n\Time;

/** 預約的時段規則：08:00–22:00，以 1 小時為單位，一律用台北時間。 */
final class TimeSlot
{
    public const TIMEZONE   = 'Asia/Taipei';
    public const OPEN_HOUR  = 8;
    public const CLOSE_HOUR = 22;

    /** 最多可預約幾天內的時段。 */
    public const MAX_DAYS_AHEAD = 90;

    public static function now(): Time
    {
        return Time::now(self::TIMEZONE);
    }

    public static function hourToTime(int $hour): string
    {
        return sprintf('%02d:00:00', $hour);
    }

    /** 把 HH:MM 或 HH:MM:SS 統一成 HH:MM:SS，SQL 字串比較才一致。 */
    public static function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time . ':00' : $time;
    }

    public static function short(string $time): string
    {
        return substr($time, 0, 5);
    }

    /**
     * 網址參數的 ID：只接受純正整數字串，其他一律 0（當作沒帶）。
     * 不用 (int) 轉型，因為 (int) '1 OR 1=1' 會變成 1。
     */
    public static function positiveInt(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    public static function isValidDate(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y);
    }
}
