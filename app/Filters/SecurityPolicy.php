<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 全站補上的安全標頭（Config\Filters::$globals after）。
 *
 * CSP 只放不會影響現有頁面的幾條：各頁還有行內 <script> 和 CDN（FullCalendar、Pannellum），
 * 要收緊 script-src 得先把行內程式搬到檔案，之後再做。
 * - frame-ancestors 'self'：不能被別的網站用 iframe 嵌入（點擊劫持）
 * - object-src 'none'：不載入 Flash 等外掛
 * - base-uri 'self'：被插入的 <base> 不能把相對網址導去別的網站
 * 沒加 form-action：用 127.0.0.1 開但 baseURL 是 localhost 時，登入後的轉址會被瀏覽器擋掉。
 */
class SecurityPolicy implements FilterInterface
{
    public const CSP = "frame-ancestors 'self'; object-src 'none'; base-uri 'self'";

    // 全景照片會用到陀螺儀，所以 gyroscope、accelerometer 不關
    public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), payment=(), usb=()';

    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (! $response->hasHeader('Content-Security-Policy')) {
            $response->setHeader('Content-Security-Policy', self::CSP);
        }
        if (! $response->hasHeader('Permissions-Policy')) {
            $response->setHeader('Permissions-Policy', self::PERMISSIONS);
        }

        return $response;
    }
}
