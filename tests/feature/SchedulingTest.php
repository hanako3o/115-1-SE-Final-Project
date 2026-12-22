<?php

namespace Tests\Feature;

use App\Libraries\Reservations\ReservationService;
use App\Libraries\Reservations\ScheduleDirectory;
use App\Libraries\Reservations\TimeSlot;
use App\Models\ScheduleModel;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * 模組三：志願排課權限、操作流程、衝堂偵測與共用頁首/繁體中文介面驗證。
 *
 * @internal
 */
final class SchedulingTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;

    private User $member;
    private User $teacherA;
    private User $teacherB;
    private User $admin;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->table('rooms')->insertBatch([
            ['code' => '112', 'name' => '112 階梯教室', 'floor' => '1F', 'description' => '示範教室 A'],
            ['code' => '213', 'name' => '213 研討室', 'floor' => '2F', 'description' => '示範教室 B'],
        ]);

        $this->member   = $this->makeUser('member_c', 'member');
        $this->teacherA = $this->makeUser('teacher_a', 'teacher');
        $this->teacherB = $this->makeUser('teacher_b', 'teacher');
        $this->admin    = $this->makeUser('admin_c', 'admin');
        $this->date     = TimeSlot::now()->addDays(10)->toDateString();
    }

    protected function tearDown(): void
    {
        auth('session')->getAuthenticator()->logout();
        parent::tearDown();
    }

    private function makeUser(string $name, string $group): User
    {
        $users = auth()->getProvider();
        $user  = new User([
            'username' => $name,
            'email'    => $name . '@example.test',
            'password' => 'Secret-' . $name . '-123',
        ]);
        $users->save($user);
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $user = $users->findById($id);
        $user->syncGroups($group);

        return $user;
    }

    private function postForm(string $path, array $data = [])
    {
        array_walk_recursive($data, static function (&$value): void {
            $value = (string) $value;
        });

        return $this->call('POST', $path, $data + [csrf_token() => csrf_hash()]);
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $this->get('scheduling')->assertRedirectTo(site_url('login'));
    }

    public function testMemberCannotAccessScheduling(): void
    {
        $result = $this->actingAs($this->member)->get('scheduling');

        $result->assertRedirect();
        $this->assertNotSame(200, $result->response()->getStatusCode());
    }

    public function testTeacherSeesUnifiedHeaderAndTraditionalChineseUi(): void
    {
        $result = $this->actingAs($this->teacherA)->get('scheduling');

        $result->assertOK();
        $result->assertSee('NCNU 管院空間首頁');
        $result->assertSee('css/spaces.css');
        $result->assertSee('css/scheduling.css');
        $result->assertSee('志願排課');
        $result->assertSee('教師模式');
        $result->assertSee('已核准');
        $result->assertSee('待審核');
        $result->assertSee('已退件');
        $result->assertDontSee('時間衝突課程清單');
        $result->assertDontSee('指派授課老師');
        $result->assertDontSee('bootstrap');
    }

    public function testTeacherCanCreateUpdateAndDeleteOwnScheduleButNotOthers(): void
    {
        $create = $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '軟體工程導論',
            'room_id'       => 1,
            'schedule_date' => $this->date,
            'start_time'    => '09:00',
            'end_time'      => '11:00',
        ]);
        $create->assertRedirectTo(url_to('schedules'));

        $model = new ScheduleModel();
        $row   = $model->where('course_name', '軟體工程導論')->first();
        $this->assertNotNull($row);
        $this->assertSame('pending', $row['status']);
        $this->assertSame((int) $this->teacherA->id, (int) $row['teacher_id']);

        // 教師可修改自己的待審核課程
        $update = $this->actingAs($this->teacherA)->postForm('schedules/update/' . $row['id'], [
            'course_name'   => '軟體工程實務',
            'room_id'       => 2,
            'schedule_date' => $this->date,
            'start_time'    => '10:00',
            'end_time'      => '12:00',
        ]);
        $update->assertRedirectTo(url_to('schedules'));

        $updated = $model->find($row['id']);
        $this->assertSame('軟體工程實務', $updated['course_name']);
        $this->assertSame('pending', $updated['status']);

        // 另一位老師無法修改或刪除
        $this->actingAs($this->teacherB)->postForm('schedules/update/' . $row['id'], [
            'course_name'   => '惡意竄改',
            'room_id'       => 1,
            'schedule_date' => $this->date,
            'start_time'    => '13:00',
            'end_time'      => '15:00',
        ])->assertRedirectTo(url_to('schedules'));
        $this->assertSame('軟體工程實務', $model->find($row['id'])['course_name']);

        // 本人可刪除待審核課程
        $this->actingAs($this->teacherA)->postForm('schedules/delete/' . $row['id'])
            ->assertRedirectTo(url_to('schedules'));
        $this->assertNull($model->find($row['id']));
    }

    public function testApprovedScheduleIsLockedForBothTeacherAndAdmin(): void
    {
        $model = new ScheduleModel();
        $id = (int) $model->insert([
            'teacher_id'      => (int) $this->teacherA->id,
            'room_id'         => 1,
            'course_name'     => '已核准鎖定課程',
            'schedule_date'   => null,
            'day_of_week'     => 3,
            'start_time'      => '09:10:00',
            'end_time'        => '11:00:00',
            'status'          => 'approved',
            'preference_rank' => 1,
        ], true);

        // 教師與管理員頁面皆應顯示唯讀鎖定標示，不顯示該筆修改／刪除表單
        foreach ([$this->teacherA, $this->admin] as $actor) {
            $page = $this->actingAs($actor)->get('scheduling');
            $page->assertOK();
            $page->assertSee('已核准鎖定');
            $page->assertSee('課程已核准並鎖定，不可再修改或儲存');
            $page->assertDontSee('schedules/update/' . $id);
            $page->assertDontSee('schedules/delete/' . $id);
            $page->assertDontSee('name="status"');
        }

        // 教師直接 POST 修改／刪除已核准課程應被後端擋下
        $blockedUpdate = $this->actingAs($this->teacherA)->postForm('schedules/update/' . $id, [
            'course_name'   => '企圖修改已核准課',
            'room_id'       => 2,
            'schedule_type' => 'weekly',
            'day_of_week'   => 4,
            'start_time'    => '13:30',
            'end_time'      => '15:20',
        ]);
        $blockedUpdate->assertRedirectTo(url_to('schedules'));
        $blockedUpdate->assertSessionHas('error', '此排課已通過管理員審核並鎖定，無法自行修改；如需異動請聯繫管理員。');
        $this->assertSame('已核准鎖定課程', $model->find($id)['course_name']);

        $blockedDelete = $this->actingAs($this->teacherA)->postForm('schedules/delete/' . $id);
        $blockedDelete->assertRedirectTo(url_to('schedules'));
        $blockedDelete->assertSessionHas('error', '此排課已通過管理員審核並鎖定，無法自行刪除；如需異動請聯繫管理員。');
        $this->assertNotNull($model->find($id));

        // 管理員直接 POST 修改／刪除／拖曳已核准課程也應被鎖定擋下
        $adminUpdate = $this->actingAs($this->admin)->postForm('schedules/update/' . $id, [
            'teacher_id'    => $this->teacherA->id,
            'course_name'   => '管理員企圖修改已核准課',
            'room_id'       => 2,
            'schedule_type' => 'weekly',
            'day_of_week'   => 4,
            'start_time'    => '13:30',
            'end_time'      => '15:20',
        ]);
        $adminUpdate->assertRedirectTo(url_to('schedules'));
        $adminUpdate->assertSessionHas('error', '此排課已核准並鎖定，無法再儲存或修改。');
        $this->assertSame('已核准鎖定課程', $model->find($id)['course_name']);

        $adminDelete = $this->actingAs($this->admin)->postForm('schedules/delete/' . $id);
        $adminDelete->assertRedirectTo(url_to('schedules'));
        $adminDelete->assertSessionHas('error', '此排課已核准並鎖定，無法刪除。');
        $this->assertNotNull($model->find($id));

        $adminDrag = $this->actingAs($this->admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
            ])
            ->withBodyFormat('json')
            ->post('schedules/drag-update', [
                'id'            => $id,
                'schedule_date' => null,
                'day_of_week'   => 4,
                'start_time'    => '13:30:00',
                'end_time'      => '15:20:00',
            ]);
        $adminDrag->assertStatus(422);
        $this->assertSame('09:10:00', $model->find($id)['start_time']);
    }

    public function testAdminSeesConflictsAndCanAssignApproveAndDragUpdate(): void
    {
        $model = new ScheduleModel();
        $idA = (int) $model->insert([
            'teacher_id'    => (int) $this->teacherA->id,
            'room_id'       => 1,
            'course_name'   => '資料庫系統',
            'schedule_date' => $this->date,
            'day_of_week'   => (int) date('N', strtotime($this->date)),
            'start_time'    => '09:00:00',
            'end_time'      => '11:00:00',
            'status'        => 'pending',
        ], true);
        $model->insert([
            'teacher_id'    => (int) $this->teacherB->id,
            'room_id'       => 1,
            'course_name'   => '作業系統',
            'schedule_date' => $this->date,
            'day_of_week'   => (int) date('N', strtotime($this->date)),
            'start_time'    => '10:00:00',
            'end_time'      => '12:00:00',
            'status'        => 'approved',
        ], false);

        $page = $this->actingAs($this->admin)->get('scheduling');
        $page->assertOK();
        $page->assertSee('管理員模式');
        $page->assertSee('時間衝突課程清單（目前共 1 組衝突）');
        $page->assertSee('資料庫系統');
        $page->assertSee('作業系統');
        $page->assertSee('定位課程 A');

        // 管理員先透過 drag-update API 拖曳待審核課程 A 調整時段
        $drag = $this->actingAs($this->admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
            ])
            ->withBodyFormat('json')
            ->post('schedules/drag-update', [
                'id'            => $idA,
                'schedule_date' => $this->date,
                'start_time'    => '14:00:00',
                'end_time'      => '16:00:00',
            ]);

        $drag->assertOK();
        $json = json_decode($drag->getJSON(), true);
        $this->assertSame('success', $json['status'] ?? null);
        $this->assertSame('14:00:00', $model->find($idA)['start_time']);

        // 接著管理員改老師並按核准按鈕
        $this->actingAs($this->admin)->postForm('schedules/update/' . $idA, [
            'teacher_id'    => $this->teacherB->id,
            'course_name'   => '資料庫系統',
            'room_id'       => 2,
            'schedule_date' => $this->date,
            'start_time'    => '14:00',
            'end_time'      => '16:00',
            'quick_status'  => 'approved',
        ])->assertRedirectTo(url_to('schedules'));

        $after = $model->find($idA);
        $this->assertSame('approved', $after['status']);
        $this->assertSame((int) $this->teacherB->id, (int) $after['teacher_id']);
    }

    public function testScheduleCreationIsBlockedByConflictingReservation(): void
    {
        (new ReservationService())->create((int) $this->member->id, [
            'room_id'      => 1,
            'date'         => $this->date,
            'start_period' => 'f',
            'end_period'   => 'g',
            'purpose'      => '社團會議',
            'items'        => [],
        ], '127.0.0.1');

        $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '衝突課程測試',
            'room_id'       => 1,
            'schedule_date' => $this->date,
            'start_time'    => '15:00',
            'end_time'      => '17:00',
        ])->assertRedirectTo(url_to('schedules'));

        $this->assertNull((new ScheduleModel())->where('course_name', '衝突課程測試')->first());
    }

    public function testRejectedTeacherCannotBeAssignedAndOutOfHoursIsBlocked(): void
    {
        $rejectedTeacher = $this->makeUser('rejectedteacher', 'teacher');
        auth()->getProvider()->update($rejectedTeacher->id, ['status' => 'rejected']);

        // 頁面不應列出未核准老師，且教室名稱不應重複房號
        $page = $this->actingAs($this->admin)->get('scheduling');
        $page->assertOK();
        $page->assertDontSee('rejectedteacher');
        $page->assertSee('112 階梯教室');
        $page->assertDontSee('112 112 階梯教室');

        // 嘗試強行指派已退件老師應被擋下
        $this->actingAs($this->admin)->postForm('schedules/create', [
            'teacher_id'    => $rejectedTeacher->id,
            'course_name'   => '無效老師課程',
            'room_id'       => 1,
            'schedule_date' => $this->date,
            'start_time'    => '09:00',
            'end_time'      => '11:00',
        ])->assertRedirectTo(url_to('schedules'));
        $this->assertNull((new ScheduleModel())->where('course_name', '無效老師課程')->first());

        // 超出 08:00-22:20 開放時段應被擋下並保留輸入
        $outOfHours = $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '深夜課程測試',
            'room_id'       => 1,
            'schedule_date' => $this->date,
            'start_time'    => '06:00',
            'end_time'      => '07:30',
        ]);
        $outOfHours->assertRedirectTo(url_to('schedules'));
        $outOfHours->assertSessionHas('error', '排課時段需介於 08:00 至 22:20 之間。');
        $this->assertNull((new ScheduleModel())->where('course_name', '深夜課程測試')->first());
    }

    public function testWeeklyRecurringScheduleWorksAcrossWeeksDragUpdateAndReservations(): void
    {
        // 教師建立「每週五 09:00-12:00」每週固定課程
        $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '每週軟體工程',
            'room_id'       => 1,
            'schedule_type' => 'weekly',
            'day_of_week'   => 5,
            'start_time'    => '09:00',
            'end_time'      => '12:00',
        ])->assertRedirectTo(url_to('schedules'));

        $model = new ScheduleModel();
        $row   = $model->where('course_name', '每週軟體工程')->first();
        $this->assertNotNull($row);
        $this->assertNull($row['schedule_date']);
        $this->assertSame(5, (int) $row['day_of_week']);
        $this->assertSame('pending', $row['status']);

        // 驗證模組二 ScheduleDirectory 在未來任一個星期五都能偵測到這門每週課
        $nextFriday = date('Y-m-d', strtotime('next friday', strtotime('+14 days')));
        $hits = (new ScheduleDirectory($this->db))->overlapping(1, $nextFriday, '09:10', '11:00');
        $this->assertCount(1, $hits);
        $this->assertSame('每週軟體工程', $hits[0]['course_name']);

        // 在同一天（下下個週五）新增單次課程，管理員應看到交叉衝堂提示
        $model->insert([
            'teacher_id'    => (int) $this->teacherB->id,
            'room_id'       => 1,
            'course_name'   => '週五單次演講',
            'schedule_date' => $nextFriday,
            'day_of_week'   => 5,
            'start_time'    => '10:00:00',
            'end_time'      => '11:30:00',
            'status'        => 'approved',
        ], false);

        $adminPage = $this->actingAs($this->admin)->get('scheduling');
        $adminPage->assertOK();
        $adminPage->assertSee('時間衝突課程清單（目前共 1 組衝突）');
        $adminPage->assertSee('每週五');

        // 管理員拖曳每週課程至每週三 14:00-16:00，應保持 schedule_date 為 null 並更新 day_of_week=3
        $drag = $this->actingAs($this->admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
            ])
            ->withBodyFormat('json')
            ->post('schedules/drag-update', [
                'id'            => $row['id'],
                'schedule_date' => null,
                'day_of_week'   => 3,
                'start_time'    => '14:00:00',
                'end_time'      => '16:00:00',
            ]);
        $drag->assertOK();
        $after = $model->find($row['id']);
        $this->assertNull($after['schedule_date']);
        $this->assertSame(3, (int) $after['day_of_week']);
        $this->assertSame('14:00:00', $after['start_time']);

        // 驗證若未來某個週二已有預約，則無法建立該教室每週二同時段的固定排課
        $futureTuesday = date('Y-m-d', strtotime('next tuesday', strtotime('+7 days')));
        (new ReservationService())->create((int) $this->member->id, [
            'room_id'      => 2,
            'date'         => $futureTuesday,
            'start_period' => 'f',
            'end_period'   => 'g',
            'purpose'      => '系學會活動',
            'items'        => [],
        ], '127.0.0.1');

        $blocked = $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '每週二衝突課',
            'room_id'       => 2,
            'schedule_type' => 'weekly',
            'day_of_week'   => 2,
            'start_time'    => '15:00',
            'end_time'      => '17:00',
        ]);
        $blocked->assertRedirectTo(url_to('schedules'));
        $this->assertNull($model->where('course_name', '每週二衝突課')->first());
    }

    public function testAdminQuickApproveRejectAndTeacherCannotSelfApprove(): void
    {
        $model = new ScheduleModel();
        $id = (int) $model->insert([
            'teacher_id'    => (int) $this->teacherA->id,
            'room_id'       => 1,
            'course_name'   => '一鍵審核測試課',
            'schedule_date' => null,
            'day_of_week'   => 4,
            'start_time'    => '09:10:00',
            'end_time'      => '12:00:00',
            'status'        => 'pending',
        ], true);

        // 教師不能透過 quick_status 自行核准
        $this->actingAs($this->teacherA)->postForm('schedules/update/' . $id, [
            'course_name'   => '一鍵審核測試課',
            'room_id'       => 1,
            'schedule_type' => 'weekly',
            'day_of_week'   => 4,
            'start_time'    => '09:10',
            'end_time'      => '12:00',
            'quick_status'  => 'approved',
        ])->assertRedirectTo(url_to('schedules'));
        $this->assertSame('pending', $model->find($id)['status']);

        // 管理員頁面應顯示節次快選、搜尋與核准／退件按鈕
        $adminPage = $this->actingAs($this->admin)->get('scheduling');
        $adminPage->assertOK();
        $adminPage->assertSee('暨大節次快選');
        $adminPage->assertSee('搜尋課程');
        $adminPage->assertSee('日曆顯示教室已借用');
        $adminPage->assertSee('value="approved"');
        $adminPage->assertSee('value="rejected"');

        // 管理員先一鍵退件
        $reject = $this->actingAs($this->admin)->postForm('schedules/update/' . $id, [
            'teacher_id'    => $this->teacherA->id,
            'course_name'   => '一鍵審核測試課',
            'room_id'       => 1,
            'schedule_type' => 'weekly',
            'day_of_week'   => 4,
            'start_time'    => '09:10',
            'end_time'      => '12:00',
            'quick_status'  => 'rejected',
        ]);
        $reject->assertRedirectTo(url_to('schedules'));
        $reject->assertSessionHas('message', '已退件該筆排課！');
        $this->assertSame('rejected', $model->find($id)['status']);

        // 管理員再一鍵核准（核准後即鎖定）
        $approve = $this->actingAs($this->admin)->postForm('schedules/update/' . $id, [
            'teacher_id'    => $this->teacherA->id,
            'course_name'   => '一鍵審核測試課',
            'room_id'       => 1,
            'schedule_type' => 'weekly',
            'day_of_week'   => 4,
            'start_time'    => '09:10',
            'end_time'      => '12:00',
            'quick_status'  => 'approved',
        ]);
        $approve->assertRedirectTo(url_to('schedules'));
        $approve->assertSessionHas('message', '已核准該筆排課！');
        $this->assertSame('approved', $model->find($id)['status']);
    }

    public function testArrayInputIsRejectedWithoutCrashingThePage(): void
    {
        $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'schedule_type' => ['single'],
            'room_id'       => [1],
            'course_name'   => ['陣列注入'],
            'day_of_week'   => [1],
            'schedule_date' => [$this->date],
            'start_time'    => ['09:00'],
            'end_time'      => ['11:00'],
        ])->assertRedirectTo(url_to('schedules'));
        $this->assertSame('請選擇現有教室。', session('error'));
        $this->assertSame(0, (new ScheduleModel())->countAllResults());

        // 下一頁會用 old() 回填被改成陣列的欄位，不可以 500
        $arrays = ['schedule_type' => ['single'], 'room_id' => [1], 'course_name' => ['x'], 'day_of_week' => [1],
            'schedule_date' => ['x'], 'start_time' => ['x'], 'end_time' => ['x'], 'teacher_id' => [1]];
        $this->actingAs($this->teacherA)
            ->withSession(['_ci_old_input' => ['get' => [], 'post' => $arrays]])
            ->get('scheduling')->assertOK();
    }

    public function testScheduleOverlappingAReservationCanStillBeRejected(): void
    {
        // 舊資料：先有人借了教室，之後才出現同時段的待審課（例如直接匯入）
        (new ReservationService())->create((int) $this->member->id, [
            'room_id'      => 1,
            'date'         => $this->date,
            'start_period' => 'f',
            'end_period'   => 'g',
            'purpose'      => '社團會議',
            'items'        => [],
        ], '127.0.0.1');
        $model = new ScheduleModel();
        $id = (int) $model->insert([
            'teacher_id'    => (int) $this->teacherB->id,
            'room_id'       => 1,
            'course_name'   => '撞到借用的課',
            'schedule_date' => $this->date,
            'day_of_week'   => (int) date('N', strtotime($this->date)),
            'start_time'    => '14:30:00',
            'end_time'      => '16:20:00',
            'status'        => 'pending',
        ], true);
        $form = [
            'teacher_id'    => $this->teacherB->id,
            'course_name'   => '撞到借用的課',
            'room_id'       => 1,
            'schedule_type' => 'single',
            'schedule_date' => $this->date,
            'start_time'    => '14:30',
            'end_time'      => '16:20',
        ];

        // 核准會被借用擋下
        $this->actingAs($this->admin)->postForm('schedules/update/' . $id, $form + ['quick_status' => 'approved']);
        $this->assertStringContainsString('已有借用紀錄', (string) session('error'));
        $this->assertSame('pending', $model->find($id)['status']);

        // 退件不檢查借用，可以退掉
        $this->actingAs($this->admin)->postForm('schedules/update/' . $id, $form + ['quick_status' => 'rejected'])
            ->assertSessionHas('message', '已退件該筆排課！');
        $this->assertSame('rejected', $model->find($id)['status']);
    }

    public function testPastSingleDateIsBlockedButExistingPastScheduleCanBeEdited(): void
    {
        $model = new ScheduleModel();
        $yesterday = TimeSlot::now()->subDays(1)->toDateString();

        $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'   => '過去的課',
            'room_id'       => 1,
            'schedule_type' => 'single',
            'schedule_date' => $yesterday,
            'start_time'    => '09:00',
            'end_time'      => '11:00',
        ])->assertRedirectTo(url_to('schedules'));
        $this->assertSame('排課日期不能早於今天。', session('error'));
        $this->assertNull($model->where('course_name', '過去的課')->first());

        // 已經存在、還沒核准的過去課程（核准後會鎖定），不改日期只改課名仍可儲存
        $id = (int) $model->insert([
            'teacher_id'    => (int) $this->teacherA->id,
            'room_id'       => 1,
            'course_name'   => '上週的課',
            'schedule_date' => $yesterday,
            'day_of_week'   => (int) date('N', strtotime($yesterday)),
            'start_time'    => '09:00:00',
            'end_time'      => '11:00:00',
            'status'        => 'pending',
        ], true);
        $this->actingAs($this->teacherA)->postForm('schedules/update/' . $id, [
            'course_name'   => '上週的課（補記）',
            'room_id'       => 1,
            'schedule_type' => 'single',
            'schedule_date' => $yesterday,
            'start_time'    => '09:00',
            'end_time'      => '11:00',
        ])->assertSessionHas('message');
        $this->assertSame('上週的課（補記）', $model->find($id)['course_name']);
    }

    public function testAdminCannotApproveOrDragIntoConflictingApprovedSchedule(): void
    {
        $model = new ScheduleModel();
        $approvedId = (int) $model->insert([
            'teacher_id'      => (int) $this->teacherA->id,
            'room_id'         => 1,
            'course_name'     => '已核准主課',
            'schedule_date'   => null,
            'day_of_week'     => 2,
            'start_time'      => '09:10:00',
            'end_time'        => '12:00:00',
            'status'          => 'approved',
            'preference_rank' => 1,
        ], true);

        $pendingId = (int) $model->insert([
            'teacher_id'      => (int) $this->teacherB->id,
            'room_id'         => 1,
            'course_name'     => '衝堂待審課',
            'schedule_date'   => null,
            'day_of_week'     => 2,
            'start_time'      => '10:10:00',
            'end_time'        => '12:00:00',
            'status'          => 'pending',
            'preference_rank' => 2,
        ], true);

        // 管理員嘗試一鍵核准與已核准課程衝堂的課，應被擋下
        $blockedApprove = $this->actingAs($this->admin)->postForm('schedules/update/' . $pendingId, [
            'teacher_id'      => $this->teacherB->id,
            'course_name'     => '衝堂待審課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 2,
            'start_time'      => '10:10',
            'end_time'        => '12:00',
            'preference_rank' => 2,
            'quick_status'    => 'approved',
        ]);
        $blockedApprove->assertRedirectTo(url_to('schedules'));
        $this->assertStringContainsString('無法核准', (string) session('error'));
        $this->assertSame('pending', $model->find($pendingId)['status']);

        // 管理員直接新增會自動核准的衝堂課程，也應被擋下
        $blockedCreate = $this->actingAs($this->admin)->postForm('schedules/create', [
            'teacher_id'      => $this->teacherB->id,
            'course_name'     => '管理員衝堂新課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 2,
            'start_time'      => '09:10',
            'end_time'        => '11:00',
            'preference_rank' => 1,
        ]);
        $blockedCreate->assertRedirectTo(url_to('schedules'));
        $this->assertStringContainsString('無法核准', (string) session('error'));
        $this->assertNull($model->where('course_name', '管理員衝堂新課')->first());

        // 已核准課程無法拖曳（回傳 422 鎖定提示）
        $otherApprovedId = (int) $model->insert([
            'teacher_id'      => (int) $this->teacherA->id,
            'room_id'         => 2,
            'course_name'     => '同一老師下午課',
            'schedule_date'   => null,
            'day_of_week'     => 2,
            'start_time'      => '13:30:00',
            'end_time'        => '15:20:00',
            'status'          => 'approved',
            'preference_rank' => 1,
        ], true);

        $blockedDrag = $this->actingAs($this->admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
            ])
            ->withBodyFormat('json')
            ->post('schedules/drag-update', [
                'id'            => $otherApprovedId,
                'schedule_date' => null,
                'day_of_week'   => 2,
                'start_time'    => '10:10:00',
                'end_time'      => '12:00:00',
            ]);
        $blockedDrag->assertStatus(422);
        $dragJson = json_decode($blockedDrag->getJSON(), true);
        $this->assertSame('error', $dragJson['status'] ?? null);
        $this->assertStringContainsString('已鎖定', (string) ($dragJson['message'] ?? ''));
        $this->assertSame('13:30:00', $model->find($otherApprovedId)['start_time']);
        $this->assertSame('approved', $model->find($approvedId)['status']);
    }

    public function testPreferenceRankNotesRejectReasonAndConflictWarning(): void
    {
        $model = new ScheduleModel();

        // 無效志願順位應被擋下
        $invalidRank = $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'     => '無效志願課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 1,
            'start_time'      => '09:10',
            'end_time'        => '11:00',
            'preference_rank' => 9,
        ]);
        $invalidRank->assertRedirectTo(url_to('schedules'));
        $invalidRank->assertSessionHas('error', '志願順位需為第 1 至第 3 志願。');

        // 教師 A 建立第 2 志願與備註
        $this->actingAs($this->teacherA)->postForm('schedules/create', [
            'course_name'     => '資料結構志願課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 1,
            'start_time'      => '09:10',
            'end_time'        => '11:00',
            'preference_rank' => 2,
            'notes'           => '預計修課 60 人，需電腦教室',
        ])->assertRedirectTo(url_to('schedules'));

        $rowA = $model->where('course_name', '資料結構志願課')->first();
        $this->assertNotNull($rowA);
        $this->assertSame(2, (int) $rowA['preference_rank']);
        $this->assertSame('預計修課 60 人，需電腦教室', $rowA['notes']);

        // 教師 B 送出重疊時段，仍可建立待審核志願但應收到衝堂提醒 warning
        $overlapCreate = $this->actingAs($this->teacherB)->postForm('schedules/create', [
            'course_name'     => '演算法志願課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 1,
            'start_time'      => '10:10',
            'end_time'        => '12:00',
            'preference_rank' => 1,
        ]);
        $overlapCreate->assertRedirectTo(url_to('schedules'));
        $overlapCreate->assertSessionHas('message', '排課資料已新增！');
        $this->assertStringContainsString('資料結構志願課', (string) session('warning'));

        $rowB = $model->where('course_name', '演算法志願課')->first();
        $this->assertNotNull($rowB);

        // 管理員退件並附帶退件原因
        $this->actingAs($this->admin)->postForm('schedules/update/' . $rowB['id'], [
            'teacher_id'      => $this->teacherB->id,
            'course_name'     => '演算法志願課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 1,
            'start_time'      => '10:10',
            'end_time'        => '12:00',
            'preference_rank' => 1,
            'quick_status'    => 'rejected',
            'reject_reason'   => '此時段已優先保留給既有課程，請改選週三',
        ])->assertRedirectTo(url_to('schedules'));

        $rejectedB = $model->find($rowB['id']);
        $this->assertSame('rejected', $rejectedB['status']);
        $this->assertSame('此時段已優先保留給既有課程，請改選週三', $rejectedB['reject_reason']);

        // 教師 B 進入頁面應看到退件原因、志願順位與匯出按鈕
        $teacherPage = $this->actingAs($this->teacherB)->get('scheduling');
        $teacherPage->assertOK();
        $teacherPage->assertSee('退件原因：');
        $teacherPage->assertSee('此時段已優先保留給既有課程，請改選週三');
        $teacherPage->assertSee('第 1 志願');
        $teacherPage->assertSee('匯出課表 CSV');
        $teacherPage->assertSee('列印課表');

        // 教師 B 修改時間重新送審後，退件原因應被清除且回到 pending
        $this->actingAs($this->teacherB)->postForm('schedules/update/' . $rowB['id'], [
            'course_name'     => '演算法志願課',
            'room_id'         => 1,
            'schedule_type'   => 'weekly',
            'day_of_week'     => 3,
            'start_time'      => '10:10',
            'end_time'        => '12:00',
            'preference_rank' => 1,
        ])->assertRedirectTo(url_to('schedules'));

        $resubmittedB = $model->find($rowB['id']);
        $this->assertSame('pending', $resubmittedB['status']);
        $this->assertNull($resubmittedB['reject_reason']);
    }
}
