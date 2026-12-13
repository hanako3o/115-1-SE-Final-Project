<?php

namespace App\Libraries\Reservations;

use CodeIgniter\I18n\Time;

/**
 * 預約的時段規則：以學校的節次為單位（a 08:10 … m 22:20），可以連續借好幾節，一律用台北時間。
 * 連續借好幾節時，中間的下課時間也算在內（借 b–c 節存成 09:10–11:00）。
 */
final class TimeSlot
{
    public const TIMEZONE = 'Asia/Taipei';

    /**
     * 開放借用的節次：代碼 => [開始, 結束]，依時間排序。
     * 學校另有 x（06:10）、y（07:10）兩節，太早不開放借用。
     * 中午 z 節到 13:00，下午 e 節 13:30 才開始。
     */
    public const PERIODS = [
        'a' => ['08:10', '09:00'],
        'b' => ['09:10', '10:00'],
        'c' => ['10:10', '11:00'],
        'd' => ['11:10', '12:00'],
        'z' => ['12:10', '13:00'],
        'e' => ['13:30', '14:20'],
        'f' => ['14:30', '15:20'],
        'g' => ['15:30', '16:20'],
        'h' => ['16:30', '17:20'],
        'i' => ['17:30', '18:20'],
        'j' => ['18:30', '19:20'],
        'k' => ['19:30', '20:20'],
        'l' => ['20:30', '21:20'],
        'm' => ['21:30', '22:20'],
    ];

    /** 最多可預約幾天內的時段。 */
    public const MAX_DAYS_AHEAD = 90;

    public static function now(): Time
    {
        return Time::now(self::TIMEZONE);
    }

    /** 第一節開始、最後一節結束（HH:MM） */
    public static function openTime(): string
    {
        return self::PERIODS[array_key_first(self::PERIODS)][0];
    }

    public static function closeTime(): string
    {
        return self::PERIODS[array_key_last(self::PERIODS)][1];
    }

    public static function isPeriod(mixed $code): bool
    {
        return is_string($code) && array_key_exists($code, self::PERIODS);
    }

    /** 節次在一天裡的順序（0 起算），不是節次時回傳 -1 */
    public static function periodIndex(mixed $code): int
    {
        $index = self::isPeriod($code) ? array_search($code, array_keys(self::PERIODS), true) : false;

        return $index === false ? -1 : $index;
    }

    public static function periodStart(string $code): string
    {
        return self::PERIODS[$code][0] . ':00';
    }

    public static function periodEnd(string $code): string
    {
        return self::PERIODS[$code][1] . ':00';
    }

    /**
     * 某個時間點對應的節次：在某節上課中就是那一節，在下課時間就是下一節；最後一節之後回傳 null。
     * 週視圖點空白格、舊網址帶 start_hour 時用。
     */
    public static function periodAt(string $time): ?string
    {
        $time = substr(self::normalize($time), 0, 5);
        foreach (self::PERIODS as $code => [, $end]) {
            if ($time < $end) {
                return $code;
            }
        }

        return null;
    }

    /**
     * 存在資料庫的起訖時間換成畫面文字：剛好對上節次就是「b–c 節 09:10–11:00」，
     * 對不上（舊的整點資料、排課的任意時間）就只顯示時間。
     */
    public static function rangeText(string $start, string $end): string
    {
        $start = substr(self::normalize($start), 0, 5);
        $end   = substr(self::normalize($end), 0, 5);
        $from  = $to = null;
        foreach (self::PERIODS as $code => [$a, $b]) {
            $from = $a === $start ? $code : $from;
            $to   = $b === $end ? $code : $to;
        }
        if ($from === null || $to === null || self::periodIndex($to) < self::periodIndex($from)) {
            return $start . '–' . $end;
        }

        return ($from === $to ? $from : $from . '–' . $to) . ' 節 ' . $start . '–' . $end;
    }

    /** 給畫面看的節次範圍，例如「b–c 節（09:10–11:00）」 */
    public static function periodLabel(string $from, string $to): string
    {
        $codes = $from === $to ? $from . ' 節' : $from . '–' . $to . ' 節';

        return sprintf('%s（%s–%s）', $codes, self::PERIODS[$from][0], self::PERIODS[$to][1]);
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

    /**
     * 檢查要預約的日期與時段。送出預約與「查這個時段的空位」共用同一套規則。
     *
     * @return array{0: array{date: string, from: string, to: string, start: string, end: string}|null, 1: array<string, string>}
     *               [整理好的值（有錯時是 null；start、end 是 HH:MM:SS）, 原因代碼 => 給使用者看的訊息]
     *               代碼：invalid_date、invalid_time、past_time、too_far
     */
    public static function checkWindow(mixed $date, mixed $fromPeriod, mixed $toPeriod): array
    {
        $problems = [];
        if (! self::isValidDate($date)) {
            $problems['invalid_date'] = '請選擇正確的日期。';
        }

        $from = self::periodIndex($fromPeriod);
        $to   = self::periodIndex($toPeriod);
        if ($from < 0 || $to < 0 || $to < $from) {
            $problems['invalid_time'] = sprintf('請選擇節次（%s–%s，%s–%s），結束的節次不能早於開始的節次。',
                array_key_first(self::PERIODS), array_key_last(self::PERIODS), self::openTime(), self::closeTime());
        } elseif ($problems === []) {
            $now = self::now();
            if ($date . ' ' . self::periodStart($fromPeriod) <= $now->toDateTimeString()) {
                $problems['past_time'] = '不能預約已經開始或過去的時段。';
            } elseif ($date > $now->addDays(self::MAX_DAYS_AHEAD)->toDateString()) {
                $problems['too_far'] = sprintf('最多只能預約 %d 天內的時段。', self::MAX_DAYS_AHEAD);
            }
        }

        return [$problems === [] ? [
            'date'  => $date,
            'from'  => $fromPeriod,
            'to'    => $toPeriod,
            'start' => self::periodStart($fromPeriod),
            'end'   => self::periodEnd($toPeriod),
        ] : null, $problems];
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
