<?php

namespace App\Controllers;

use App\Models\ScheduleModel;
use App\Libraries\Reservations\ReservationAvailability;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\TimeSlot;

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
        $roomOptions = (new RoomDirectory($db))->options();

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
                            $roomLabel = $roomOptions[$a['room_id']] ?? "教室 {$a['room_id']}";
                            $reasons[] = "$roomLabel 衝堂";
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
            'roomOptions'  => $roomOptions,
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

        $fields = $this->request->getPost(['room_id', 'course_name', 'schedule_date', 'start_time', 'end_time']);
        $data = $this->scheduleData($fields);
        if (is_string($data)) {
            return redirect()->route('schedules')->with('error', $data);
        }

        if (! $this->scheduleModel->insert($data + [
            'teacher_id' => $teacherId,
            'status'     => $isAdmin ? 'approved' : 'pending',
        ], false)) {
            return redirect()->route('schedules')->with('error', '排課儲存失敗。');
        }

        return redirect()->route('schedules')->with('message', '排課資料已新增！');
    }

    public function update($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);
        $isAdmin = auth()->user()->inGroup('admin');

        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! $isAdmin)) {
            return redirect()->route('schedules')->with('error', '無權限修改此課程！');
        }

        $fields = $this->request->getPost(['room_id', 'course_name', 'schedule_date', 'start_time', 'end_time']);
        $updateData = $this->scheduleData($fields);
        if (is_string($updateData)) {
            return redirect()->route('schedules')->with('error', $updateData);
        }

        // 管理員可重新指派老師與調整狀態
        if ($isAdmin) {
            if ($this->request->getPost('teacher_id')) {
                $updateData['teacher_id'] = $this->request->getPost('teacher_id');
            }
            $status = $this->request->getPost('status');
            if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
                $updateData['status'] = $status;
            }
        }

        if (! $this->scheduleModel->update($id, $updateData)) {
            return redirect()->route('schedules')->with('error', '排課儲存失敗。');
        }

        return redirect()->route('schedules')->with('message', '課程排課已更新！');
    }

    public function delete($id)
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $schedule = $this->scheduleModel->find($id);
        if (! $schedule || ($schedule['teacher_id'] != auth()->id() && ! auth()->user()->inGroup('admin'))) {
            return redirect()->route('schedules')->with('error', '無權限刪除此課程！');
        }

        $this->scheduleModel->delete($id);

        return redirect()->route('schedules')->with('message', '排課紀錄已刪除！');
    }

    // 管理員在週日曆 Drag & Drop 拖曳後更新日期與時間的 API
    public function dragUpdate()
    {
        if (! auth()->loggedIn() || ! auth()->user()->inGroup('admin')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => '僅管理員可拖曳調整']);
        }

        $json = $this->request->getJSON(true);
        $id = TimeSlot::positiveInt($json['id'] ?? null);
        $schedule = $id === 0 ? null : $this->scheduleModel->find($id);
        if ($schedule === null) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => '找不到課程。', 'csrf_hash' => csrf_hash()]);
        }

        $data = $this->scheduleData([
            'room_id'       => $schedule['room_id'],
            'course_name'   => $schedule['course_name'],
            'schedule_date' => $json['schedule_date'] ?? null,
            'start_time'    => $json['start_time'] ?? null,
            'end_time'      => $json['end_time'] ?? null,
        ]);
        if (is_string($data)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => $data, 'csrf_hash' => csrf_hash()]);
        }
        if (! $this->scheduleModel->update($id, $data)) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => '排課儲存失敗。', 'csrf_hash' => csrf_hash()]);
        }

        return $this->response->setJSON([
            'status'    => 'success',
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function scheduleData(array $fields): array|string
    {
        $roomId = TimeSlot::positiveInt($fields['room_id'] ?? null);
        if ($roomId === 0 || ! (new RoomDirectory())->exists($roomId)) {
            return '請選擇現有教室。';
        }
        $date = $fields['schedule_date'] ?? null;
        $start = $fields['start_time'] ?? null;
        $end = $fields['end_time'] ?? null;
        $name = is_string($fields['course_name'] ?? null) ? trim($fields['course_name']) : '';
        $timePattern = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/';
        if ($name === '' || mb_strlen($name) > 100 || ! TimeSlot::isValidDate($date)
            || ! is_string($start) || ! is_string($end)
            || ! preg_match($timePattern, $start) || ! preg_match($timePattern, $end)
            || TimeSlot::normalize($start) >= TimeSlot::normalize($end)) {
            return '請輸入有效的課程名稱、日期和起訖時間。';
        }
        if ((new ReservationAvailability())->conflictingReservations($roomId, $date, $start, $end) !== []) {
            return '這間教室在所選時段已有借用紀錄，請調整時間或教室。';
        }

        return [
            'room_id'       => $roomId,
            'course_name'   => $name,
            'schedule_date' => $date,
            'day_of_week'   => (int) date('N', strtotime($date)),
            'start_time'    => TimeSlot::normalize($start),
            'end_time'      => TimeSlot::normalize($end),
        ];
    }
}
