<?php

namespace App\Libraries\Reservations;

use App\Models\ReservationItemModel;
use App\Models\ReservationModel;

/**
 * 首頁（/account）的「我借的教室」：還沒結束的預約，以及逾期沒歸還的。
 */
final class MyReservations
{
    public const LIMIT = 5;

    /**
     * @return array{current: list<array<string, mixed>>, overdue: list<array<string, mixed>>, more: int, items: array<int, list<array{name: string, qty: int}>>}
     */
    public function summary(int $userId): array
    {
        $now   = TimeSlot::now();
        $today = $now->toDateString();
        $time  = $now->format('H:i:s');
        $ended = static fn (array $r): bool => $r['date'] < $today || ($r['date'] === $today && $r['end_time'] <= $time);

        $rows = (new ReservationModel())
            ->where('user_id', $userId)
            ->whereIn('status', ReservationModel::ACTIVE_STATUSES)
            ->orderBy('date')->orderBy('start_time')
            ->findAll();

        // 時間已過還在「已領用」＝逾期未歸還；已過的待審、已核准不再顯示（交給管理員處理）
        $overdue = array_values(array_filter($rows, static fn ($r) => $r['status'] === 'checked_out' && $ended($r)));
        $current = array_values(array_filter($rows, static fn ($r) => ! $ended($r)));
        $shown   = array_slice($current, 0, self::LIMIT);
        $ids     = array_map('intval', array_column(array_merge($overdue, $shown), 'id'));

        return [
            'current' => $shown,
            'overdue' => $overdue,
            'more'    => max(0, count($current) - self::LIMIT),
            'items'   => (new ReservationItemModel())->namesByReservation($ids),
        ];
    }
}
