<?php

namespace App\Models;

use CodeIgniter\Model;

/** 模組二：可借用的物品與庫存。 */
class ItemModel extends Model
{
    protected $table         = 'items';
    protected $returnType    = 'array';
    protected $allowedFields = ['name', 'quantity'];
    protected $useTimestamps = true;
}
