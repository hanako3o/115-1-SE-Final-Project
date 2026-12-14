<?php

namespace App\Models;

use CodeIgniter\Model;

class ScheduleModel extends Model
{
    protected $table            = 'schedules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $allowedFields    = [
        'teacher_id',
        'room_id',
        'course_name',
        'schedule_date',
        'day_of_week',
        'start_time',
        'end_time',
        'status',
        'preference_rank',
        'notes',
        'reject_reason',
    ];
}