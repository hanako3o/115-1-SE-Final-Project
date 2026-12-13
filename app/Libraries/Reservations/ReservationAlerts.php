<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Database\BaseConnection;

/**
 * 操作紀錄頁最上方的「目前待處理」：依現在的資料算出卡住的預約（不是事件紀錄）。
 *
 *   pending_started  時段已經開始，還沒人審            注意
 *   not_picked_up    已核准，時段結束了還沒領用（沒來？）注意
 *   not_returned     已領用，時段結束了還沒歸還          異常
 *   course_conflict  已核准或已領用，之後才新增的課程撞到  異常
 */
final class ReservationAlerts
{
    public const TYPES = [
        'not_returned'    => ['label' => '逾期未歸還', 'level' => 'danger', 'hint' => '已領用，借用時段結束了還沒歸還。'],
        'course_conflict' => ['label' => '核准後被課程撞到', 'level' => 'danger', 'hint' => '核准之後排課模組才新增了同時段的課，請聯絡借用人改時段。'],
        'pending_started' => ['label' => '時段開始仍未審核', 'level' => 'warning', 'hint' => '借用時段已經開始，申請還在待審核。'],
        'not_picked_up'   => ['label' => '逾期未領用', 'level' => 'warning', 'hint' => '已核准，但借用時段結束了還沒領用，可能沒有來。'],
    ];

    /** 每一類最多列幾筆（頁面上會顯示總數） */
    private const LIMIT = 20;

    private BaseConnection $db;
    private ScheduleDirectory $schedules;

    public function __construct(?BaseConnection $db = null, ?ScheduleDirectory $schedules = null)
    {
        $this->db        = $db ?? db_connect();
        $this->schedules = $schedules ?? new ScheduleDirectory($this->db);
    }

    /**
     * @return array<string, array{total: int, rows: list<array<string, mixed>>}>
     */
    public function current(): array
    {
        $now   = TimeSlot::now();
        $today = $now->toDateString();
        $time  = $now->format('H:i:s');

        $result = [];
        $result['not_returned']    = $this->ended('checked_out', $today, $time);
        $result['course_conflict'] = $this->courseConflicts($today, $time);
        $result['pending_started'] = $this->started('pending', $today, $time);
        $result['not_picked_up']   = $this->ended('approved', $today, $time);

        return $result;
    }

    /** 狀態是 $status、開始時間已經過了 */
    private function started(string $status, string $today, string $time): array
    {
        $builder = $this->base($status)->groupStart()
            ->where('date <', $today)
            ->orGroupStart()->where('date', $today)->where('start_time <=', $time)->groupEnd()
            ->groupEnd();

        return $this->collect($builder);
    }

    /** 狀態是 $status、結束時間已經過了 */
    private function ended(string $status, string $today, string $time): array
    {
        $builder = $this->base($status)->groupStart()
            ->where('date <', $today)
            ->orGroupStart()->where('date', $today)->where('end_time <=', $time)->groupEnd()
            ->groupEnd();

        return $this->collect($builder);
    }

    /** 還沒結束的已核准／已領用預約，現在和課程重疊 */
    private function courseConflicts(string $today, string $time): array
    {
        if (! $this->schedules->isAvailable()) {
            return ['total' => 0, 'rows' => []];
        }
        $rows = $this->db->table('reservations')
            ->select('id, user_id, room_id, date, start_time, end_time, status')
            ->whereIn('status', ['approved', 'checked_out'])
            ->groupStart()
                ->where('date >', $today)
                ->orGroupStart()->where('date', $today)->where('end_time >', $time)->groupEnd()
            ->groupEnd()
            ->orderBy('date')->orderBy('start_time')
            ->get()->getResultArray();

        $hits = [];
        foreach ($rows as $row) {
            $course = $this->schedules->overlapping((int) $row['room_id'], $row['date'], $row['start_time'], $row['end_time'])[0] ?? null;
            if ($course !== null) {
                $hits[] = $row + ['course_name' => $course['course_name']];
            }
        }

        return ['total' => count($hits), 'rows' => array_slice($hits, 0, self::LIMIT)];
    }

    private function base(string $status)
    {
        return $this->db->table('reservations')
            ->select('id, user_id, room_id, date, start_time, end_time, status')
            ->where('status', $status);
    }

    private function collect($builder): array
    {
        $total = (clone $builder)->countAllResults(false);
        $rows  = $builder->orderBy('date')->orderBy('start_time')->limit(self::LIMIT)->get()->getResultArray();

        return ['total' => $total, 'rows' => $rows];
    }
}
