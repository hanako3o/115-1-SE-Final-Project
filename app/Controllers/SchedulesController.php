<?php

namespace App\Controllers;

use App\Libraries\Reservations\ReservationAvailability;
use App\Libraries\Reservations\RoomBookingLock;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\TimeSlot;
use App\Models\ReservationModel;
use App\Models\ScheduleModel;

class SchedulesController extends BaseController
{
    public const WEEKDAY_LABELS = [
        1 => '週一',
        2 => '週二',
        3 => '週三',
        4 => '週四',
        5 => '週五',
        6 => '週六',
        7 => '週日',
    ];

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

        // 僅撈取具備 teacher 或 admin 權限且已核准啟用的使用者作為可指派老師
        $users = $this->eligibleTeachers($db);

        // 撈取全部排課資料（JOIN 老師名稱）：每週固定課依星期排在前，單次日期課依日期排在後
        $allSchedules = $this->scheduleModel
            ->select('schedules.*, users.username as teacher_name')
            ->join('users', 'users.id = schedules.teacher_id', 'left')
            ->orderBy('day_of_week', 'ASC')
            ->orderBy('schedule_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->findAll();

        // 老師只能調整自己的清單；管理員可看全部
        $mySchedules = $isAdmin
            ? $allSchedules
            : array_filter($allSchedules, fn($s) => $s['teacher_id'] == auth()->id());

        // 偵測時間衝突（排除已退件 rejected 課程，支援每週固定課與單次指定日期互相交叉比對）
        $conflicts = [];
        $count = count($allSchedules);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $allSchedules[$i];
                $b = $allSchedules[$j];

                if (($a['status'] ?? '') === 'rejected' || ($b['status'] ?? '') === 'rejected') {
                    continue;
                }

                if (! $this->schedulesShareDay($a, $b)) {
                    continue;
                }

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
                            'when'     => $this->conflictWhenLabel($a, $b),
                        ];
                    }
                }
            }
        }

        $activeReservations = $this->activeReservationsForCalendar($db, $roomOptions);

        return view('schedules/index', [
            'schedules'          => $mySchedules,
            'allSchedules'       => $allSchedules,
            'conflicts'          => $conflicts,
            'users'              => $users,
            'isAdmin'            => $isAdmin,
            'roomOptions'        => $roomOptions,
            'weekdayLabels'      => self::WEEKDAY_LABELS,
            'periodOptions'      => TimeSlot::PERIODS,
            'activeReservations' => $activeReservations,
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

        $fields = $this->request->getPost([
            'room_id',
            'course_name',
            'schedule_type',
            'day_of_week',
            'schedule_date',
            'start_time',
            'end_time',
        ]);
        // 檢查衝突和寫入要在同一把鎖裡，避免兩人同一瞬間排到同一時段（見 RoomBookingLock）
        $error = RoomBookingLock::run(function () use ($fields, $teacherId, $isAdmin): ?string {
            $data = $this->scheduleData($fields);
            if (is_string($data)) {
                return $data;
            }

            return $this->scheduleModel->insert($data + [
                'teacher_id' => $teacherId,
                'status'     => $isAdmin ? 'approved' : 'pending',
            ], false) ? null : '排課儲存失敗。';
        });
        if ($error !== null) {
            return redirect()->route('schedules')->withInput()->with('error', $error);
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

        $fields = $this->request->getPost([
            'room_id',
            'course_name',
            'schedule_type',
            'day_of_week',
            'schedule_date',
            'start_time',
            'end_time',
        ]);
        $quickStatus = null;
        $newStatus = null;
        $newTeacherId = null;
        if ($isAdmin) {
            if ($this->request->getPost('teacher_id')) {
                $requestedTeacherId = TimeSlot::positiveInt($this->request->getPost('teacher_id'));
                if (! $this->isValidTeacherId($requestedTeacherId)) {
                    return redirect()->route('schedules')->with('error', '所選授課老師無效或不具備教師權限。');
                }
                $newTeacherId = $requestedTeacherId;
            }
            $requestedQuick = $this->request->getPost('quick_status');
            $status = in_array($requestedQuick, ['approved', 'rejected'], true)
                ? $requestedQuick
                : $this->request->getPost('status');
            if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
                $newStatus = $status;
                if (in_array($requestedQuick, ['approved', 'rejected'], true)) {
                    $quickStatus = $requestedQuick;
                }
            }
        } else {
            // 一般老師修改排課內容後，狀態必須重回 pending 重新審核
            $newStatus = 'pending';
        }

        // 退件的課不佔教室，不必檢查衝堂；否則有衝突的課會連退件都退不掉
        $finalStatus = $newStatus ?? (string) ($schedule['status'] ?? 'pending');
        $error = RoomBookingLock::run(function () use ($id, $fields, $schedule, $finalStatus, $newTeacherId, $newStatus): ?string {
            $updateData = $this->scheduleData($fields, $schedule, $finalStatus !== 'rejected');
            if (is_string($updateData)) {
                return $updateData;
            }
            if ($newTeacherId !== null) {
                $updateData['teacher_id'] = $newTeacherId;
            }
            if ($newStatus !== null) {
                $updateData['status'] = $newStatus;
            }

            return $this->scheduleModel->update($id, $updateData) ? null : '排課儲存失敗。';
        });
        if ($error !== null) {
            return redirect()->route('schedules')->with('error', $error);
        }

        if ($quickStatus === 'approved') {
            $message = '已核准該筆排課！';
        } elseif ($quickStatus === 'rejected') {
            $message = '已退件該筆排課！';
        } else {
            $message = $isAdmin ? '課程排課已更新！' : '課程排課已更新，並重新送出審核！';
        }

        return redirect()->route('schedules')->with('message', $message);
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

    // 管理員在週日曆 Drag & Drop 拖曳後更新星期／日期與時間的 API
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

        $isWeekly = empty($schedule['schedule_date']);
        $dayOfWeek = $json['day_of_week'] ?? null;
        if ($isWeekly && $dayOfWeek === null && is_string($json['schedule_date'] ?? null) && TimeSlot::isValidDate($json['schedule_date'])) {
            $dayOfWeek = (int) date('N', strtotime($json['schedule_date']));
        }

        [$code, $error] = RoomBookingLock::run(function () use ($id, $schedule, $isWeekly, $dayOfWeek, $json): array {
            $data = $this->scheduleData([
                'room_id'       => $schedule['room_id'],
                'course_name'   => $schedule['course_name'],
                'schedule_type' => $isWeekly ? 'weekly' : 'single',
                'day_of_week'   => $dayOfWeek,
                'schedule_date' => $isWeekly ? null : ($json['schedule_date'] ?? null),
                'start_time'    => $json['start_time'] ?? null,
                'end_time'      => $json['end_time'] ?? null,
            ], $schedule, ($schedule['status'] ?? '') !== 'rejected');
            if (is_string($data)) {
                return [422, $data];
            }

            return $this->scheduleModel->update($id, $data) ? [200, null] : [500, '排課儲存失敗。'];
        });
        if ($error !== null) {
            return $this->response->setStatusCode($code)->setJSON(['status' => 'error', 'message' => $error, 'csrf_hash' => csrf_hash()]);
        }

        return $this->response->setJSON([
            'status'    => 'success',
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function resolveDayOfWeek(array $row): int
    {
        $dow = (int) ($row['day_of_week'] ?? 0);
        if ($dow >= 1 && $dow <= 7) {
            return $dow;
        }
        if (! empty($row['schedule_date']) && TimeSlot::isValidDate((string) $row['schedule_date'])) {
            return (int) date('N', strtotime((string) $row['schedule_date']));
        }

        return 0;
    }

    private function schedulesShareDay(array $a, array $b): bool
    {
        $aHasDate = ! empty($a['schedule_date']);
        $bHasDate = ! empty($b['schedule_date']);

        if ($aHasDate && $bHasDate) {
            return $a['schedule_date'] === $b['schedule_date'];
        }

        $dayA = $this->resolveDayOfWeek($a);
        $dayB = $this->resolveDayOfWeek($b);

        return $dayA > 0 && $dayA === $dayB;
    }

    private function conflictWhenLabel(array $a, array $b): string
    {
        $aDate = ! empty($a['schedule_date']) ? (string) $a['schedule_date'] : null;
        $bDate = ! empty($b['schedule_date']) ? (string) $b['schedule_date'] : null;
        $day = $this->resolveDayOfWeek($a) ?: $this->resolveDayOfWeek($b);
        $weekday = self::WEEKDAY_LABELS[$day] ?? '';

        if ($aDate !== null && $bDate !== null) {
            return $weekday !== '' ? "{$aDate}（{$weekday}）" : $aDate;
        }
        if ($aDate === null && $bDate === null) {
            return $weekday !== '' ? "每{$weekday}" : '每週重複';
        }
        $singleDate = $aDate ?? $bDate;

        return $weekday !== '' ? "每{$weekday} ／ {$singleDate}" : (string) $singleDate;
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

    /**
     * 讀取近一週至未來三個月的有效教室借用紀錄，供週日曆以唯讀方式顯示避開撞場。
     */
    private function activeReservationsForCalendar($db, array $roomOptions): array
    {
        if (! $db->tableExists('reservations')) {
            return [];
        }

        $from = TimeSlot::now()->subDays(7)->toDateString();
        $to   = TimeSlot::now()->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString();

        $rows = $db->table('reservations')
            ->select('id, room_id, date, start_time, end_time, status')
            ->whereIn('status', ReservationModel::ACTIVE_STATUSES)
            ->where('date >=', $from)
            ->where('date <=', $to)
            ->orderBy('date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->get()
            ->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $roomId = (int) ($row['room_id'] ?? 0);
            $statusKey = (string) ($row['status'] ?? '');
            $result[] = [
                'id'          => (int) $row['id'],
                'roomId'      => $roomId,
                'roomLabel'   => (string) ($roomOptions[$roomId] ?? "教室 #{$roomId}"),
                'date'        => (string) $row['date'],
                'startTime'   => TimeSlot::normalize((string) $row['start_time']),
                'endTime'     => TimeSlot::normalize((string) $row['end_time']),
                'rangeText'   => TimeSlot::rangeText((string) $row['start_time'], (string) $row['end_time']),
                'statusLabel' => ReservationModel::STATUS_LABELS[$statusKey] ?? $statusKey,
            ];
        }

        return $result;
    }

    /**
     * 每週固定排課時，檢查該教室未來同星期同時間是否已有有效借用紀錄。
     */
    private function conflictingFutureReservationOnWeekday(int $roomId, int $dayOfWeek, string $start, string $end): ?array
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists('reservations')) {
            return null;
        }

        $rows = $db->table('reservations')
            ->select('id, date, start_time, end_time')
            ->where('room_id', $roomId)
            ->where('date >=', TimeSlot::now()->toDateString())
            ->whereIn('status', ReservationModel::ACTIVE_STATUSES)
            ->where('start_time <', $end)
            ->where('end_time >', $start)
            ->orderBy('date', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            if ((int) date('N', strtotime((string) $row['date'])) === $dayOfWeek) {
                return $row;
            }
        }

        return null;
    }

    /**
     * 同一間教室、同一天（或同星期）時段重疊、仍有效（待審或已核准）的其他課程；沒有就回傳 null。
     * 新排每週固定課時，已經過去的單次課不算衝突。
     */
    private function scheduleConflictMessage(int $roomId, ?string $date, int $dayOfWeek, string $start, string $end, ?array $existing): ?string
    {
        $builder = \Config\Database::connect()->table('schedules')
            ->select('id, course_name, schedule_date, day_of_week, start_time, end_time')
            ->where('room_id', $roomId)
            ->whereNotIn('status', ['rejected', 'cancelled']);
        if ($existing !== null) {
            $builder->where('id !=', (int) $existing['id']);
        }

        $today = TimeSlot::now()->toDateString();
        $candidate = ['schedule_date' => $date, 'day_of_week' => $dayOfWeek];
        foreach ($builder->get()->getResultArray() as $row) {
            if ($date === null && ! empty($row['schedule_date']) && (string) $row['schedule_date'] < $today) {
                continue;
            }
            if (! $this->schedulesShareDay($candidate, $row)) {
                continue;
            }
            $rowStart = TimeSlot::normalize((string) $row['start_time']);
            $rowEnd = TimeSlot::normalize((string) $row['end_time']);
            if ($rowStart < $end && $rowEnd > $start) {
                return sprintf(
                    '這間教室在%s %s–%s 已排有課程「%s」，請調整時間或教室。',
                    $this->conflictWhenLabel($candidate, $row),
                    TimeSlot::short($rowStart),
                    TimeSlot::short($rowEnd),
                    $row['course_name'],
                );
            }
        }

        return null;
    }

    /**
     * 驗證並整理排課欄位。$existing 是修改前的資料（新增時為 null），用來排除自己、允許保留原本的過去日期。
     * $checkConflicts 為 false 時（例如退件）不檢查教室是否被借用或衝堂。
     */
    private function scheduleData(array $fields, ?array $existing = null, bool $checkConflicts = true): array|string
    {
        $roomId = TimeSlot::positiveInt($fields['room_id'] ?? null);
        if ($roomId === 0 || ! (new RoomDirectory())->exists($roomId)) {
            return '請選擇現有教室。';
        }

        $type = $fields['schedule_type'] ?? null;
        $rawDate = is_string($fields['schedule_date'] ?? null) ? trim($fields['schedule_date']) : '';
        $rawDow = $fields['day_of_week'] ?? null;

        $isWeekly = $type === 'weekly' || ($type === null && $rawDate === '' && $rawDow !== null && $rawDow !== '');

        $start = $fields['start_time'] ?? null;
        $end = $fields['end_time'] ?? null;
        $name = is_string($fields['course_name'] ?? null) ? trim($fields['course_name']) : '';
        $timePattern = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/';

        if ($name === '' || mb_strlen($name) > 100
            || ! is_string($start) || ! is_string($end)
            || ! preg_match($timePattern, $start) || ! preg_match($timePattern, $end)) {
            return '請輸入有效的課程名稱與起訖時間。';
        }

        $normalizedStart = TimeSlot::normalize($start);
        $normalizedEnd = TimeSlot::normalize($end);
        if ($normalizedStart >= $normalizedEnd) {
            return '結束時間必須晚於開始時間。';
        }
        if ($normalizedStart < '08:00:00' || $normalizedEnd > '22:20:00') {
            return '排課時段需介於 08:00 至 22:20 之間。';
        }

        if ($isWeekly) {
            $dayOfWeek = filter_var($rawDow, FILTER_VALIDATE_INT);
            if ($dayOfWeek === false || $dayOfWeek < 1 || $dayOfWeek > 7) {
                return '請選擇有效的上課星期（週一至週日）。';
            }
            if ($checkConflicts) {
                $conflict = $this->conflictingFutureReservationOnWeekday($roomId, $dayOfWeek, $normalizedStart, $normalizedEnd);
                if ($conflict !== null) {
                    $weekday = self::WEEKDAY_LABELS[$dayOfWeek] ?? '';

                    return "這間教室在 {$conflict['date']}（每{$weekday}）所選時段已有借用紀錄，請調整時間或教室。";
                }
                $message = $this->scheduleConflictMessage($roomId, null, $dayOfWeek, $normalizedStart, $normalizedEnd, $existing);
                if ($message !== null) {
                    return $message;
                }
            }

            return [
                'room_id'       => $roomId,
                'course_name'   => $name,
                'schedule_date' => null,
                'day_of_week'   => $dayOfWeek,
                'start_time'    => $normalizedStart,
                'end_time'      => $normalizedEnd,
            ];
        }

        if (! TimeSlot::isValidDate($rawDate)) {
            return '請輸入有效的排課日期。';
        }
        // 不能排到今天以前；修改時保留原本的日期（例如只改課名）不受影響
        $keepsOldDate = $existing !== null && (string) ($existing['schedule_date'] ?? '') === $rawDate;
        if ($rawDate < TimeSlot::now()->toDateString() && ! $keepsOldDate) {
            return '排課日期不能早於今天。';
        }
        $dayOfWeek = (int) date('N', strtotime($rawDate));
        if ($checkConflicts) {
            if ((new ReservationAvailability())->conflictingReservations($roomId, $rawDate, $normalizedStart, $normalizedEnd) !== []) {
                return '這間教室在所選時段已有借用紀錄，請調整時間或教室。';
            }
            $message = $this->scheduleConflictMessage($roomId, $rawDate, $dayOfWeek, $normalizedStart, $normalizedEnd, $existing);
            if ($message !== null) {
                return $message;
            }
        }

        return [
            'room_id'       => $roomId,
            'course_name'   => $name,
            'schedule_date' => $rawDate,
            'day_of_week'   => $dayOfWeek,
            'start_time'    => $normalizedStart,
            'end_time'      => $normalizedEnd,
        ];
    }
}
