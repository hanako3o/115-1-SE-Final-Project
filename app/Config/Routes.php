<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');

service('auth')->routes($routes);

$routes->get('accounts', 'Accounts::index');
$routes->post('accounts/(:num)/approve', 'Accounts::approve/$1');
$routes->post('accounts/(:num)/reject', 'Accounts::reject/$1');

// 志願排課模組路由
$routes->get('schedules', 'SchedulesController::index');
$routes->post('schedules/create', 'SchedulesController::create');
$routes->post('schedules/update/(:num)', 'SchedulesController::update/$1');
$routes->post('schedules/delete/(:num)', 'SchedulesController::delete/$1');// 志願排課模組路由
$routes->get('schedules', 'SchedulesController::index');
$routes->post('schedules/create', 'SchedulesController::create');
$routes->post('schedules/update/(:num)', 'SchedulesController::update/$1');
$routes->post('schedules/delete/(:num)', 'SchedulesController::delete/$1');
$routes->post('schedules/drag-update', 'SchedulesController::dragUpdate');