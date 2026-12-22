<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * 預約模組的操作頻率限制（路由 filter，掛在 app/Config/Routes/reservations.php）。
 *
 * 每個帳號各自計算（token bucket，CI4 Throttler）。超過時：
 * - 空位查詢回 429 JSON；送出表單導回上一頁並顯示「請稍後再試」；
 * - 操作紀錄記一筆「異常」，同一個帳號同一類一分鐘內只記一次，避免灌爆紀錄。
 */
class ReservationThrottle implements FilterInterface
{
    /** 類別 => [次數, 幾秒內] */
    public const LIMITS = [
        'create'       => [10, 600],   // 送出預約：10 分鐘 10 次
        'availability' => [60, 60],    // 表單查空位：每分鐘 60 次
        'action'       => [30, 60],    // 取消、審核、器材管理：每分鐘 30 次
    ];

    public function before(RequestInterface $request, $arguments = null)
    {
        $user = auth()->user();
        if ($user === null) {
            return null;   // 沒登入交給 session filter 擋
        }

        $kind = self::kind(strtoupper($request->getMethod()), self::routePath($request));
        if ($kind === null) {
            return null;
        }

        [$capacity, $seconds] = self::LIMITS[$kind];
        $throttler = Services::throttler();
        if ($throttler->check('rsv-' . $kind . '-' . $user->id, $capacity, $seconds)) {
            return null;
        }

        $wait = max(1, $throttler->getTokenTime());
        $this->logOnce($request, (int) $user->id, $kind, $capacity, $seconds);
        $message = sprintf('操作太頻繁，請 %d 秒後再試。', $wait);

        if ($kind === 'availability') {
            return Services::response()->setStatusCode(429)->setHeader('Retry-After', (string) $wait)
                ->setJSON(['error' => $message, 'reasons' => ['rate_limited']]);
        }

        return redirect()->back()->with('errors', [$message]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /** 相對 baseURL 的路由路徑（不含 index.php/），例如 /reservations */
    public static function routePath(RequestInterface $request): string
    {
        return '/' . trim($request instanceof IncomingRequest ? $request->getPath() : $request->getUri()->getPath(), '/');
    }

    /** 哪些請求要計次；一般瀏覽頁面不限制 */
    public static function kind(string $method, string $path): ?string
    {
        if ($method === 'GET') {
            return $path === '/reservations/availability' ? 'availability' : null;
        }
        if ($method !== 'POST') {
            return null;
        }

        return $path === '/reservations' ? 'create' : 'action';
    }

    private function logOnce(RequestInterface $request, int $userId, string $kind, int $capacity, int $seconds): void
    {
        $key = 'rsv-rl-logged-' . $kind . '-' . $userId;
        if (cache($key) !== null) {
            return;
        }
        cache()->save($key, 1, 60);

        $labels = ['create' => '送出預約', 'availability' => '查詢空位', 'action' => '取消或管理操作'];
        (new AuditLog())->record([
            'level'      => 'danger',
            'category'   => 'access',
            'event'      => 'rate_limited',
            'reasons'    => ['too_many'],
            'actor_id'   => $userId,
            'message'    => sprintf('%s太頻繁（超過 %d 秒 %d 次），已暫時擋下。', $labels[$kind], $seconds, $capacity),
            'method'     => strtoupper($request->getMethod()),
            'path'       => self::routePath($request),
            'ip_address' => $request->getIPAddress(),
        ]);
    }
}
