<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 路由 filter：已登入、但不是管理員的人打開或送出借用管理／物品管理的網址時，記一筆「異常」。
 * 本身不擋人，擋人交給後面的 group filter（app/Config/Routes/reservations.php 依序排在它後面）。
 * 直接用類別名稱掛在模組自己的路由上，不需要改共用的 Config\Filters。
 */
class StaffAccessAudit implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = auth()->user();
        if ($user === null || ReservationPolicy::canManage($user)) {
            return null;
        }

        $method = strtoupper($request->getMethod());
        $path   = '/' . ltrim($request->getUri()->getPath(), '/');
        (new AuditLog())->record([
            'level'          => 'danger',
            'category'       => 'access',
            'event'          => 'forbidden_page',
            'reasons'        => ['not_staff'],
            'actor_id'       => (int) $user->id,
            'reservation_id' => preg_match('#/reservations/admin/(\d+)#', $path, $m) === 1 ? (int) $m[1] : null,
            'message'        => sprintf('%s（%s）想%s管理功能，已擋下。', $user->username ?? ('使用者 #' . $user->id), implode('、', $user->getGroups()), $method === 'GET' ? '打開' : '送出'),
            'method'         => $method,
            'path'           => $path,
            'ip_address'     => $request->getIPAddress(),
        ]);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
