<?php

namespace App\Libraries\Reservations;

use App\Models\ReservationModel;
use CodeIgniter\Database\BaseConnection;

/**
 * 首頁「借用情況」總覽：指定一天，每間教室每一節是空的、有人借、待審核還是在上課。
 *
 * 不用登入就能看，所以只回傳狀態與課程名稱（課程名稱和週視圖一樣公開），不回傳借用人、用途。
 */
class RoomUsageGrid
{
    /** 格子的狀態，排越前面越優先（同一節同時有課和預約時顯示上課）。 */
    public const STATES = ['course', 'booked', 'pending', 'free'];

    public const STATE_LABELS = [
        'course'  => '上課',
        'booked'  => '已借',
        'pending' => '待審',
        'free'    => '可借',
    ];

    /** 已核准、已領用、已歸還都算「已借」；待審核另外標示。退件、取消不佔用。 */
    private const BOOKED_STATUSES = ['approved', 'checked_out', 'returned'];

    private BaseConnection $db;
    private ScheduleDirectory $schedules;

    public function __construct(?BaseConnection $db = null, ?ScheduleDirectory $schedules = null)
    {
        $this->db        = $db ?? db_connect();
        $this->schedules = $schedules ?? new ScheduleDirectory($this->db);
    }

    /**
     * @return list<array{id: int, label: string, cells: array<string, array{state: string, text: string, past: bool}>}>
     */
    public function forDate(string $date): array
    {
        $rooms = (new RoomDirectory($this->db))->details();
        if ($rooms === []) {
            return [];
        }

        $reservations = [];
        $rows = $this->db->table('reservations')
            ->select('room_id, start_time, end_time, status')
            ->where('date', $date)
            ->whereIn('status', [...ReservationModel::ACTIVE_STATUSES, 'returned'])
            ->get()->getResultArray();
        foreach ($rows as $row) {
            $reservations[(int) $row['room_id']][] = $row;
        }

        $next = date('Y-m-d', strtotime($date . ' +1 day'));
        $now  = TimeSlot::now();
        $today = $now->toDateString();
        $nowTime = $now->format('H:i:s');

        $grid = [];
        foreach ($rooms as $id => $room) {
            $courses = $this->schedules->forRange((int) $id, $date, $next);
            $cells = [];
            foreach (TimeSlot::PERIODS as $code => [$from, $to]) {
                $start = $from . ':00';
                $end   = $to . ':00';
                $cell  = ['state' => 'free', 'text' => '可借'];

                foreach ($reservations[(int) $id] ?? [] as $row) {
                    if (TimeSlot::normalize((string) $row['start_time']) < $end && TimeSlot::normalize((string) $row['end_time']) > $start) {
                        $state = in_array($row['status'], self::BOOKED_STATUSES, true) ? 'booked' : 'pending';
                        if ($this->outranks($state, $cell['state'])) {
                            $cell = ['state' => $state, 'text' => $state === 'booked' ? '已有人借用' : '已有人申請，待審核'];
                        }
                    }
                }
                foreach ($courses as $course) {
                    if ($course['start_time'] < $end && $course['end_time'] > $start) {
                        $cell = ['state' => 'course', 'text' => '上課：' . $course['course_name']];
                        break;
                    }
                }

                $cell['past'] = $date < $today || ($date === $today && $end <= $nowTime);
                $cells[$code] = $cell;
            }
            $grid[] = ['id' => (int) $id, 'label' => (string) $room['label'], 'cells' => $cells];
        }

        return $grid;
    }

    private function outranks(string $state, string $current): bool
    {
        return array_search($state, self::STATES, true) < array_search($current, self::STATES, true);
    }
}
