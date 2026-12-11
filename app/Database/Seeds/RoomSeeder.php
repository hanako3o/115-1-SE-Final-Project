<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RoomSeeder extends Seeder
{
    public function run(): void
    {
        // Source: https://cm.ncnu.edu.tw/p/403-1066-1366-1.php?Lang=zh-tw
        $rooms = [
            ['code' => '112', 'name' => '管112教室', 'floor' => '1F', 'description' => '可容納 50 人。'],
            ['code' => '115', 'name' => '管115教室', 'floor' => '1F', 'description' => '可容納 50 人。'],
            ['code' => '215', 'name' => '管215教室', 'floor' => '2F', 'description' => '可容納 100 人。'],
        ];

        $this->db->table('rooms')->ignore()->insertBatch($rooms);
    }
}
