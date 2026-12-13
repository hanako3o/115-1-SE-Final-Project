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
}
