<?php

namespace App\Models;

use CodeIgniter\Model;

/** 模組二：預約歷程（只新增，不提供修改與刪除的流程）。 */
class ReservationLogModel extends Model
{
    public const ACTION_LABELS = [
        'created'     => '送出申請',
        'approved'    => '核准',
        'rejected'    => '退件',
        'checked_out' => '領用',
        'returned'    => '歸還',
        'cancelled'   => '取消',
    ];

    protected $table         = 'reservation_logs';
    protected $returnType    = 'array';
    protected $allowedFields = ['reservation_id', 'action', 'from_status', 'to_status', 'actor_id', 'comment', 'ip_address', 'created_at'];
}
