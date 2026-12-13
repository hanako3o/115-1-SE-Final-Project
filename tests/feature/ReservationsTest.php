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
        return array_merge(['room_id' => 1, 'date' => $this->date, 'start_hour' => 9, 'end_hour' => 11, 'purpose' => '專題討論', 'items' => []], $overrides);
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

    public function testGuestIsSentToLogin(): void
    {
        $this->get('reservations')->assertRedirectTo(site_url('login'));
        $this->get('reservations/admin')->assertRedirectTo(site_url('login'));
    }

    public function testMemberCreatesPendingReservationWithLog(): void
    {
        $result = $this->actingAs($this->member)->post('reservations', $this->form(['items' => [1 => 1]]));

        $result->assertRedirectTo(site_url('reservations'));
        $this->seeInDatabase('reservations', ['user_id' => $this->member->id, 'room_id' => 1, 'start_time' => '09:00:00', 'status' => 'pending']);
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

        $result = $this->actingAs($this->other)->post('reservations', $this->form(['start_hour' => 10, 'end_hour' => 12]));
        $result->assertRedirectTo(site_url('reservations/new'));
        $this->assertStringContainsString('已有人預約', implode(' ', (array) session('errors')));
        $this->seeNumRecords(1, 'reservations', []);

        $this->book($this->other, ['start_hour' => 11, 'end_hour' => 12]);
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
            ['start_hour' => 7],
            ['start_hour' => 12, 'end_hour' => 11],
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

    public function testItemStockIsSharedAcrossRooms(): void
    {
        $this->book($this->member, ['items' => [1 => 2]]);

        $this->expectException(\App\Libraries\Reservations\ReservationException::class);
        $this->expectExceptionMessage('只剩 0 個');
        $this->book($this->other, ['room_id' => 2, 'items' => [1 => 1]]);
    }

    public function testPendingLimitPerUser(): void
    {
        for ($i = 0; $i < ReservationService::MAX_PENDING_PER_USER; $i++) {
            $this->book($this->member, ['start_hour' => 8 + $i, 'end_hour' => 9 + $i]);
        }

        $this->expectException(\App\Libraries\Reservations\ReservationException::class);
        $this->book($this->member, ['start_hour' => 20, 'end_hour' => 21]);
    }

    public function testCourseFromSchedulingModuleBlocksReservation(): void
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
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 1, 'course_name' => '軟體工程', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'status' => 'approved']);
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 2, 'course_name' => '已退件課', 'schedule_date' => $this->date, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '12:00:00', 'status' => 'rejected']);

        // 排課表單用 <input type="time">，SQLite 會存成沒有秒的 HH:MM；緊鄰的時段不能被誤擋
        $this->db->table('schedules')->insert(['teacher_id' => 1, 'room_id' => 1, 'course_name' => '下午課', 'schedule_date' => $this->date, 'day_of_week' => (int) date('N', strtotime($this->date)), 'start_time' => '14:00', 'end_time' => '16:00', 'status' => 'pending']);
        $this->book($this->member, ['start_hour' => 13, 'end_hour' => 14]);
        $this->book($this->member, ['start_hour' => 16, 'end_hour' => 17]);
        try {
            $this->book($this->member, ['start_hour' => 15, 'end_hour' => 17]);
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
        $id = $this->book($this->member, ['start_hour' => 13, 'end_hour' => 14]);
        $this->actingAs($teacher)->get('reservations/admin')->assertRedirect();
        $this->actingAs($teacher)->post('reservations/admin/' . $id . '/approve')->assertRedirect();
        $this->actingAs($teacher)->get('reservations/items')->assertRedirect();
        $this->seeInDatabase('reservations', ['id' => $id, 'status' => 'pending']);

        // 沒有任何角色的帳號不能預約
        $nobody = $this->makeUser('nobody1', 'member');
        $nobody->removeGroup('member');
        $this->actingAs($nobody)->get('reservations/new')->assertRedirect();
        $this->actingAs($nobody)->post('reservations', $this->form(['start_hour' => 15, 'end_hour' => 16]))->assertRedirect();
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
            $this->actingAs($user)->post('reservations', $this->form(['start_hour' => 15 + $i, 'end_hour' => 16 + $i]))->assertRedirect();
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
        $this->actingAs($this->member)->post('reservations', $this->form(['room_id' => '1 OR 1=1', 'start_hour' => 15, 'end_hour' => 16]))->assertRedirectTo(site_url('reservations/new'));
        $this->actingAs($this->member)->post('reservations', $this->form(['start_hour' => 15, 'end_hour' => 16, 'items' => ['1) OR (1=1' => 1]]))->assertRedirectTo(site_url('reservations/new'));
        $this->seeNumRecords(1, 'reservations', []);

        // 文字欄位：原樣存成資料，表都還在
        $this->actingAs($this->member)->post('reservations', $this->form(['start_hour' => 15, 'end_hour' => 16, 'purpose' => $payload]))->assertRedirectTo(site_url('reservations'));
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
}
