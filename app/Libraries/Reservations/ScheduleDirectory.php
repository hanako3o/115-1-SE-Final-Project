<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Database\BaseConnection;

/**
 * 介接模組三（志願排課）的 schedules 表。預約模組讀課程資料只經過這裡。
 *
 * 依賴欄位：room_id、course_name、schedule_date、day_of_week（1=週一…7=週日，ISO-8601）、
 * start_time、end_time、status。schedule_date 有值代表單次課程；為空時依 day_of_week 每週重複。
 * 已退件或取消的課程不佔用教室。schedules 表不存在時一律回傳空陣列。
 */
class ScheduleDirectory
{
    private const INACTIVE_STATUSES = ['rejected', 'cancelled'];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function isAvailable(): bool
    {
        return $this->db->tableExists('schedules');
    }

    /**
     * 同一間教室、同一天、時段重疊的課程。
     *
     * @return list<array<string, mixed>>
     */
    public function overlapping(int $roomId, string $date, string $start, string $end): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        // 排課表單送來的時間可能是 HH:MM（SQLite 照字串存），不在 SQL 裡比，撈出當天的課後統一補成 HH:MM:SS 再比。
        $start = TimeSlot::normalize($start);
        $end   = TimeSlot::normalize($end);
        $rows  = array_filter(
            $this->onDates($roomId, [$date])->get()->getResultArray(),
            static fn (array $row) => TimeSlot::normalize((string) $row['start_time']) < $end
                && TimeSlot::normalize((string) $row['end_time']) > $start,
        );
        usort($rows, static fn (array $a, array $b) => strcmp(TimeSlot::normalize((string) $a['start_time']), TimeSlot::normalize((string) $b['start_time'])));

        return array_values($rows);
    }

    /**
     * 一段日期內某教室的所有課程，每週重複的課程會展開到每一天。
     *
     * @return list<array{date: string, start_time: string, end_time: string, course_name: string}>
     */
    public function forRange(int $roomId, string $from, string $to): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $dates = [];
        for ($day = strtotime($from); $day < strtotime($to); $day = strtotime('+1 day', $day)) {
            $dates[] = date('Y-m-d', $day);
        }
        if ($dates === []) {
            return [];
        }

        $events = [];
        foreach ($this->onDates($roomId, $dates)->get()->getResultArray() as $row) {
            foreach ($dates as $date) {
                $matches = $row['schedule_date'] !== null
                    ? $row['schedule_date'] === $date
                    : (int) $row['day_of_week'] === (int) date('N', strtotime($date));
                if ($matches) {
                    $events[] = [
                        'date'        => $date,
                        'start_time'  => TimeSlot::normalize((string) $row['start_time']),
                        'end_time'    => TimeSlot::normalize((string) $row['end_time']),
                        'course_name' => (string) $row['course_name'],
                    ];
                }
            }
        }

        return $events;
    }

    /** @param list<string> $dates */
    private function onDates(int $roomId, array $dates)
    {
        $weekdays = array_values(array_unique(array_map(static fn ($d) => (int) date('N', strtotime($d)), $dates)));

        return $this->db->table('schedules')
            ->select('room_id, course_name, schedule_date, day_of_week, start_time, end_time')
            ->where('room_id', $roomId)
            ->whereNotIn('status', self::INACTIVE_STATUSES)
            ->groupStart()
                ->whereIn('schedule_date', $dates)
                ->orGroupStart()
                    ->where('schedule_date', null)
                    ->whereIn('day_of_week', $weekdays)
                ->groupEnd()
            ->groupEnd();
    }
}
