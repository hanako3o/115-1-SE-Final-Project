<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * 登入、註冊的次數限制，防暴力破解密碼與大量註冊（Config\Filters::$filters 掛在 login、register）。
 *
 * - 登入：同一個 IP 5 分鐘 10 次、同一個 email 5 分鐘 5 次（換 IP 猜同一個帳號也會被擋）
 * - 註冊：同一個 IP 1 小時 5 次
 * 只計 POST；打開頁面不計。超過時導回原頁顯示等待秒數，並寫進 writable/logs。
 */
class AuthThrottle implements FilterInterface
{
    public const LOGIN_PER_IP    = [10, 300];
    public const LOGIN_PER_EMAIL = [5, 300];
    public const REGISTER_PER_IP = [5, 3600];

    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return null;
        }

        // 用相對 baseURL 的路由路徑比對：網址帶 index.php/ 或子資料夾時仍是 login、register
        $path = trim($request instanceof IncomingRequest ? $request->getPath() : $request->getUri()->getPath(), '/');
        $ip   = $request->getIPAddress();
        $buckets = match ($path) {
            'login'    => [['login-ip-' . $ip, ...self::LOGIN_PER_IP], ['login-email-' . self::emailKey($request->getPost('email')), ...self::LOGIN_PER_EMAIL]],
            'register' => [['register-ip-' . $ip, ...self::REGISTER_PER_IP]],
            default    => [],
        };

        $throttler = Services::throttler();
        foreach ($buckets as [$key, $capacity, $seconds]) {
            if (! $throttler->check(self::cacheKey($key), $capacity, $seconds)) {
                $wait = max(1, $throttler->getTokenTime());
                log_message('warning', '[auth] {path} 次數過多被暫停：{key}，IP {ip}', ['path' => $path, 'key' => $key, 'ip' => $ip]);

                // 不用 withInput()：那會把密碼存進 session
                return redirect()->back()->with('error', sprintf('嘗試次數過多，請 %d 秒後再試。', $wait));
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /** email 不分大小寫，先雜湊再當快取 key（快取 key 不能有 @ 等保留字元） */
    private static function emailKey(mixed $email): string
    {
        return is_string($email) && trim($email) !== '' ? md5(strtolower(trim($email))) : 'none';
    }

    private static function cacheKey(string $key): string
    {
        return 'auth-' . md5($key);
    }
}
