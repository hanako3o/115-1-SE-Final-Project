<?php

namespace Tests\Feature;

use App\Models\RoomModel;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * 驗證全站固定導覽列、回頂部按鈕、雙分頁登入不卡 CSRF、平面圖右側預覽與新增教室快捷點建檔。
 *
 * @internal
 */
final class SiteEnhancementsTest extends CIUnitTestCase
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

    public function testStickyHeaderAndBackToTopAppearOnPublicPages(): void
    {
        $res = $this->get('/');
        $res->assertOK();
        $res->assertSee('data-back-to-top');
        $res->assertSee('js/site-ui.js');
        $res->assertSee('空間查詢');
    }

    public function testTwoTabsSharingSessionCsrfDoNotBlockLogin(): void
    {
        $this->assertFalse(config('Security')->regenerate);

        $users = auth()->getProvider();
        $user  = new User([
            'username' => 'twotabuser',
            'email'    => 'twotab@example.test',
            'password' => 'LongPass2026!',
        ]);
        $users->save($user);
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $users->findById($id)->syncGroups('member');

        // 模擬兩個頁籤各自載入 /login，取得相同的 session CSRF token
        $this->get('login')->assertOK();
        $tokenTab1 = csrf_hash();
        $this->get('login')->assertOK();
        $tokenTab2 = csrf_hash();
        $this->assertSame($tokenTab1, $tokenTab2);

        // 頁籤 1 先送出登入（例如輸錯密碼）
        $this->call('POST', 'login', [
            csrf_token() => $tokenTab1,
            'email'      => 'twotab@example.test',
            'password'   => 'WrongPass2026!',
        ])->assertRedirect();

        // 頁籤 2 用原本的 token 送出正確登入，不會因為頁籤 1 觸發「頁面過期」
        $this->call('POST', 'login', [
            csrf_token() => $tokenTab2,
            'email'      => 'twotab@example.test',
            'password'   => 'LongPass2026!',
        ])->assertRedirect();
        $this->assertTrue(auth()->loggedIn());
    }

    public function testAdminCanCreateRoomWithFloorPlanQuickPinAndSeeSplitPreview(): void
    {
        $users = auth()->getProvider();
        $admin = new User([
            'username' => 'mapadmin',
            'email'    => 'mapadmin@example.test',
            'password' => 'AdminPass2026!',
        ]);
        $users->save($admin);
        $id = (int) $users->getInsertID();
        $users->update($id, ['status' => 'approved', 'active' => 1]);
        $admin = $users->findById($id);
        $admin->syncGroups('admin');

        $this->actingAs($admin)->call('POST', 'admin/spaces', [
            csrf_token()  => csrf_hash(),
            'code'        => '199',
            'name'        => '管199創新討論室',
            'floor'       => '1F',
            'description' => '測試建檔於一樓平面圖快捷點。',
            'map_x'       => '42.50',
            'map_y'       => '55.25',
        ])->assertRedirectTo(url_to('admin.spaces'));

        $created = model(RoomModel::class)->where('code', '199')->first();
        $this->assertNotNull($created);
        $this->assertEquals(42.50, (float) $created['map_x']);
        $this->assertEquals(55.25, (float) $created['map_y']);

        // 訪客開啟 1F 平面圖應看到 199 的快捷點座標與右側詳細預覽結構
        auth('session')->getAuthenticator()->logout();
        $mapPage = $this->get('/?view=map&floor=1F');
        $mapPage->assertOK();
        $body = (string) $mapPage->getBody();
        $this->assertStringContainsString('data-room-select="199"', $body);
        $this->assertStringContainsString('left: 42.5%; top: 55.25%', $body);
        $mapPage->assertSee('放大詳細頁');
        $this->assertStringContainsString('floor-map-rooms', $body);
    }
}
