<?php

namespace App\Libraries\Reservations;

use App\Models\ReservationModel;
use CodeIgniter\Database\BaseConnection;

/**
 * 時段衝突與物品庫存檢查。預約模組自己使用，也開放給排課模組呼叫：
 *
 *     $rows = (new \App\Libraries\Reservations\ReservationAvailability())
 *         ->conflictingReservations($roomId, '2026-12-21', '09:00', '11:00');
 *
 * 時間接受 HH:MM 或 HH:MM:SS，區間為 [開始, 結束)，頭尾相接不算重疊。
 * 只有待審、核准、已領用的預約佔用教室與物品。
 */
class ReservationAvailability
{
    private BaseConnection $db;
    private ScheduleDirectory $schedules;

    public function __construct(?BaseConnection $db = null, ?ScheduleDirectory $schedules = null)
    {
        $this->db        = $db ?? db_connect();
        $this->schedules = $schedules ?? new ScheduleDirectory($this->db);
    }

    /**
     * 同一間教室、同一天、時段重疊、仍佔用中的預約。
     *
     * @return list<array<string, mixed>>
     */
    public function conflictingReservations(int $roomId, string $date, string $start, string $end, ?int $ignoreId = null): array
    {
        $builder = $this->db->table('reservations')
            ->select('id, room_id, date, start_time, end_time, status')
            ->where('room_id', $roomId)
            ->where('date', $date)
            ->whereIn('status', ReservationModel::ACTIVE_STATUSES)
            ->where('start_time <', TimeSlot::normalize($end))
            ->where('end_time >', TimeSlot::normalize($start));
        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->orderBy('start_time')->get()->getResultArray();
    }

    /**
     * 給使用者看的教室衝突原因（預約與課程）；沒有衝突時回傳空陣列。
     *
     * @return list<string>
     */
    public function roomConflictMessages(int $roomId, string $date, string $start, string $end, ?int $ignoreId = null): array
    {
        return $this->roomProblems($roomId, $date, $start, $end, $ignoreId)[0];
    }

    /**
     * 同上，另外回傳原因代碼（room_booked、course_conflict），給操作紀錄分類。
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    public function roomProblems(int $roomId, string $date, string $start, string $end, ?int $ignoreId = null): array
    {
        $messages = [];
        $reasons  = [];
        foreach ($this->conflictingReservations($roomId, $date, $start, $end, $ignoreId) as $row) {
            $reasons['room_booked'] = true;
            $messages[] = sprintf(
                '%s %s–%s 已有人預約（%s）。',
                $date,
                TimeSlot::short((string) $row['start_time']),
                TimeSlot::short((string) $row['end_time']),
                ReservationModel::STATUS_LABELS[$row['status']] ?? $row['status'],
            );
        }
        foreach ($this->schedules->overlapping($roomId, $date, $start, $end) as $row) {
            $reasons['course_conflict'] = true;
            $messages[] = sprintf(
                '%s %s–%s 是課程「%s」的上課時間。',
                $date,
                TimeSlot::short((string) $row['start_time']),
                TimeSlot::short((string) $row['end_time']),
                $row['course_name'],
            );
        }

        return [$messages, array_keys($reasons)];
    }

    /**
     * 預約表單「先選時段、再選教室」用：指定時段每間教室能不能借。
     * 只回傳狀態與時間，不透露是誰預約、用途是什麼；課程名稱和週視圖一樣公開。
     *
     * @param list<int> $roomIds
     *
     * @return array<int, array{state: string, text: string}> state 是 free、booked、course
     */
    public function roomStates(array $roomIds, string $date, string $start, string $end): array
    {
        $booked = [];
        if ($roomIds !== []) {
            $rows = $this->db->table('reservations')
                ->select('room_id, start_time, end_time')
                ->whereIn('room_id', $roomIds)
                ->where('date', $date)
                ->whereIn('status', ReservationModel::ACTIVE_STATUSES)
                ->where('start_time <', TimeSlot::normalize($end))
                ->where('end_time >', TimeSlot::normalize($start))
                ->orderBy('start_time')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $booked[(int) $row['room_id']] ??= $row;
            }
        }

        $states = [];
        foreach ($roomIds as $id) {
            $course = $this->schedules->overlapping($id, $date, $start, $end)[0] ?? null;
            if ($course !== null) {
                $states[$id] = ['state' => 'course', 'text' => sprintf('上課中：%s（%s–%s）', $course['course_name'], TimeSlot::short(TimeSlot::normalize((string) $course['start_time'])), TimeSlot::short(TimeSlot::normalize((string) $course['end_time'])))];
            } elseif (isset($booked[$id])) {
                $states[$id] = ['state' => 'booked', 'text' => sprintf('已有人預約（%s–%s）', TimeSlot::short((string) $booked[$id]['start_time']), TimeSlot::short((string) $booked[$id]['end_time']))];
            } else {
                $states[$id] = ['state' => 'free', 'text' => '可借'];
            }
        }

        return $states;
    }

    /**
     * 指定時段每項物品還剩幾個（庫存減掉同時段已借出的）。
     *
     * @return array<int, int> 物品 ID => 剩餘數量
     */
    public function itemsLeft(string $date, string $start, string $end): array
    {
        $booked = $this->bookedItemQuantities($date, $start, $end);
        $left   = [];
        foreach ($this->db->table('items')->select('id, quantity')->get()->getResultArray() as $item) {
            $left[(int) $item['id']] = max((int) $item['quantity'] - ($booked[(int) $item['id']] ?? 0), 0);
        }

        return $left;
    }

    /**
     * 指定時段內各物品已被借出的數量（所有教室合計）。
     *
     * @return array<int, int> 物品 ID => 已借出數量
     */
    public function bookedItemQuantities(string $date, string $start, string $end, ?int $ignoreId = null): array
    {
        $builder = $this->db->table('reservation_items ri')
            ->select('ri.item_id, SUM(ri.qty) AS booked')
            ->join('reservations r', 'r.id = ri.reservation_id')
            ->where('r.date', $date)
            ->whereIn('r.status', ReservationModel::ACTIVE_STATUSES)
            ->where('r.start_time <', TimeSlot::normalize($end))
            ->where('r.end_time >', TimeSlot::normalize($start))
            ->groupBy('ri.item_id');
        if ($ignoreId !== null) {
            $builder->where('r.id !=', $ignoreId);
        }

        $booked = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $booked[(int) $row['item_id']] = (int) $row['booked'];
        }

        return $booked;
    }

    /**
     * 想借的物品數量是否超過該時段的剩餘庫存。
     *
     * @param array<int, int> $wanted 物品 ID => 數量
     *
     * @return list<string>
     */
    public function stockShortageMessages(array $wanted, string $date, string $start, string $end, ?int $ignoreId = null): array
    {
        if ($wanted === []) {
            return [];
        }

        $items  = $this->db->table('items')->select('id, name, quantity')->whereIn('id', array_keys($wanted))->get()->getResultArray();
        $booked = $this->bookedItemQuantities($date, $start, $end, $ignoreId);

        $messages = [];
        foreach ($items as $item) {
            $id   = (int) $item['id'];
            $left = max((int) $item['quantity'] - ($booked[$id] ?? 0), 0);
            if ($wanted[$id] > $left) {
                $messages[] = sprintf('「%s」這個時段只剩 %d 個，無法借 %d 個。', $item['name'], $left, $wanted[$id]);
            }
        }

        return $messages;
    }
}
