<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * 表單帶的 CSRF token 過期（開兩個分頁、按上一頁再送出）時，導回原頁並說明，不顯示錯誤頁。
 *
 * @internal
 */
final class CsrfExpiredTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace;
    protected $refresh = true;

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('throttler');
        Services::throttler()->setTestTime(time());
    }

    public function testExpiredTokenRedirectsBackWithMessage(): void
    {
        $result = $this->withHeaders(['Referer' => site_url('login')])
            ->post('login', ['csrf_test_name' => 'stale-token', 'email' => 'a@example.test', 'password' => 'x']);

        $result->assertRedirect();
        $this->assertSame('這個頁面已經過期，請重新整理後再試一次。', session('error'));
    }
}
