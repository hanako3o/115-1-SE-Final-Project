<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRoomFloorPlanCoordinates extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache(); // fieldExists 會讀快取，同一次執行內先退再建（migrate:refresh）時會判斷錯
        $fields = [];
        if (! $this->db->fieldExists('map_x', 'rooms')) {
            $fields['map_x'] = ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true];
        }
        if (! $this->db->fieldExists('map_y', 'rooms')) {
            $fields['map_y'] = ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true];
        }
        if ($fields !== []) {
            $this->forge->addColumn('rooms', $fields);
        }
    }

    public function down(): void
    {
        $this->db->resetDataCache(); // fieldExists 會讀快取，同一次執行內先退再建（migrate:refresh）時會判斷錯
        $columns = [];
        if ($this->db->fieldExists('map_x', 'rooms')) {
            $columns[] = 'map_x';
        }
        if ($this->db->fieldExists('map_y', 'rooms')) {
            $columns[] = 'map_y';
        }
        if ($columns !== []) {
            $this->forge->dropColumn('rooms', $columns);
        }
    }
}
