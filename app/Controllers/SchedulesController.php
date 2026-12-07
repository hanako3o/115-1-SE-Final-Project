<?php

namespace App\Controllers;

use App\Models\ScheduleModel;

class SchedulesController extends BaseController
{
    protected $scheduleModel;

    public function __construct()
    {
        $this->scheduleModel = new ScheduleModel();
    }

    public function index()
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $isAdmin = auth()->user()->inGroup('admin');
        $db = \Config\Database::connect();

        // 撈取所有使用者清單（供管理員指派老師，以及顯示老師名稱）
        $users = $db->table('users')->select('id, username')->get()->getResultArray();

        // 撈取全部排課資料（JOIN 老師名稱）
        $allSchedules = $this->scheduleModel
            ->select('schedules.*, users.username as teacher_name')
            ->join('users', 'users.id = schedules.teacher_id', 'left')
            ->orderBy('schedule_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->findAll();

        // 老師只能調整自己的清單；管理員可看全部
        $mySchedules = $isAdmin
            ? $allSchedules
            : array_filter($allSchedules, fn($s) => $s['teacher_id'] == auth()->id());

        // 偵測時間衝突（同日期且時間重疊，且為同一教室或同一老師）
        $conflicts = [];
        $count = count($allSchedules);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $allSchedules[$i];
                $b = $allSchedules[$j];

                if ($a['schedule_date'] && $a['schedule_date'] === $b['schedule_date']) {
                    // 時間區間重疊條件（包含開始時間相同、結束時間相同，或時間區間交叉重疊）
                    $isOverlap = ($a['start_time'] === $b['start_time'])
                        || ($a['start_time'] < $b['end_time'] && $a['end_time'] > $b['start_time']);

                    if ($isOverlap) {
                        $reasons = [];
                        if ($a['room_id'] && $a['room_id'] == $b['room_id']) {
                            $reasons[] = "教室 {$a['room_id']} 衝堂";
                        }
                        if ($a['teacher_id'] == $b['teacher_id']) {
                            $reasons[] = "老師 ({$a['teacher_name']}) 衝堂";
                        }
                        if (! empty($reasons)) {
                            $conflicts[] = [
                                'course_a' => $a,
                                'course_b' => $b,
                                'reason'   => implode('、', $reasons),
                            ];
                        }
                    }
                }
            }
        }

        return view('schedules/index', [
            'schedules'    => $mySchedules,
            'allSchedules' => $allSchedules,
            'conflicts'    => $conflicts,
            'users'        => $users,
            'isAdmin'      => $isAdmin,
        ]);
    }

    public function create()
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $isAdmin = auth()->user()->inGroup('admin');
        // 管理員可指定 teacher_id，一般老師只能為自己登記
        $teacherId = ($isAdmin && $this->request->getPost('teacher_id'))
            ? $this->request->getPost('teacher_id')
            : auth()->id();

        $date = $this->request->getPost('schedule_date');
        $dayOfWeek = $date ? (int) date('N', strtotime($date)) : null;

        $this->scheduleModel->insert([
            'teacher_id'    => $teacherId,
            'room_id'       => $this->request->getPost('room_id') ?: null,
            'course_name'   => $this->request->getPost('course_name'),
            'schedule_date' => $date,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $this->request->getPost('start_time'),
            'end_time'      => $this->request->getPost('end_time'),
            'status'        => $isAdmin ? 'approved' : 'pending',
        ]);

        return redirect()->to('/schedules')->with('message', '排課資料已新增！');
    }

    public function update($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);
        $isAdmin = auth()->user()->inGroup('admin');

        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! $isAdmin)) {
            return redirect()->to('/schedules')->with('error', '無權限修改此課程！');
        }

        $date = $this->request->getPost('schedule_date');
        $dayOfWeek = $date ? (int) date('N', strtotime($date)) : null;

        $updateData = [
            'room_id'       => $this->request->getPost('room_id') ?: null,
            'course_name'   => $this->request->getPost('course_name'),
            'schedule_date' => $date,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $this->request->getPost('start_time'),
            'end_time'      => $this->request->getPost('end_time'),
        ];

        // 管理員可重新指派老師與調整狀態
        if ($isAdmin) {
            if ($this->request->getPost('teacher_id')) {
                $updateData['teacher_id'] = $this->request->getPost('teacher_id');
            }
            if ($this->request->getPost('status')) {
                $updateData['status'] = $this->request->getPost('status');
            }
        }

        $this->scheduleModel->update($id, $updateData);

        return redirect()->to('/schedules')->with('message', '課程排課已更新！');
    }

    public function delete($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);
        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! auth()->user()->inGroup('admin'))) {
            return redirect()->to('/schedules')->with('error', '無權限刪除此課程！');
        }

        $this->scheduleModel->delete($id);

        return redirect()->to('/schedules')->with('message', '排課紀錄已刪除！');
    }

    // 管理員在週日曆 Drag & Drop 拖曳後更新日期與時間的 API
    public function dragUpdate()
    {
        if (! auth()->loggedIn() || ! auth()->user()->inGroup('admin')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => '僅管理員可拖曳調整']);
        }

        $json = $this->request->getJSON(true);
        $id = $json['id'] ?? null;
        $date = $json['schedule_date'] ?? null;
        $startTime = $json['start_time'] ?? null;
        $endTime = $json['end_time'] ?? null;

        if (! $id || ! $date || ! $startTime || ! $endTime) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => '參數不完整']);
        }

        $dayOfWeek = (int) date('N', strtotime($date));
        $this->scheduleModel->update($id, [
            'schedule_date' => $date,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $startTime,
            'end_time'      => $endTime,
        ]);

        return $this->response->setJSON([
            'status'    => 'success',
            'csrf_hash' => csrf_hash(),
        ]);
    }
}