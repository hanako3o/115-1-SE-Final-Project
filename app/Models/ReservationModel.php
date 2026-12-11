<?php

namespace App\Models;

use CodeIgniter\Model;

/** 模組二：空間預約。時間欄位一律存台北時間。 */
class ReservationModel extends Model
{
    public const STATUS_LABELS = [
        'pending'     => '待審核',
        'approved'    => '已核准',
        'checked_out' => '已領用',
        'returned'    => '已歸還',
        'rejected'    => '已退件',
        'cancelled'   => '已取消',
    ];

    /** 佔用時段與物品庫存的狀態。 */
    public const ACTIVE_STATUSES = ['pending', 'approved', 'checked_out'];

    protected $table         = 'reservations';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'user_id', 'room_id', 'date', 'start_time', 'end_time', 'purpose', 'status',
        'review_comment', 'reviewed_by', 'reviewed_at',
        'checked_out_by', 'checked_out_at', 'returned_by', 'returned_at',
        'created_at', 'updated_at',
    ];
}
