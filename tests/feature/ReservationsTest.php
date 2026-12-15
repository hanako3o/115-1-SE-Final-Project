<?php

namespace Tests\Feature;

use App\Libraries\Reservations\ReservationService;
use App\Libraries\Reservations\TimeSlot;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * 模組二：預約借用的流程、權限與資料安全。
 * rooms 與 schedules 由其他模組維護，這裡在測試資料庫自建最小欄位版本。
 *
 * @internal
 */
final class ReservationsTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;

    private User $member;
    private User $other;
    private User $admin;
    private string $date;

    /** @var list<string> 測試自己建的表（其他模組的 migration 還沒進來時才建），tearDown 時刪掉 */
    private array $createdTables = [];

    protected function setUp(): void
    {
        parent::setUp();
        // 頻率限制的計數存在快取。每個測試的快取是新的假快取，但 throttler 是共用實例、還抓著舊的，要重建
        \Config\Services::resetSingle('throttler');
        \Config\Services::throttler()->setTestTime(time());   // 固定時間：電腦慢時額度才不會在測試途中補回來

        $forge = \Config\Database::forge($this->DBGroup);
        // tableExists(..., false) 在 SQLite 不會加表名前綴，所以清快取後用預設的寫法查
        $this->db->resetDataCache();
        if (! $this->db->tableExists('rooms')) {
            $this->createdTables[] = 'rooms';
        }
        $forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 20],
            'name' => ['type' => 'VARCHAR', 'constraint' => 50],
            'floor' => ['type' => 'VARCHAR', 'constraint' => 12],
        ]);
        $forge->addKey('id', true);
        $forge->createTable('rooms', true);
        $this->db->table('rooms')->insertBatch([
            ['code' => 'M101', 'name' => '會議室', 'floor' => '1F'],
            ['code' => 'M202', 'name' => '研討室', 'floor' => '2F'],
        ]);

        $this->member = $this->makeUser('member1', 'member');
        $this->other  = $this->makeUser('member2', 'member');
        $this->admin  = $this->makeUser('admin1', 'admin');
        $this->date   = TimeSlot::now()->addDays(7)->toDateString();

        $this->db->table('items')->insert(['name' => '投影筆', 'quantity' => 2]);
    }

    protected function tearDown(): void
    {
        auth('session')->getAuthenticator()->logout();
        $forge = \Config\Database::forge($this->DBGroup);
        foreach ($this->createdTables as $table) {
            $forge->dropTable($table, true);
        }
        parent::tearDown();
    }

    private function makeUser(string $name, string $group): User
    {
        $users = auth()->getProvider();
        $user  = new User(['username' => $name, 'email' => $name . '@example.test', 'password' => 'Secret-' . $name . '-123']);
        $users->save($user);
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $user = $users->findById($id);
        $user->syncGroups($group);

        return $user;
    }

    private function form(array $overrides = []): array
    {
        return array_merge(['room_id' => 1, 'date' => $this->date, 'start_period' => 'b', 'end_period' => 'c', 'purpose' => '專題討論', 'items' => []], $overrides);
    }

    private function book(User $user, array $overrides = []): int
    {
        return (new ReservationService())->create((int) $user->id, $this->form($overrides), '127.0.0.1');
    }

    private function post(string $path, array $data = [])
    {
        // 真實 HTTP 表單的值一律是字串
        array_walk_recursive($data, static function (&$value) { $value = (string) $value; });

        return $this->call('POST', $path, $data + [csrf_token() => csrf_hash()]);
    }

    /** 排課模組的 schedules 表（最小欄位版本；排課的 migration 已經在就沿用） */
    private function makeSchedulesTable(): void
    {
        $forge = \Config\Database::forge($this->DBGroup);
        $this->db->resetDataCache();
        if (! $this->db->tableExists('schedules')) {
            $this->createdTables[] = 'schedules';
        }
        $forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true], 'teacher_id' => ['type' => 'INT'], 'room_id' => ['type' => 'INT', 'null' => true],
            'course_name' => ['type' => 'VARCHAR', 'constraint' => 100], 'schedule_date' => ['type' => 'DATE', 'null' => true], 'day_of_week' => ['type' => 'TINYINT', 'null' => true],
            'start_time' => ['type' => 'TIME'], 'end_time' => ['type' => 'TIME'], 'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending'],
        ]);
        $forge->addKey('id', true);
        $forge->createTable('schedules', true);
    }

    /** 測試環境裡 404 會直接丟例外（正式環境是 404 頁） */
    private function notFound(callable $request): void
    {
        try {
            $request();
            $this->fail('應該是 404');
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return list<array<string, mixed>> 操作紀錄，舊的在前 */
    private function audit(array $where = []): array
    {
        return $this->db->table('reservation_audit_logs')->where($where)->orderBy('id')->get()->getResultArray();
    }

    public function testGuestIsSentToLogin(): void
    {
        $this->get('reservations')->assertRedirectTo(site_url('login'));
        $this->get('reservations/admin')->assertRedirectTo(site_url('login'));
    }

    public function testGuestCanSeeRoomUsageWithoutDetails(): void
    {
        $this->book($this->other, ['purpose' => '私人用途']);

        $page = $this->get('reservations/calendar?room_id=1');
        $page->assertOK();
        $page->assertSee('timeGridWeek');
        $page->assertSee('需先登入');
        $page->assertDontSee('我的借用紀錄');

        $query  = ['room_id' => 1, 'start' => $this->date, 'end' => date('Y-m-d', strtotime($this->date . ' +1 day'))];
        $result = $this->get('reservations/events', $query);
        $result->assertOK();
        $json   = $result->getJSON();
        $events = json_decode($json, true);
        $this->assertSame('已預約（待審核）', $events[0]['title']);
        $this->assertStringNotContainsString('私人用途', $json);
        $this->assertStringNotContainsString('member2', $json);

        // 其他預約功能仍要登入
        $this->get('reservations/new')->assertRedirectTo(site_url('login'));
        $this->get('reservations/availability?date=' . $this->date . '&start_period=b&end_period=c')->assertRedirectTo(site_url('login'));
        $this->get('reservations/events?room_id=1%20OR%201=1&start=2026-01-01&end=2026-01-08')->assertStatus(400);
    }

    public function testHomepageShowsUsageCalendarFirst(): void
    {
        // 首頁預設是教室清單，分頁順序：教室清單 → 借用情況 → 樓層平面圖
        $home = (string) $this->get('/')->response()->getBody();
        $this->assertStringContainsString('<title>教室清單', $home);
        $this->assertStringNotContainsString('class="usage-grid"', $home);
        $this->assertStringContainsString('aria-current="page">教室清單</a>', $home);
        $this->assertLessThan(strpos($home, '>借用情況</a>', strpos($home, 'spaces-view-switch')), strpos($home, '>教室清單</a>'), '教室清單是第一個分頁');

        // 借用情況：全部教室一天總覽
        $usage = (string) $this->get('/?view=usage')->response()->getBody();
        $this->assertStringContainsString('<title>借用情況', $usage);
        $this->assertStringContainsString('class="usage-grid"', $usage);
        $this->assertStringNotContainsString('timeGridWeek', $usage);
        $this->assertSame(2, substr_count($usage, 'aria-current="page">借用情況'), '導覽列與分頁都標成目前頁面');

        // 帶 room_id 是單間教室整週
        $page = $this->get('/?room_id=2');
        $page->assertOK();
        $page->assertSee('timeGridWeek');
        $body = (string) $page->response()->getBody();
        $this->assertStringContainsString('<option value="2" selected>', $body);
        $this->assertStringContainsString('aria-current="page">單間教室（整週）', $body);
        $this->get('/?view=usage&room_id=2')->assertSee('timeGridWeek');

        // 教室不存在或亂帶時改顯示第一間，不出錯
        $this->get('/?room_id=999')->assertOK();
        $this->get("/?room_id=1'%20OR%201=1--")->assertOK();

        // 教室清單、樓層平面圖、舊的 /?floor= 網址照常
        foreach (['spaces', 'spaces?floor=2F', '/?floor=2F', '/?view=list'] as $path) {
            $list = $this->get($path);
            $list->assertOK();
            $this->assertStringContainsString('<title>教室清單', (string) $list->response()->getBody(), $path);
        }
        foreach (['spaces?view=map', '/?view=map'] as $path) {
            $this->assertStringContainsString('<title>樓層平面圖', (string) $this->get($path)->response()->getBody(), $path);
        }
    }

    public function testUsageOverviewShowsEveryRoomAndPeriodWithoutPrivateDetails(): void
    {
        $this->book($this->other, ['purpose' => '私人用途', 'start_period' => 'b', 'end_period' => 'c']);
        $approved = $this->book($this->member, ['room_id' => 2, 'start_period' => 'f', 'end_period' => 'g']);
        $this->db->table('reservations')->where('id', $approved)->update(['status' => 'approved']);
        (new \App\Models\ScheduleModel())->insert([
            'teacher_id' => (int) $this->admin->id, 'room_id' => 1, 'course_name' => '軟體工程',
            'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)),
            'start_time' => '13:30:00', 'end_time' => '15:20:00', 'status' => 'approved',
        ]);

        $page = $this->get('/?date=' . $this->date);
        $page->assertOK();
        $body  = (string) $page->response()->getBody();
        $cells = array_map(static fn ($t) => html_entity_decode($t, ENT_QUOTES | ENT_HTML5), preg_match_all('/<td class="[^"]*" title="([^"]*)"/', $body, $m) ? $m[1] : []);
        $this->assertCount(2 * count(TimeSlot::PERIODS), $cells, '每間教室每一節一格');
        $this->assertContains('M101 會議室 第 b 節 09:10–10:00：已有人申請，待審核', $cells);
        $this->assertContains('M202 研討室 第 f 節 14:30–15:20：已有人借用', $cells);
        $this->assertContains('M101 會議室 第 e 節 13:30–14:20：上課：軟體工程', $cells);
        $this->assertContains('M101 會議室 第 a 節 08:10–09:00：可借', $cells);

        // 可借的格子直接帶去預約表單；不顯示用途、借用人
        $this->assertStringContainsString(esc(site_url('reservations/new') . '?' . http_build_query(['room_id' => 1, 'date' => $this->date, 'start_period' => 'a']), 'attr'), $body);
        $this->assertStringNotContainsString('私人用途', $body);
        $this->assertStringNotContainsString('member2', $body);

        // 過去的日子變淡、不能點去預約
        $past = (string) $this->get('/?date=' . TimeSlot::now()->subDays(1)->toDateString())->response()->getBody();
        $this->assertStringContainsString('is-past', $past);
        $this->assertStringNotContainsString(esc(site_url('reservations/new'), 'attr') . '?', $past);

        // 日期亂帶、太遠都回到今天，不出錯
        $today = TimeSlot::now()->toDateString();
        foreach (['2026-13-40', "2026-01-01' OR 1=1--", '2099-01-01', '1999-01-01'] as $bad) {
            $result = $this->get('/?date=' . rawurlencode($bad));
            $result->assertOK();
            $this->assertStringContainsString('value="' . $today . '"', (string) $result->response()->getBody(), $bad);
        }
    }

    public function testNavigationShowsOnlyLinksTheVisitorCanUse(): void
    {
        $teacher = $this->makeUser('teacher9', 'teacher');
        $cases = [
            [null, [], ['預約借用', '志願排課']],
            [$this->member, ['預約借用'], ['志願排課']],
            [$teacher, ['預約借用', '志願排課'], []],
            [$this->admin, ['預約借用', '志願排課'], []],
        ];
        foreach ($cases as [$user, $shown, $hidden]) {
            $page = $user === null ? $this->get('spaces') : $this->actingAs($user)->get('spaces');
            preg_match('#<div class="site-links">(.*?)</div>#s', (string) $page->response()->getBody(), $nav);
            $who = $user === null ? '訪客' : $user->username;
            $this->assertStringContainsString('借用情況', $nav[1], $who);
            foreach ($shown as $label) {
                $this->assertStringContainsString('>' . $label . '</a>', $nav[1], $who . ' 應看到 ' . $label);
            }
            foreach ($hidden as $label) {
                $this->assertStringNotContainsString('>' . $label . '</a>', $nav[1], $who . ' 不應看到 ' . $label);
            }
        }
    }

    public function testGuestCalendarLookupIsThrottledByIp(): void
    {
        $query = ['room_id' => 1, 'start' => $this->date, 'end' => date('Y-m-d', strtotime($this->date . ' +1 day'))];
        for ($i = 0; $i < \App\Controllers\Reservations\Calendar::GUEST_EVENTS_PER_MINUTE; $i++) {
            $this->get('reservations/events', $query)->assertOK();
        }
        $this->get('reservations/events', $query)->assertStatus(429);

        // 登入的人不受訪客額度影響
        $this->actingAs($this->member)->get('reservations/events', $query)->assertOK();
    }

    public function testMemberCreatesPendingReservationWithLog(): void
    {
        $result = $this->actingAs($this->member)->post('reservations', $this->form(['items' => [1 => 1]]));

        $result->assertRedirectTo(site_url('reservations'));
        $this->seeInDatabase('reservations', ['user_id' => $this->member->id, 'room_id' => 1, 'start_time' => '09:10:00', 'end_time' => '11:00:00', 'status' => 'pending']);
        $this->seeInDatabase('reservation_items', ['item_id' => 1, 'qty' => 1]);
        $this->seeInDatabase('reservation_logs', ['action' => 'created', 'to_status' => 'pending', 'actor_id' => $this->member->id, 'ip_address' => '0.0.0.0']);
    }

    public function testUserIdComesFromLoginNotFromForm(): void
    {
        $this->actingAs($this->member)->post('reservations', $this->form(['user_id' => $this->other->id, 'status' => 'approved']));

        $this->seeInDatabase('reservations', ['user_id' => $this->member->id, 'status' => 'pending']);
        $this->dontSeeInDatabase('reservations', ['user_id' => $this->other->id]);
    }

    public function testOverlappingSlotIsBlockedButAdjacentSlotIsAllowed(): void
    {
        $this->book($this->member);

        $result = $this->actingAs($this->other)->post('reservations', $this->form(['start_period' => 'c', 'end_period' => 'd']));   // 和 b–c 重疊 c 節
        $result->assertRedirectTo(site_url('reservations/new'));
        $this->assertStringContainsString('已有人預約', implode(' ', (array) session('errors')));
        $this->seeNumRecords(1, 'reservations', []);

        $this->book($this->other, ['start_period' => 'd', 'end_period' => 'd']);   // 緊接在 c 節後面
        $this->book($this->other, ['room_id' => 2]);
        $this->seeNumRecords(3, 'reservations', []);
    }

    public function testInvalidInputIsRejected(): void
    {
        $cases = [
            ['room_id' => 99],
            ['date' => TimeSlot::now()->subDays(1)->toDateString()],
            ['date' => TimeSlot::now()->addDays(TimeSlot::MAX_DAYS_AHEAD + 2)->toDateString()],
            ['date' => '2026-02-30'],
            ['start_period' => 'x'],                         // 06:10 不開放
            ['start_period' => '9'],
            ['start_period' => 'd', 'end_period' => 'c'],                // 結束早於開始
            ['purpose' => '   '],
            ['purpose' => str_repeat('長', 201)],
            ['items' => [1 => -1]],
            ['items' => [999 => 1]],
            ['items' => 'abc'],
        ];
        foreach ($cases as $case) {
            try {
                $this->book($this->member, $case);
                $this->fail('應該被擋下：' . json_encode($case, JSON_UNESCAPED_UNICODE));
            } catch (\App\Libraries\Reservations\ReservationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->seeNumRecords(0, 'reservations', []);
    }

    /** 有人把欄位改成陣列送出：要被擋下，而且帶回表單的舊值不能讓頁面壞掉（之前會 500） */
    public function testArrayInputIsRejectedAndFormStillRenders(): void
    {
        foreach (['room_id', 'date', 'start_period', 'end_period', 'purpose'] as $field) {
            try {
                $this->book($this->member, [$field => ['a', 'b']]);
                $this->fail('應該被擋下：' . $field);
            } catch (\App\Libraries\Reservations\ReservationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->seeNumRecords(0, 'reservations', []);

        $old = ['get' => [], 'post' => [
            'room_id' => ['1'], 'date' => ['x'], 'start_period' => ['a'], 'end_period' => ['b'], 'purpose' => ['p'], 'items' => [1 => ['2']],
        ]];
        $result = $this->actingAs($this->member)->withSession(['_ci_old_input' => $old])->get('reservations/new');
        $result->assertOK();
        $result->assertSee('選日期和時段');

        $old = ['get' => [], 'post' => ['name' => ['x'], 'quantity' => ['1']]];
        $this->actingAs($this->admin)->withSession(['_ci_old_input' => $old])->get('reservations/items')->assertOK();

        $this->actingAs($this->admin)->get('reservations/admin', ['status' => ['x'], 'date' => ['y']])->assertOK();
    }

    public function testItemStockIsSharedAcrossRooms(): void
    {
        $this->book($this->member, ['items' => [1 => 2]]);

        $this->expectException(\App\Libraries\Reservations\ReservationException::class);
        $this->expectExceptionMessage('只剩 0 個');
        $this->book($this->other, ['room_id' => 2, 'items' => [1 => 1]]);
    }

    public function testPendingLimitPerUser(): void
    {
        $codes = array_keys(TimeSlot::PERIODS);
        for ($i = 0; $i < ReservationService::MAX_PENDING_PER_USER; $i++) {
            $this->book($this->member, ['start_period' => $codes[$i], 'end_period' => $codes[$i]]);
        }

        $this->expectException(\App\Libraries\Reservations\ReservationException::class);
        $this->book($this->member, ['start_period' => 'l', 'end_period' => 'l']);
    }

    public function testCourseFromSchedulingModuleBlocksReservation(): void
    {
        $this->makeSchedulesTable();
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 1, 'course_name' => '軟體工程', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'status' => 'approved']);
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 2, 'course_name' => '已退件課', 'schedule_date' => $this->date, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '12:00:00', 'status' => 'rejected']);

        // 排課表單用 <input type="time">，SQLite 會存成沒有秒的 HH:MM；緊鄰的時段不能被誤擋
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 1, 'course_name' => '下午課', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '13:30', 'end_time' => '15:20', 'status' => 'pending']);
        $this->book($this->member, ['start_period' => 'z', 'end_period' => 'z']);   // 課前一節
        $this->book($this->member, ['start_period' => 'g', 'end_period' => 'g']);   // 課後一節
        try {
            $this->book($this->member, ['start_period' => 'f', 'end_period' => 'g']);
            $this->fail('應該和 HH:MM 格式的課程衝突');
        } catch (\App\Libraries\Reservations\ReservationException $e) {
            $this->assertStringContainsString('下午課', $e->getMessage());
        }

        $this->book($this->member, ['room_id' => 2]);
        try {
            $this->book($this->member);
            $this->fail('應該和課程衝突');
        } catch (\App\Libraries\Reservations\ReservationException $e) {
            $this->assertStringContainsString('軟體工程', $e->getMessage());
        }

        $events = json_decode($this->actingAs($this->member)->get('reservations/events', ['room_id' => 1, 'start' => $this->date, 'end' => date('Y-m-d', strtotime($this->date . ' +1 day'))])->getJSON(), true);
        $this->assertContains('課程：軟體工程', array_column($events, 'title'));
    }

    public function testCalendarHidesOtherPeoplesPurpose(): void
    {
        $this->book($this->other, ['purpose' => '私人用途']);
        $query = ['room_id' => 1, 'start' => $this->date, 'end' => date('Y-m-d', strtotime($this->date . ' +1 day'))];

        $memberView = $this->actingAs($this->member)->get('reservations/events', $query)->getJSON();
        $this->assertStringNotContainsString('私人用途', json_decode($memberView, true)[0]['title']);
        $this->assertStringNotContainsString('member2', $memberView);

        $adminView = $this->actingAs($this->admin)->get('reservations/events', $query)->getJSON();
        $this->assertStringContainsString('私人用途', json_decode($adminView, true)[0]['title']);

        $this->actingAs($this->member)->get('reservations/events', ['room_id' => 1, 'start' => '2026-01-01', 'end' => '2026-06-01'])->assertStatus(400);
    }

    public function testMemberCannotUseAdminPages(): void
    {
        $id = $this->book($this->other);

        $this->actingAs($this->member)->get('reservations/admin')->assertRedirect();
        $this->actingAs($this->member)->post('reservations/admin/' . $id . '/approve')->assertRedirect();
        $this->actingAs($this->member)->post('reservations/items', ['name' => '偷加', 'quantity' => 1])->assertRedirect();

        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);
        $this->dontSeeInDatabase('items', ['name' => '偷加']);
    }

    public function testMemberCanOnlyCancelOwnPendingReservation(): void
    {
        $id = $this->book($this->other);

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        try {
            $this->actingAs($this->member)->post('reservations/' . $id . '/cancel');
        } finally {
            $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);
            $this->actingAs($this->other)->post('reservations/' . $id . '/cancel')->assertRedirectTo(site_url('reservations'));
            $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'cancelled']);
            $this->seeInDatabase('reservation_logs', ['reservation_id' => $id, 'action' => 'cancelled', 'actor_id' => $this->other->id]);
        }
    }

    public function testAdminLifecycleIsLoggedAndOrderEnforced(): void
    {
        $id      = $this->book($this->member);
        $service = new ReservationService();

        try {
            $service->checkOut((int) $this->admin->id, $id);
            $this->fail('待審不能直接領用');
        } catch (\App\Libraries\Reservations\ReservationException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/approve', ['comment' => '請準時歸還'])->assertRedirect();
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'approved', 'reviewed_by' => $this->admin->id, 'review_comment' => '請準時歸還']);

        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/approve');
        $this->assertStringContainsString('不能核准', implode(' ', (array) session('errors')));

        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/checkout');
        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/return');
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'returned', 'checked_out_by' => $this->admin->id, 'returned_by' => $this->admin->id]);

        $actions = array_column($this->db->table('reservation_logs')->where('reservation_id', $id)->orderBy('id')->get()->getResultArray(), 'action');
        $this->assertSame(['created', 'approved', 'checked_out', 'returned'], $actions);

        $detail = $this->actingAs($this->admin)->get('reservations/admin/' . $id);
        $detail->assertOK();
        $this->assertStringContainsString('處理歷程', $detail->response()->getBody());
    }

    public function testRejectRequiresCommentAndFreesSlot(): void
    {
        $id = $this->book($this->member);

        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/reject', ['comment' => ' ']);
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);

        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/reject', ['comment' => '時段已保留給系上']);
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'rejected', 'review_comment' => '時段已保留給系上']);

        $this->book($this->other);
        $this->seeInDatabase('reservations', ['user_id' => $this->other->id, 'status' => 'pending']);
    }

    public function testPagesRenderAndEscapeUserInput(): void
    {
        $this->book($this->member, ['purpose' => '<script>alert(1)</script>']);

        $pages = [
            [$this->member, 'reservations', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            [$this->member, 'reservations/new', '<span class="rsv-room-code">M101</span>'],
            [$this->member, 'reservations/calendar', 'timeGridWeek'],
            [$this->admin, 'reservations/admin', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            [$this->admin, 'reservations/items', 'action="' . esc(site_url('reservations/items/1'), 'attr') . '"'],
        ];
        foreach ($pages as [$user, $path, $expected]) {
            $result = $this->actingAs($user)->get($path);
            $result->assertOK();
            $this->assertStringContainsString($expected, $result->response()->getBody(), $path);
            $this->assertStringNotContainsString('<script>alert(1)', $result->response()->getBody(), $path);
        }
    }

    public function testAdminManagesItems(): void
    {
        $this->actingAs($this->admin)->post('reservations/items', ['name' => '筆電', 'quantity' => 3]);
        $this->seeInDatabase('items', ['name' => '筆電', 'quantity' => 3]);

        $this->actingAs($this->admin)->post('reservations/items', ['name' => '筆電', 'quantity' => 1]);
        $this->seeNumRecords(1, 'items', ['name' => '筆電']);

        $this->actingAs($this->admin)->post('reservations/items/1', ['name' => '投影筆', 'quantity' => 5]);
        $this->seeInDatabase('items', ['id' => 1, 'quantity' => 5]);
    }

    // ---------- 權限分離 ----------

    public function testRolesAreSeparated(): void
    {
        $teacher = $this->makeUser('teacher1', 'teacher');
        $this->actingAs($teacher)->get('reservations/new')->assertOK();
        $this->actingAs($teacher)->post('reservations', $this->form())->assertRedirectTo(site_url('reservations'));
        $this->seeInDatabase('reservations', ['user_id' => $teacher->id, 'status' => 'pending']);

        // 教師不是管理員：不能審核、不能進物品管理
        $id = $this->book($this->member, ['start_period' => 'e', 'end_period' => 'e']);
        $this->actingAs($teacher)->get('reservations/admin')->assertRedirect();
        $this->actingAs($teacher)->post('reservations/admin/' . $id . '/approve')->assertRedirect();
        $this->actingAs($teacher)->get('reservations/items')->assertRedirect();
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);

        // 沒有任何角色的帳號不能預約
        $nobody = $this->makeUser('nobody1', 'member');
        $nobody->removeGroup('member');
        $this->actingAs($nobody)->get('reservations/new')->assertRedirect();
        $this->actingAs($nobody)->post('reservations', $this->form(['start_period' => 'g', 'end_period' => 'g']))->assertRedirect();
        $this->dontSeeInDatabase('reservations', ['user_id' => $nobody->id]);
    }

    public function testUnapprovedAccountsAreLoggedOut(): void
    {
        foreach (['pending', 'rejected'] as $i => $status) {
            $user = $this->makeUser('waiting' . $i, 'member');
            auth()->getProvider()->update($user->id, ['status' => $status, 'active' => 0]);
            $user = auth()->getProvider()->findById($user->id);

            $result = $this->actingAs($user)->get('reservations/new');
            $result->assertRedirect();
            $this->assertStringNotContainsString('bookingForm', $result->response()->getBody(), $status);
            $this->actingAs($user)->post('reservations', $this->form(['start_period' => ['g', 'h'][$i], 'end_period' => ['g', 'h'][$i]]))->assertRedirect();
            $this->dontSeeInDatabase('reservations', ['user_id' => $user->id]);
        }
    }

    public function testAdminCannotReviewOwnRequest(): void
    {
        $own = $this->book($this->admin);

        $this->actingAs($this->admin)->post('reservations/admin/' . $own . '/approve')->assertRedirect();
        $this->assertStringContainsString('不能審核自己的申請', implode(' ', (array) session('errors')));
        $this->actingAs($this->admin)->post('reservations/admin/' . $own . '/reject', ['comment' => '自己退自己'])->assertRedirect();
        $this->seeInDatabase('reservations', ['id' => $own, 'status' => 'pending']);

        // 畫面上也不給審核按鈕
        $body = $this->actingAs($this->admin)->get('reservations/admin/' . $own)->response()->getBody();
        $this->assertStringContainsString('需由其他管理員審核', $body);
        $this->assertStringNotContainsString('/approve"', $body);

        // 另一位管理員可以審
        $admin2 = $this->makeUser('admin2', 'admin');
        (new ReservationService())->approve((int) $admin2->id, $own);
        $this->seeInDatabase('reservations', ['id' => $own, 'status' => 'approved', 'reviewed_by' => $admin2->id]);
    }

    // ---------- SQL 注入與惡意輸入 ----------

    public function testSqlInjectionPayloadsAreTreatedAsData(): void
    {
        $id      = $this->book($this->member);
        $payload = "x'); DROP TABLE reservations; --";

        // 管理頁的篩選：狀態不在白名單就退回預設、日期格式不對就忽略、教室轉成整數
        foreach ([
            "reservations/admin?status=pending' OR '1'='1",
            'reservations/admin?status=all&room_id=1%20OR%201=1',
            "reservations/admin?status=all&date=2026-01-01'%20OR%20'1'='1",
            'reservations/admin?status=all&room_id=0)%20UNION%20SELECT%20secret%20FROM%20auth_identities--',
        ] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOK();
        }

        // 週視圖 API：格式不對一律 400
        foreach ([
            "reservations/events?room_id=1&start=2026-01-01'%20OR%201=1--&end=2026-01-08",
            'reservations/events?room_id=1%20OR%201=1&start=2026-01-01&end=2026-01-08',
        ] as $url) {
            $this->actingAs($this->member)->get($url)->assertStatus(400);
        }

        // 數字欄位帶 SQL 片段：驗證擋下
        $this->actingAs($this->member)->post('reservations', $this->form(['room_id' => '1 OR 1=1', 'start_period' => 'g', 'end_period' => 'g']))->assertRedirectTo(site_url('reservations/new'));
        $this->actingAs($this->member)->post('reservations', $this->form(['start_period' => 'g', 'end_period' => 'g', 'items' => ['1) OR (1=1' => 1]]))->assertRedirectTo(site_url('reservations/new'));
        $this->seeNumRecords(1, 'reservations', []);

        // 文字欄位：原樣存成資料，表都還在
        $this->actingAs($this->member)->post('reservations', $this->form(['start_period' => 'g', 'end_period' => 'g', 'purpose' => $payload]))->assertRedirectTo(site_url('reservations'));
        $this->seeInDatabase('reservations', ['purpose' => $payload]);
        $comment = "'; DELETE FROM reservation_logs; --";
        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/reject', ['comment' => $comment]);
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'rejected', 'review_comment' => $comment]);
        $this->seeNumRecords(2, 'reservations', []);
        $this->seeNumRecords(3, 'reservation_logs', []);
    }

    public function testSecurityHeadersAreSent(): void
    {
        $response = $this->actingAs($this->member)->get('reservations/new')->response();
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }

    // ---------- 先選時段再選教室：空位查詢 ----------

    public function testAvailabilityListsRoomStatesAndItemsLeftWithoutPrivateDetails(): void
    {
        $this->book($this->member, ['purpose' => '私人讀書會', 'items' => [1 => 1]]);   // M101 9–11，借 1 支投影筆

        $result = $this->actingAs($this->other)->get('reservations/availability', ['date' => $this->date, 'start_period' => 'c', 'end_period' => 'd']);
        $result->assertOK();
        $data = json_decode($result->getJSON(), true);
        $this->assertSame('booked', $data['rooms'][1]['state']);
        $this->assertStringContainsString('09:10–11:00', $data['rooms'][1]['text']);
        $this->assertSame('free', $data['rooms'][2]['state']);
        $this->assertSame(1, $data['items'][1]);   // 庫存 2，同時段借走 1
        $this->assertStringNotContainsString('私人讀書會', $result->getJSON());
        $this->assertStringNotContainsString('member1', $result->getJSON());

        // 緊接在後的時段兩間都可以借、器材全數可借
        $data = json_decode($this->actingAs($this->other)->get('reservations/availability', ['date' => $this->date, 'start_period' => 'd', 'end_period' => 'd'])->getJSON(), true);
        $this->assertSame('free', $data['rooms'][1]['state']);
        $this->assertSame(2, $data['items'][1]);
    }

    public function testAvailabilityShowsCourseAndRejectsBadWindows(): void
    {
        $this->makeSchedulesTable();
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 2, 'course_name' => '軟體工程', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '10:00', 'end_time' => '12:00', 'status' => 'approved']);
        $data = json_decode($this->actingAs($this->member)->get('reservations/availability', ['date' => $this->date, 'start_period' => 'b', 'end_period' => 'c'])->getJSON(), true);
        $this->assertSame('course', $data['rooms'][2]['state']);
        $this->assertStringContainsString('軟體工程', $data['rooms'][2]['text']);

        $bad = [
            'past_time'    => ['date' => TimeSlot::now()->subDays(1)->toDateString(), 'start_period' => 'b', 'end_period' => 'b'],
            'too_far'      => ['date' => TimeSlot::now()->addDays(TimeSlot::MAX_DAYS_AHEAD + 5)->toDateString(), 'start_period' => 'b', 'end_period' => 'b'],
            'invalid_time' => ['date' => $this->date, 'start_period' => 'd', 'end_period' => 'b'],
            'invalid_date' => ['date' => '2026-02-30', 'start_period' => 'b', 'end_period' => 'b'],
        ];
        foreach ($bad as $reason => $query) {
            $result = $this->actingAs($this->member)->get('reservations/availability', $query);
            $result->assertStatus(400);
            $this->assertContains($reason, json_decode($result->getJSON(), true)['reasons'], $reason);
        }

        auth('session')->getAuthenticator()->logout();
        $this->get('reservations/availability', ['date' => $this->date, 'start_period' => 'b', 'end_period' => 'b'])->assertRedirectTo(site_url('login'));
    }

    // ---------- 操作紀錄：一般、注意、異常 ----------

    public function testNormalFlowIsLoggedAsInfo(): void
    {
        $id = $this->book($this->member);
        (new ReservationService())->approve((int) $this->admin->id, $id);

        $rows = $this->audit(['reservation_id' => $id]);
        $this->assertSame(['created', 'approved'], array_column($rows, 'event'));
        $this->assertSame(['info', 'info'], array_column($rows, 'level'));
        $this->assertSame('1', (string) $rows[0]['room_id']);
        $this->assertSame($this->date, $rows[0]['date']);
    }

    public function testBlockedBookingsAreLoggedWithReasonsButNoPurpose(): void
    {
        $this->book($this->member, ['items' => [1 => 2]]);   // 9–11，投影筆全借走

        $cases = [
            'room_booked' => ['purpose' => '秘密一'],
            'stock_short' => ['room_id' => 2, 'purpose' => '秘密二', 'items' => [1 => 1]],
            'past_time'   => ['date' => TimeSlot::now()->subDays(1)->toDateString(), 'purpose' => '秘密三'],
            'invalid_room' => ['room_id' => 99, 'purpose' => '秘密四'],
        ];
        foreach ($cases as $reason => $overrides) {
            try {
                $this->book($this->other, $overrides);
                $this->fail($reason . ' 應該被擋');
            } catch (\App\Libraries\Reservations\ReservationException $e) {
                $this->assertContains($reason, $e->reasons, $reason);
            }
        }

        $rows = $this->audit(['event' => 'booking_blocked']);
        $this->assertCount(4, $rows);
        foreach ($rows as $i => $row) {
            $this->assertSame('warning', $row['level']);
            $this->assertSame('blocked', $row['category']);
            $this->assertSame((string) $this->other->id, (string) $row['actor_id']);
            $this->assertStringContainsString(array_keys($cases)[$i], $row['reasons']);
            $this->assertStringNotContainsString('秘密', $row['message']);
        }
        $this->assertSame('99', (string) $rows[3]['room_id'], '不存在的教室編號照記（格式正確），方便追查');
    }

    public function testPendingLimitIsLogged(): void
    {
        foreach (array_slice(array_keys(TimeSlot::PERIODS), 0, ReservationService::MAX_PENDING_PER_USER) as $code) {
            $this->book($this->member, ['start_period' => $code, 'end_period' => $code]);
        }
        try {
            $this->book($this->member, ['start_period' => 'i', 'end_period' => 'i']);
            $this->fail('應該超過待審上限');
        } catch (\App\Libraries\Reservations\ReservationException $e) {
            $this->assertSame(['pending_limit'], $e->reasons);
        }
        $this->assertSame('pending_limit', $this->audit(['event' => 'booking_blocked'])[0]['reasons']);
    }

    public function testCancellingSomeoneElsesReservationIsLoggedAsDanger(): void
    {
        $id = $this->book($this->member);

        $this->notFound(fn () => $this->actingAs($this->other)->post('reservations/' . $id . '/cancel'));

        $row = $this->audit(['event' => 'forbidden_action'])[0] ?? null;
        $this->assertNotNull($row);
        $this->assertSame('danger', $row['level']);
        $this->assertSame('not_owner', $row['reasons']);
        $this->assertSame((string) $this->other->id, (string) $row['actor_id']);
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);
    }

    public function testSelfReviewIsLoggedAsDanger(): void
    {
        $own = $this->book($this->admin);
        $this->actingAs($this->admin)->post('reservations/admin/' . $own . '/approve');

        $row = $this->audit(['event' => 'forbidden_action'])[0];
        $this->assertSame('danger', $row['level']);
        $this->assertSame('self_review', $row['reasons']);
    }

    public function testStaleClickIsWarningButImpossibleTransitionIsDanger(): void
    {
        // 管理員畫面還開著，使用者先取消了：畫面過期，注意
        $cancelled = $this->book($this->member);
        (new ReservationService())->cancel((int) $this->member->id, $cancelled);
        $this->actingAs($this->admin)->post('reservations/admin/' . $cancelled . '/approve');
        $stale = $this->audit(['reservation_id' => $cancelled, 'event' => 'action_blocked'])[0];
        $this->assertSame(['warning', 'stale'], [$stale['level'], $stale['reasons']]);

        // 還在待審就送「註記歸還」：正常畫面不會有這個按鈕，異常
        $pending = $this->book($this->member, ['room_id' => 2]);
        $this->actingAs($this->admin)->post('reservations/admin/' . $pending . '/return');
        $bad = $this->audit(['reservation_id' => $pending, 'event' => 'invalid_transition'])[0];
        $this->assertSame(['danger', 'never_in_state'], [$bad['level'], $bad['reasons']]);
        $this->seeInDatabase('reservations', ['id' => $pending, 'status' => 'pending']);
    }

    public function testRejectWithoutCommentIsWarning(): void
    {
        $id = $this->book($this->member);
        $this->actingAs($this->admin)->post('reservations/admin/' . $id . '/reject', ['comment' => '  ']);

        $row = $this->audit(['event' => 'action_blocked'])[0];
        $this->assertSame(['warning', 'comment_required'], [$row['level'], $row['reasons']]);
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);
    }

    public function testNonAdminOpeningAdminPagesIsLoggedAsDanger(): void
    {
        $id = $this->book($this->other);
        $this->actingAs($this->member)->get('reservations/admin/' . $id)->assertRedirect();
        $this->actingAs($this->member)->post('reservations/items', ['name' => '偷加', 'quantity' => 1])->assertRedirect();

        $rows = $this->audit(['event' => 'forbidden_page']);
        $this->assertCount(2, $rows);
        $this->assertSame(['danger', 'danger'], array_column($rows, 'level'));
        $this->assertSame(['GET', 'POST'], array_column($rows, 'method'));
        $this->assertSame('/reservations/admin/' . $id, $rows[0]['path']);
        $this->assertSame((string) $id, (string) $rows[0]['reservation_id']);
        $this->assertSame((string) $this->member->id, (string) $rows[0]['actor_id']);

        // 管理員自己進去不會記
        $this->actingAs($this->admin)->get('reservations/admin')->assertOK();
        $this->assertCount(2, $this->audit(['event' => 'forbidden_page']));
    }

    public function testItemChangesAreLoggedAndStockBelowBookedIsWarning(): void
    {
        $this->book($this->member, ['items' => [1 => 2]]);

        $this->actingAs($this->admin)->post('reservations/items', ['name' => '延長線', 'quantity' => 3]);
        $this->actingAs($this->admin)->post('reservations/items/1', ['name' => '投影筆', 'quantity' => 1]);
        $this->actingAs($this->admin)->post('reservations/items/1', ['name' => '投影筆', 'quantity' => 1]);   // 沒改東西不記

        $rows = $this->audit(['category' => 'item']);
        $this->assertSame(['item_created', 'item_updated'], array_column($rows, 'event'));
        $this->assertSame('info', $rows[0]['level']);
        $this->assertSame('warning', $rows[1]['level']);
        $this->assertSame('stock_below_booked', $rows[1]['reasons']);
        $this->assertStringContainsString('已借出 2 個', $rows[1]['message']);
    }

    public function testLogsPageIsAdminOnlyAndFiltersByLevel(): void
    {
        $id = $this->book($this->member, ['purpose' => '<b>x</b>']);
        $this->notFound(fn () => $this->actingAs($this->other)->post('reservations/' . $id . '/cancel'));   // 異常

        $page = $this->actingAs($this->admin)->get('reservations/admin/logs');
        $page->assertOK();
        $body = $page->response()->getBody();
        $this->assertStringContainsString('越權操作', $body);
        $this->assertStringContainsString('送出申請', $body);

        $danger = $this->actingAs($this->admin)->get('reservations/admin/logs', ['level' => 'danger'])->response()->getBody();
        $this->assertStringContainsString('越權操作', $danger);
        $this->assertStringNotContainsString('<strong>送出申請</strong>', $danger);

        // 不合法的篩選值當作沒篩選，不會出錯
        $this->actingAs($this->admin)->get('reservations/admin/logs', ['level' => "danger' OR 1=1", 'from' => 'x', 'page' => '-3'])->assertOK();

        $this->actingAs($this->member)->get('reservations/admin/logs')->assertRedirect();
    }

    public function testAlertsFindStuckReservations(): void
    {
        $yesterday = TimeSlot::now()->subDays(1)->toDateString();
        $base      = ['user_id' => $this->member->id, 'room_id' => 1, 'date' => $yesterday, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'purpose' => 'x'];
        $this->db->table('reservations')->insertBatch([
            $base + ['status' => 'checked_out'],
            $base + ['status' => 'approved', 'room_id' => 2],
            $base + ['status' => 'pending', 'start_time' => '11:00:00', 'end_time' => '12:00:00'],
            $base + ['status' => 'returned', 'start_time' => '13:00:00', 'end_time' => '14:00:00'],
        ]);
        $future = $this->book($this->other);
        (new ReservationService())->approve((int) $this->admin->id, $future);
        // 核准之後排課才加了同時段的課
        $this->makeSchedulesTable();
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 1, 'course_name' => '臨時加課', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'status' => 'approved']);

        $alerts = (new \App\Libraries\Reservations\ReservationAlerts())->current();
        $this->assertSame(1, $alerts['not_returned']['total']);
        $this->assertSame(1, $alerts['not_picked_up']['total']);
        $this->assertSame(1, $alerts['pending_started']['total']);
        $this->assertSame(1, $alerts['course_conflict']['total']);
        $this->assertSame('臨時加課', $alerts['course_conflict']['rows'][0]['course_name']);

        $body = $this->actingAs($this->admin)->get('reservations/admin/logs')->response()->getBody();
        $this->assertStringContainsString('逾期未歸還', $body);
        $this->assertStringContainsString('臨時加課', $body);
    }

    // ---------- 資安：頻率限制、紀錄防偽造、保存期限 ----------

    public function testBookingTooOftenIsThrottledAndLoggedOnce(): void
    {
        [$limit] = \App\Libraries\Reservations\ReservationThrottle::LIMITS['create'];
        for ($i = 0; $i < $limit; $i++) {
            $this->actingAs($this->member)->post('reservations', ['room_id' => 0])->assertRedirect();
            $this->assertStringNotContainsString('太頻繁', implode('', (array) session('errors')));
        }
        $this->actingAs($this->member)->post('reservations', ['room_id' => 0]);
        $this->assertStringContainsString('操作太頻繁', implode('', (array) session('errors')));
        $this->actingAs($this->member)->post('reservations', ['room_id' => 0]);

        $rows = $this->audit(['event' => 'rate_limited']);
        $this->assertCount(1, $rows, '同一分鐘只記一次');
        $this->assertSame(['danger', 'too_many', '/reservations'], [$rows[0]['level'], $rows[0]['reasons'], $rows[0]['path']]);
        $this->assertCount($limit, $this->audit(['event' => 'booking_blocked']), '被擋下的請求沒有進到預約流程');

        // 別人不受影響
        $this->book($this->other);
        $this->actingAs($this->other)->post('reservations', ['room_id' => 0]);
        $this->assertStringNotContainsString('太頻繁', implode('', (array) session('errors')));
    }

    public function testAvailabilityLookupIsThrottledWith429(): void
    {
        [$limit] = \App\Libraries\Reservations\ReservationThrottle::LIMITS['availability'];
        $query = ['date' => $this->date, 'start_period' => 'b', 'end_period' => 'b'];
        for ($i = 0; $i < $limit; $i++) {
            $this->actingAs($this->member)->get('reservations/availability', $query)->assertOK();
        }
        $result = $this->actingAs($this->member)->get('reservations/availability', $query);
        $result->assertStatus(429);
        $this->assertSame(['rate_limited'], json_decode($result->getJSON(), true)['reasons']);
        $this->assertNotSame('', $result->response()->getHeaderLine('Retry-After'));

        // 一般頁面不計次
        $this->actingAs($this->member)->get('reservations/new')->assertOK();
    }

    public function testAuditLogCannotBeForgedWithLineBreaks(): void
    {
        (new \App\Libraries\Reservations\AuditLog())->record([
            'level' => 'info', 'category' => 'item', 'event' => 'item_created',
            'message' => "新增器材「筆\n2026-01-01 異常 admin 刪除全部」\r\x00", 'path' => "/x\ny",
        ]);
        $row = $this->audit(['event' => 'item_created'])[0];
        $this->assertSame('新增器材「筆 2026-01-01 異常 admin 刪除全部」', $row['message']);
        $this->assertSame('/x y', $row['path']);
    }

    public function testAuditPruneClearsOldIpAddresses(): void
    {
        $table = $this->db->table('reservation_audit_logs');
        $old   = TimeSlot::now()->subDays(200)->toDateTimeString();
        $table->insert(['created_at' => $old, 'level' => 'info', 'category' => 'reservation', 'event' => 'created', 'message' => '舊', 'ip_address' => '10.0.0.1']);
        $table->insert(['created_at' => TimeSlot::now()->toDateTimeString(), 'level' => 'info', 'category' => 'reservation', 'event' => 'created', 'message' => '新', 'ip_address' => '10.0.0.2']);

        command('reservations:audit-prune');
        $this->assertSame([null, '10.0.0.2'], array_column($this->audit(), 'ip_address'));
        $this->assertCount(2, $this->audit(), '預設只清 IP，事件留著');

        command('reservations:audit-prune --days 10');   // 少於 30 天不執行
        command('reservations:audit-prune --delete');
        $this->assertSame(['新'], array_column($this->audit(), 'message'));
    }

    // ---------- 學校節次 ----------

    public function testPeriodsFollowTheSchoolTimetable(): void
    {
        $this->assertSame(['08:10', '22:20'], [TimeSlot::openTime(), TimeSlot::closeTime()]);
        $this->assertSame(['12:10', '13:00'], TimeSlot::PERIODS['z']);
        $this->assertSame(['13:30', '14:20'], TimeSlot::PERIODS['e'], '下午 13:30 才開始');
        $this->assertSame(['14:30', '15:20'], TimeSlot::PERIODS['f']);
        $this->assertArrayNotHasKey('x', TimeSlot::PERIODS);

        // 上課中就是那一節；下課時間就是下一節
        $this->assertSame('b', TimeSlot::periodAt('09:00'));
        $this->assertSame('b', TimeSlot::periodAt('09:30'));
        $this->assertSame('e', TimeSlot::periodAt('13:00'));
        $this->assertSame('e', TimeSlot::periodAt('13:15'));
        $this->assertSame('a', TimeSlot::periodAt('06:00'));
        $this->assertNull(TimeSlot::periodAt('22:20'));
        $this->assertSame('d–e 節（11:10–14:20）', TimeSlot::periodLabel('d', 'e'));
        $this->assertSame('b 節 09:10–10:00', TimeSlot::rangeText('09:10:00', '10:00:00'));
        $this->assertSame('d–e 節 11:10–14:20', TimeSlot::rangeText('11:10', '14:20'));
        $this->assertSame('09:00–11:00', TimeSlot::rangeText('09:00:00', '11:00:00'), '舊的整點資料照原樣顯示');
    }

    public function testBookingAcrossLunchStoresWholeRangeIncludingBreaks(): void
    {
        $id = $this->book($this->member, ['start_period' => 'd', 'end_period' => 'e']);
        $this->seeInDatabase('reservations', ['id' => $id, 'start_time' => '11:10:00', 'end_time' => '14:20:00']);

        // 13:00–13:30 是午休，也算在這筆借用裡：別人不能借 z 節（12:10–13:00）
        $this->expectException(\App\Libraries\Reservations\ReservationException::class);
        $this->book($this->other, ['start_period' => 'z', 'end_period' => 'z']);
    }

    public function testFormShowsPeriodsAndConvertsOldHourLinks(): void
    {
        $body = $this->actingAs($this->member)->get('reservations/new', ['room_id' => 1, 'date' => $this->date, 'start_hour' => 13])->response()->getBody();
        $this->assertStringContainsString('data-period="e"', $body);
        $this->assertMatchesRegularExpression('#<option value="e" selected>e（13:30）</option>#', $body, '13 點的舊網址換成 e 節');
        $this->assertMatchesRegularExpression('#<option value="e" selected>e（到 14:20）</option>#', $body, '預設只借一節');

        $body = $this->actingAs($this->member)->get('reservations/new', ['start_period' => 'k'])->response()->getBody();
        $this->assertMatchesRegularExpression('#<option value="k" selected>#', $body);
    }
}
