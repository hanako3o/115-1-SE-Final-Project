<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRoomPhotoSettings extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'room_id' => ['type' => 'INT', 'unsigned' => true],
            'revision' => ['type' => 'INT', 'unsigned' => true],
            'settings' => ['type' => 'TEXT'],
        ]);
        $this->forge->addPrimaryKey('room_id');
        $this->forge->addForeignKey('room_id', 'rooms', 'id', '', 'CASCADE');
        $this->forge->createTable('room_photo_settings');
    }

    public function down(): void
    {
        $this->forge->dropTable('room_photo_settings');
    }
}
