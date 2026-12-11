<?php

namespace App\Models;

use CodeIgniter\Model;

/** 模組二：一筆預約借用的物品與數量。 */
class ReservationItemModel extends Model
{
    protected $table         = 'reservation_items';
    protected $returnType    = 'array';
    protected $allowedFields = ['reservation_id', 'item_id', 'qty'];

    /**
     * 依預約 ID 分組取出借用物品。
     *
     * @param list<int> $reservationIds
     *
     * @return array<int, list<array{name: string, qty: int}>>
     */
    public function namesByReservation(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $rows = $this->select('reservation_items.reservation_id, reservation_items.qty, items.name')
            ->join('items', 'items.id = reservation_items.item_id')
            ->whereIn('reservation_items.reservation_id', $reservationIds)
            ->orderBy('items.name')
            ->findAll();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['reservation_id']][] = ['name' => $row['name'], 'qty' => (int) $row['qty']];
        }

        return $grouped;
    }
}
