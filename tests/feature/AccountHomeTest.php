<?php

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * 登入後的首頁依身分顯示：管理員頁、教師頁、會員頁（以前一律叫「會員頁」）。
 *
 * @internal
 */
final class AccountHomeTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;

    protected function tearDown(): void
    {
        auth('session')->getAuthenticator()->logout();
        parent::tearDown();
    }

    private function makeUser(string $name, string $group): User
    {
        $users = auth()->getProvider();
        $users->save(new User(['username' => $name, 'email' => $name . '@example.test', 'password' => 'Secret-' . $name . '-123']));
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $user = $users->findById($id);
        $user->syncGroups($group);

        return $user;
    }

    public function testLoginGoesToAccountPage(): void
    {
        $this->assertSame('account', config('Auth')->redirects['login']);
    }

    public function testEachRoleSeesItsOwnHome(): void
    {
        $cases = [
            'admin'   => ['管理員頁', ['帳號管理', '借用管理', '操作紀錄', '教室管理', '物品管理', '志願排課', '預約借用'], []],
            'teacher' => ['教師頁', ['志願排課', '預約借用'], ['帳號管理', '借用管理', '教室管理']],
            'member'  => ['會員頁', ['預約借用'], ['志願排課', '帳號管理', '借用管理']],
        ];
        foreach ($cases as $group => [$label, $see, $hidden]) {
            $body = $this->actingAs($this->makeUser($group . '1', $group))->get('account')->response()->getBody();
            $this->assertStringContainsString('<h1>' . $label . '</h1>', $body, $group);
            $this->assertStringContainsString('<title>' . $label, $body, $group);
            $this->assertStringContainsString('>' . $label . '</a>', $body, $group . ' 導覽列');
            preg_match('#<nav class="member-services".*?</nav>#s', $body, $m);
            foreach ($see as $text) {
                $this->assertStringContainsString('<strong>' . $text . '</strong>', $m[0], "$group 應該看到 $text");
            }
            foreach ($hidden as $text) {
                $this->assertStringNotContainsString('<strong>' . $text . '</strong>', $m[0], "$group 不該看到 $text");
            }
            auth('session')->getAuthenticator()->logout();
        }
    }

    public function testHomeShowsMyCurrentAndOverdueReservationsOnly(): void
    {
        $me    = $this->makeUser('member1', 'member');
        $other = $this->makeUser('member2', 'member');
        $now   = \App\Libraries\Reservations\TimeSlot::now();
        $next  = $now->addDays(3)->toDateString();
        $past  = $now->subDays(2)->toDateString();
        $row   = static fn (int $user, string $date, string $status, string $purpose) => [
            'user_id' => $user, 'room_id' => 1, 'date' => $date, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'purpose' => $purpose, 'status' => $status,
        ];
        $this->db->table('items')->insert(['name' => '投影筆', 'quantity' => 2]);
        $this->db->table('reservations')->insertBatch([
            $row((int) $me->id, $next, 'approved', 'a'),
            $row((int) $me->id, $past, 'checked_out', 'b'),   // 逾期未歸還
            $row((int) $me->id, $past, 'returned', 'c'),      // 已結束，不顯示
            $row((int) $me->id, $next, 'cancelled', 'd'),     // 已取消，不顯示
            $row((int) $other->id, $next, 'pending', 'e'),    // 別人的，不顯示
        ]);
        $this->db->table('reservation_items')->insert(['reservation_id' => 1, 'item_id' => 1, 'qty' => 2]);

        $body = $this->actingAs($me)->get('account')->response()->getBody();
        $this->assertStringContainsString('我借的教室', $body);
        preg_match('#<ul class="my-rsv-list">.*?</ul>#s', $body, $m);
        $this->assertSame(2, substr_count($m[0], '<li class="my-rsv-item'));
        $this->assertStringContainsString('逾期未歸還', $m[0]);
        $this->assertStringContainsString('已核准', $m[0]);
        $this->assertStringContainsString('投影筆 × 2', $m[0]);
        $this->assertStringContainsString(date('n/j', strtotime($next)), $m[0]);
        $this->assertStringNotContainsString('待審核', $m[0], '別人的待審不該出現');
        $this->assertStringContainsString('home.css', $body);   // 網址在屬性裡會被轉碼，只比對檔名
        // 管理員頁：功能入口在前，我借的教室在後
        auth('session')->getAuthenticator()->logout();
        $admin = $this->actingAs($this->makeUser('admin1', 'admin'))->get('account')->response()->getBody();
        $this->assertLessThan(strpos($admin, 'my-rsv'), strpos($admin, 'member-services'));
        $this->assertStringContainsString('目前沒有借用中或待審核的教室', $admin);
    }
}
