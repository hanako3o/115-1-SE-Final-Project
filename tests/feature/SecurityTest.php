<?php

namespace Tests\Feature;

use App\Filters\AuthThrottle;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * 全站共用的安全設定：登入／註冊次數限制、安全標頭、密碼長度。
 *
 * @internal
 */
final class SecurityTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;

    protected function setUp(): void
    {
        parent::setUp();
        // 頻率限制的計數存在快取。每個測試的快取是新的假快取，但 throttler 是共用實例、還抓著舊的，要重建
        \Config\Services::resetSingle('throttler');
        \Config\Services::throttler()->setTestTime(time());
    }

    private function postForm(string $path, array $data)
    {
        return $this->call('POST', $path, $data + [csrf_token() => csrf_hash()]);
    }

    public function testLoginIsThrottledPerEmail(): void
    {
        [$limit] = AuthThrottle::LOGIN_PER_EMAIL;
        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('login', ['email' => 'Victim@Example.test', 'password' => 'wrong-' . $i]);
            $this->assertStringNotContainsString('嘗試次數過多', (string) session('error'));
        }
        // 大小寫不同也算同一個帳號
        $this->postForm('login', ['email' => 'victim@example.test', 'password' => 'wrong-x']);
        $this->assertStringContainsString('嘗試次數過多', (string) session('error'));
        $this->assertArrayNotHasKey('_ci_old_input', $_SESSION, '密碼不能留在 session');

        // 別的帳號不受影響
        $this->postForm('login', ['email' => 'someone@example.test', 'password' => 'wrong']);
        $this->assertStringNotContainsString('嘗試次數過多', (string) session('error'));
    }

    public function testLoginIsThrottledPerIp(): void
    {
        [$limit] = AuthThrottle::LOGIN_PER_IP;
        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('login', ['email' => 'user' . $i . '@example.test', 'password' => 'wrong']);
        }
        $this->postForm('login', ['email' => 'another@example.test', 'password' => 'wrong']);
        $this->assertStringContainsString('嘗試次數過多', (string) session('error'));
    }

    public function testCorrectLoginStillWorksAndPageViewsAreNotCounted(): void
    {
        $users = auth()->getProvider();
        $user  = new User(['username' => 'okuser', 'email' => 'ok@example.test', 'password' => 'Long-enough-123']);
        $users->save($user);
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $users->findById($id)->syncGroups('member');

        for ($i = 0; $i < 20; $i++) {
            $this->get('login')->assertOK();
        }
        $this->postForm('login', ['email' => 'ok@example.test', 'password' => 'Long-enough-123'])->assertRedirect();
        $this->assertTrue(auth()->loggedIn());
        auth()->logout();
    }

    public function testRegisterIsThrottledPerIp(): void
    {
        [$limit] = AuthThrottle::REGISTER_PER_IP;
        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('register', ['username' => 'x', 'email' => 'bad', 'password' => 'x', 'password_confirm' => 'x']);
            $this->assertStringNotContainsString('嘗試次數過多', (string) session('error'));
        }
        $this->postForm('register', ['username' => 'x', 'email' => 'bad', 'password' => 'x', 'password_confirm' => 'x']);
        $this->assertStringContainsString('嘗試次數過多', (string) session('error'));
    }

    public function testSecurityHeadersOnEveryPage(): void
    {
        foreach (['/', 'login', 'register'] as $path) {
            $response = $this->get($path)->response();
            $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'), $path);
            $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'), $path);
            $this->assertStringContainsString("frame-ancestors 'self'", $response->getHeaderLine('Content-Security-Policy'), $path);
            $this->assertStringContainsString('camera=()', $response->getHeaderLine('Permissions-Policy'), $path);
        }
    }

    public function testPasswordMustBeAtLeastTenCharacters(): void
    {
        $this->assertSame(10, config('Auth')->minimumPasswordLength);
        $result = service('passwords')->check('Ab3$xyz9q', new User(['username' => 'p', 'email' => 'p@example.test']));
        $this->assertFalse($result->isOK());
    }
}
