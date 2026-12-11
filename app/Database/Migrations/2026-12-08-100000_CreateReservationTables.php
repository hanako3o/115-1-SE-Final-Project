<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 模組二：預約借用。物品、預約、預約借用的物品。
 * user_id 對應 Shield 的 users.id，room_id 對應模組一的 rooms.id（兩者都不設外鍵，避免依賴其他模組建表順序）。
 */
class CreateReservationTables extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 50],
            'quantity'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('items');

        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'unsigned' => true],
            'room_id'        => ['type' => 'INT', 'unsigned' => true],
            'date'           => ['type' => 'DATE'],
            'start_time'     => ['type' => 'TIME'],
            'end_time'       => ['type' => 'TIME'],
            'purpose'        => ['type' => 'VARCHAR', 'constraint' => 200],
            'status'         => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending'],
            'review_comment' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'reviewed_by'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'reviewed_at'    => ['type' => 'DATETIME', 'null' => true],
            'checked_out_by' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'checked_out_at' => ['type' => 'DATETIME', 'null' => true],
            'returned_by'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'returned_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['room_id', 'date']);
        $this->forge->addKey('user_id');
        $this->forge->addKey('status');
        $this->forge->createTable('reservations');

        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'reservation_id' => ['type' => 'INT', 'unsigned' => true],
            'item_id'        => ['type' => 'INT', 'unsigned' => true],
            'qty'            => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['reservation_id', 'item_id']);
        $this->forge->addForeignKey('reservation_id', 'reservations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('item_id', 'items', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('reservation_items');

        // 歷程紀錄：只新增、不修改，追查誰在何時做了什麼。
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'reservation_id' => ['type' => 'INT', 'unsigned' => true],
            'action'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'from_status'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'to_status'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'actor_id'       => ['type' => 'INT', 'unsigned' => true],
            'comment'        => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'ip_address'     => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('reservation_id');
        $this->forge->addForeignKey('reservation_id', 'reservations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('reservation_logs');
    }

    public function down()
    {
        $this->forge->dropTable('reservation_logs', true);
        $this->forge->dropTable('reservation_items', true);
        $this->forge->dropTable('reservations', true);
        $this->forge->dropTable('items', true);
    }
}
