<?php

/**
 * 模組二：空間／物品預約借用。由 Config\Routing::$routeFiles 載入。
 *
 * @var CodeIgniter\Router\RouteCollection $routes
 */

use App\Libraries\Reservations\ReservationPolicy;
use App\Libraries\Reservations\ReservationThrottle;
use App\Libraries\Reservations\StaffAccessAudit;
use CodeIgniter\Router\RouteCollection;

// invalidchars：非 UTF-8 與控制字元直接 400；secureheaders：禁止被別的網站用 iframe 嵌入、禁止瀏覽器猜檔案類型等。
// StaffAccessAudit 排在 group filter 前面：非管理員被擋下之前先記一筆「異常」到操作紀錄。
// ReservationThrottle：每個帳號的送出、查空位、管理操作次數上限，超過記「異常」。
$staff   = ['invalidchars', 'secureheaders', 'session', StaffAccessAudit::class, ReservationPolicy::filter(ReservationPolicy::STAFF_GROUPS), ReservationThrottle::class];
$members = ['invalidchars', 'secureheaders', 'session', ReservationPolicy::filter(ReservationPolicy::BOOKING_GROUPS), ReservationThrottle::class];

// 管理員（先定義，避免被下面的 reservations/(:num) 規則吃掉）
$routes->group('reservations/admin', ['namespace' => 'App\Controllers\Reservations', 'filter' => $staff], static function (RouteCollection $routes) {
    $routes->get('/', 'Admin::index');
    $routes->get('logs', 'Admin::logs');
    $routes->get('(:num)', 'Admin::show/$1');
    $routes->post('(:num)/approve', 'Admin::approve/$1');
    $routes->post('(:num)/reject', 'Admin::reject/$1');
    $routes->post('(:num)/checkout', 'Admin::checkOut/$1');
    $routes->post('(:num)/return', 'Admin::markReturned/$1');
});

$routes->group('reservations/items', ['namespace' => 'App\Controllers\Reservations', 'filter' => $staff], static function (RouteCollection $routes) {
    $routes->get('/', 'Items::index');
    $routes->post('/', 'Items::create');
    $routes->post('(:num)', 'Items::update/$1');
});

// 教室週視圖：不用登入也能看借用情況（別人的借用只顯示狀態）。訪客的查詢次數在 Calendar::events 依 IP 限制
$routes->group('reservations', ['namespace' => 'App\Controllers\Reservations', 'filter' => ['invalidchars', 'secureheaders']], static function (RouteCollection $routes) {
    $routes->get('calendar', 'Calendar::calendar');
    $routes->get('events', 'Calendar::events');
});

// 登入、帳號已核准、角色是 member／teacher／admin 的使用者
$routes->group('reservations', ['namespace' => 'App\Controllers\Reservations', 'filter' => $members], static function (RouteCollection $routes) {
    $routes->get('/', 'Reservations::index');
    $routes->post('/', 'Reservations::create');
    $routes->get('new', 'Reservations::new');
    $routes->get('availability', 'Reservations::availability');
    $routes->post('(:num)/cancel', 'Reservations::cancel/$1');
});
