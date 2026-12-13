<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 模組二：管理員的操作紀錄（App\Libraries\Reservations\AuditLog）。
 * 和 reservation_logs（單筆預約的處理歷程）分開：這裡也記被擋下的申請、越權嘗試、器材異動，
 * 所以 reservation_id 可以是空的。只新增、不修改。
 * 建表後把既有的 reservation_logs 搬一份進來，紀錄頁一開始就有歷史資料。
 */
class CreateReservationAuditLogs extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'created_at'     => ['type' => 'DATETIME'],
            'level'          => ['type' => 'VARCHAR', 'constraint' => 10],
            'category'       => ['type' => 'VARCHAR', 'constraint' => 20],
            'event'          => ['type' => 'VARCHAR', 'constraint' => 40],
            'reasons'        => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'actor_id'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'reservation_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'item_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'room_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'date'           => ['type' => 'DATE', 'null' => true],
            'start_time'     => ['type' => 'TIME', 'null' => true],
            'end_time'       => ['type' => 'TIME', 'null' => true],
            'message'        => ['type' => 'VARCHAR', 'constraint' => 500],
            'method'         => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'path'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'ip_address'     => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey(['level', 'created_at']);
        $this->forge->addKey('actor_id');
        $this->forge->addKey('reservation_id');
        $this->forge->createTable('reservation_audit_logs');

        $this->backfill();
    }

    public function down()
    {
        $this->forge->dropTable('reservation_audit_logs', true);
    }

    /** 既有的處理歷程搬進來（等級依動作：退件、取消是「注意」，其他是「一般」）。 */
    private function backfill(): void
    {
        if (! $this->db->tableExists('reservation_logs') || ! $this->db->tableExists('reservations')) {
            return;
        }

        $labels = ['created' => '送出申請', 'approved' => '核准', 'rejected' => '退件', 'checked_out' => '領用', 'returned' => '歸還', 'cancelled' => '取消'];
        $rows   = $this->db->table('reservation_logs l')
            ->select('l.*, r.room_id, r.date, r.start_time, r.end_time')
            ->join('reservations r', 'r.id = l.reservation_id', 'left')
            ->orderBy('l.id')
            ->get()->getResultArray();

        foreach (array_chunk($rows, 200) as $chunk) {
            $batch = [];
            foreach ($chunk as $row) {
                $label   = $labels[$row['action']] ?? $row['action'];
                $batch[] = [
                    'created_at'     => $row['created_at'],
                    'level'          => in_array($row['action'], ['rejected', 'cancelled'], true) ? 'warning' : 'info',
                    'category'       => 'reservation',
                    'event'          => $row['action'],
                    'reasons'        => null,
                    'actor_id'       => $row['actor_id'],
                    'reservation_id' => $row['reservation_id'],
                    'item_id'        => null,
                    'room_id'        => $row['room_id'],
                    'date'           => $row['date'],
                    'start_time'     => $row['start_time'],
                    'end_time'       => $row['end_time'],
                    'message'        => mb_substr($label . ($row['comment'] ? '：' . $row['comment'] : ''), 0, 500),
                    'method'         => null,
                    'path'           => null,
                    'ip_address'     => $row['ip_address'],
                ];
            }
            $this->db->table('reservation_audit_logs')->insertBatch($batch);
        }
    }
}
