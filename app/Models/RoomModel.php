<?php

namespace App\Models;

use CodeIgniter\Model;

class RoomModel extends Model
{
    protected $table = 'rooms';
    protected $allowedFields = ['code', 'name', 'floor', 'description', 'map_x', 'map_y'];
}
