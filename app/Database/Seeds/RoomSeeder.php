<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RoomSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = json_decode(file_get_contents(APPPATH . 'Config/room-photos.json'), true, flags: JSON_THROW_ON_ERROR);
        $table = $this->db->table('rooms');
        $existing = array_flip(array_column($table->select('code')->get()->getResultArray(), 'code'));
        $rooms = [];
        foreach (array_diff_key($catalog['rooms'], $existing) as $code => $room) {
            $rooms[] = [
                'code' => (string) $code,
                'name' => $room['name'],
                'floor' => $room['floor'],
                'description' => sprintf('可容納 %d 人。', $room['capacity']),
            ];
        }
        if ($rooms !== []) {
            $table->ignore()->insertBatch($rooms);
        }
    }
}
