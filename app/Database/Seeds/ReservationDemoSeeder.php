<?php

namespace App\Database\Seeds;

use App\Libraries\Reservations\TimeSlot;
use CodeIgniter\Database\Seeder;

/**
 * 模組二示範資料：php spark db:seed ReservationDemoSeeder
 *
 * 一定會建立物品。rooms 表有教室、users 表有帳號時，才另外建立幾筆不同狀態的預約（日期從明天起算）。
 * 重複執行不會重複新增物品；預約只在 reservations 表是空的時候建立。
 */
class ReservationDemoSeeder extends Seeder
{
    public function run()
    {
        $now = TimeSlot::now()->toDateTimeString();

        $items = ['會議室鑰匙' => 10, '投影筆' => 5, '筆記型電腦' => 3, 'HDMI 轉接頭' => 5, '延長線' => 4, '無線麥克風' => 2];
        foreach ($items as $name => $quantity) {
            if ($this->db->table('items')->where('name', $name)->countAllResults() === 0) {
                $this->db->table('items')->insert(['name' => $name, 'quantity' => $quantity, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (! $this->db->tableExists('rooms') || $this->db->table('reservations')->countAllResults() > 0) {
            return;
        }
        $roomIds = array_map('intval', array_column($this->db->table('rooms')->select('id')->orderBy('id')->limit(2)->get()->getResultArray(), 'id'));
        $userIds = array_map('intval', array_column($this->db->table('users')->select('id')->orderBy('id')->limit(2)->get()->getResultArray(), 'id'));
        if ($roomIds === [] || $userIds === []) {
            return;
        }

        $admin     = $userIds[0];
        $requester = $userIds[1] ?? $userIds[0];
        $room      = static fn (int $i) => $roomIds[$i % count($roomIds)];
        $day       = static fn (int $offset) => TimeSlot::now()->addDays($offset)->toDateString();
        $samples   = [
            ['room' => $room(0), 'date' => $day(1), 'from' => 'b', 'to' => 'c', 'purpose' => '專題小組討論', 'status' => 'pending'],
            ['room' => $room(0), 'date' => $day(2), 'from' => 'e', 'to' => 'f', 'purpose' => '社團幹部會議', 'status' => 'approved'],
            ['room' => $room(1), 'date' => $day(3), 'from' => 'c', 'to' => 'd', 'purpose' => '讀書會', 'status' => 'rejected', 'comment' => '該時段已安排系上活動'],
            ['room' => $room(1), 'date' => $day(4), 'from' => 'j', 'to' => 'k', 'purpose' => '期末報告彩排', 'status' => 'checked_out'],
        ];

        foreach ($samples as $s) {
            $row = [
                'user_id' => $requester, 'room_id' => $s['room'], 'date' => $s['date'],
                'start_time' => TimeSlot::periodStart($s['from']), 'end_time' => TimeSlot::periodEnd($s['to']),
                'purpose' => $s['purpose'], 'status' => $s['status'], 'review_comment' => $s['comment'] ?? null,
                'created_at' => $now, 'updated_at' => $now,
            ];
            if ($s['status'] !== 'pending') {
                $row += ['reviewed_by' => $admin, 'reviewed_at' => $now];
            }
            if ($s['status'] === 'checked_out') {
                $row += ['checked_out_by' => $admin, 'checked_out_at' => $now];
            }
            $this->db->table('reservations')->insert($row);
            $id = (int) $this->db->insertID();

            $this->db->table('reservation_logs')->insert(['reservation_id' => $id, 'action' => 'created', 'from_status' => null, 'to_status' => 'pending', 'actor_id' => $requester, 'created_at' => $now]);
            if ($s['status'] !== 'pending') {
                $reviewed = $s['status'] === 'rejected' ? 'rejected' : 'approved';
                $this->db->table('reservation_logs')->insert(['reservation_id' => $id, 'action' => $reviewed, 'from_status' => 'pending', 'to_status' => $reviewed, 'actor_id' => $admin, 'comment' => $s['comment'] ?? null, 'created_at' => $now]);
            }
            if ($s['status'] === 'checked_out') {
                $this->db->table('reservation_logs')->insert(['reservation_id' => $id, 'action' => 'checked_out', 'from_status' => 'approved', 'to_status' => 'checked_out', 'actor_id' => $admin, 'created_at' => $now]);
            }
        }

        $firstItem = $this->db->table('items')->select('id')->orderBy('id')->get(1)->getRowArray();
        if ($firstItem !== null) {
            $this->db->table('reservation_items')->insert(['reservation_id' => (int) $this->db->table('reservations')->selectMin('id')->get()->getRow()->id, 'item_id' => (int) $firstItem['id'], 'qty' => 1]);
        }
    }
}
