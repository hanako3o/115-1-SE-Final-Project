<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRoomFloorPlanCoordinates extends Migration
{
    public function up(): void
    {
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
