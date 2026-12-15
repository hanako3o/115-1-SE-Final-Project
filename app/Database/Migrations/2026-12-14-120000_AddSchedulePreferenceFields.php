<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSchedulePreferenceFields extends Migration
{
    public function up()
    {
        $this->forge->addColumn('schedules', [
            'preference_rank' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'default'    => 1,
                'null'       => false,
            ],
            'notes' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
            ],
            'reject_reason' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('schedules', ['preference_rank', 'notes', 'reject_reason']);
    }
}
