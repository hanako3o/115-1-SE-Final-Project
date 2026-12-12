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
        $roomOptions = $this->cleanRoomOptions($db);

        // 僅撈取具備 teacher 或 admin 權限且非停用狀態的使用者作為可指派老師
        $users = $this->eligibleTeachers($db);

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

        // 偵測時間衝突（排除已退件 rejected 課程，比對同日期且時間重疊之同教室或同老師）
        $conflicts = [];
        $count = count($allSchedules);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $allSchedules[$i];
                $b = $allSchedules[$j];

                if (($a['status'] ?? '') === 'rejected' || ($b['status'] ?? '') === 'rejected') {
                    continue;
                }

                if ($a['schedule_date'] && $a['schedule_date'] === $b['schedule_date']) {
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
        $teacherId = (int) auth()->id();

        if ($isAdmin && $this->request->getPost('teacher_id')) {
            $requestedTeacherId = TimeSlot::positiveInt($this->request->getPost('teacher_id'));
            if (! $this->isValidTeacherId($requestedTeacherId)) {
                return redirect()->route('schedules')->withInput()->with('error', '所選授課老師無效或不具備教師權限。');
            }
            $teacherId = $requestedTeacherId;
        }

        $fields = $this->request->getPost(['room_id', 'course_name', 'schedule_date', 'start_time', 'end_time']);
        $data = $this->scheduleData($fields);
        if (is_string($data)) {
            return redirect()->route('schedules')->withInput()->with('error', $data);
        }

        if (! $this->scheduleModel->insert($data + [
            'teacher_id' => $teacherId,
            'status'     => $isAdmin ? 'approved' : 'pending',
        ], false)) {
            return redirect()->route('schedules')->withInput()->with('error', '排課儲存失敗。');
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

        if ($isAdmin) {
            if ($this->request->getPost('teacher_id')) {
                $requestedTeacherId = TimeSlot::positiveInt($this->request->getPost('teacher_id'));
                if (! $this->isValidTeacherId($requestedTeacherId)) {
                    return redirect()->route('schedules')->with('error', '所選授課老師無效或不具備教師權限。');
                }
                $updateData['teacher_id'] = $requestedTeacherId;
            }
            $status = $this->request->getPost('status');
            if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
                $updateData['status'] = $status;
            }
        } else {
            // 一般老師修改排課內容後，狀態必須重回 pending 重新審核
            $updateData['status'] = 'pending';
        }

        if (! $this->scheduleModel->update($id, $updateData)) {
            return redirect()->route('schedules')->with('error', '排課儲存失敗。');
        }

        return redirect()->route('schedules')->with('message', $isAdmin ? '課程排課已更新！' : '課程排課已更新，並重新送出審核！');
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

    private function cleanRoomOptions($db = null): array
    {
        $details = (new RoomDirectory($db))->details();
        $options = [];
        foreach ($details as $id => $room) {
            $code = trim((string) ($room['code'] ?? ''));
            $name = trim((string) ($room['name'] ?? ''));
            if ($code !== '' && $name !== '' && ! str_contains($name, $code)) {
                $options[(int) $id] = $code . ' ' . $name;
            } else {
                $options[(int) $id] = $name !== '' ? $name : ($code !== '' ? $code : "教室 #{$id}");
            }
        }

        return $options;
    }

    private function eligibleTeachers($db = null): array
    {
        $db ??= \Config\Database::connect();

        return $db->table('users')
            ->distinct()
            ->select('users.id, users.username')
            ->join('auth_groups_users', 'auth_groups_users.user_id = users.id', 'inner')
            ->whereIn('auth_groups_users.group', ['teacher', 'admin'])
            ->where('users.status', 'approved')
            ->where('users.active', 1)
            ->orderBy('users.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function isValidTeacherId(int $teacherId): bool
    {
        if ($teacherId <= 0) {
            return false;
        }
        foreach ($this->eligibleTeachers() as $u) {
            if ((int) $u['id'] === $teacherId) {
                return true;
            }
        }

        return false;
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
        $normalizedStart = TimeSlot::normalize($start);
        $normalizedEnd = TimeSlot::normalize($end);
        if ($name === '' || mb_strlen($name) > 100 || ! TimeSlot::isValidDate($date)
            || ! is_string($start) || ! is_string($end)
            || ! preg_match($timePattern, $start) || ! preg_match($timePattern, $end)
            || $normalizedStart >= $normalizedEnd) {
            return '請輸入有效的課程名稱、日期和起訖時間。';
        }
        if ($normalizedStart < '08:00:00' || $normalizedEnd > '22:00:00') {
            return '排課時段需介於 08:00 至 22:00 之間。';
        }
        if ((new ReservationAvailability())->conflictingReservations($roomId, $date, $start, $end) !== []) {
            return '這間教室在所選時段已有借用紀錄，請調整時間或教室。';
        }

        return [
            'room_id'       => $roomId,
            'course_name'   => $name,
            'schedule_date' => $date,
            'day_of_week'   => (int) date('N', strtotime($date)),
            'start_time'    => $normalizedStart,
            'end_time'      => $normalizedEnd,
        ];
    }
}