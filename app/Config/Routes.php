<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Spaces::index');
$routes->get('spaces', 'Spaces::index', ['as' => 'spaces']);
$routes->get('spaces/panorama-credits', 'Spaces::panoramaCredits', ['as' => 'spaces.panorama-credits']);
$routes->get('spaces/catalog/(:segment)', 'Spaces::catalogRoom/$1', ['as' => 'spaces.catalog']);
$routes->get('spaces/(:num)', 'Spaces::show/$1', ['as' => 'spaces.show']);
$routes->get('spaces/(:num)/panorama', 'Spaces::panorama/$1', ['as' => 'spaces.panorama']);
$routes->get('spaces/(:num)/photo/(:segment)', 'Spaces::photo/$1/$2', ['as' => 'spaces.photo']);
$routes->get('spaces/(:num)/reserve', 'Spaces::reserve/$1', ['as' => 'spaces.reserve', 'filter' => 'session']);
service('auth')->routes($routes, ['only' => ['login', 'logout']]);
$routes->get('register', 'Registration::registerView', ['as' => 'register']);
$routes->post('register', 'Registration::registerAction');

$routes->get('account', 'Home::account', ['filter' => 'session']);
$routes->group('admin', ['filter' => ['session', 'group:admin']], static function (RouteCollection $routes) {
    $routes->get('accounts', 'Accounts::index');
    $routes->post('accounts/(:num)', 'Accounts::update/$1');
    $routes->get('spaces', 'ManageSpaces::index', ['as' => 'admin.spaces']);
    $routes->get('spaces/new', 'ManageSpaces::create', ['as' => 'admin.spaces.new']);
    $routes->post('spaces', 'ManageSpaces::store', ['as' => 'admin.spaces.store']);
    $routes->get('spaces/(:num)/edit', 'ManageSpaces::edit/$1', ['as' => 'admin.spaces.edit']);
    $routes->post('spaces/(:num)', 'ManageSpaces::update/$1', ['as' => 'admin.spaces.update']);
    $routes->post('spaces/(:num)/delete', 'ManageSpaces::delete/$1', ['as' => 'admin.spaces.delete']);
    $routes->post('spaces/(:num)/photos', 'ManageSpaces::photos/$1', ['as' => 'admin.spaces.photos']);
});

$scheduleAccess = ['filter' => ['session', 'group:teacher,admin']];
$routes->get('scheduling', 'SchedulesController::index', $scheduleAccess + ['as' => 'schedules']);
$routes->group('schedules', $scheduleAccess, static function (RouteCollection $routes) {
    $routes->get('/', 'SchedulesController::index');
    $routes->post('create', 'SchedulesController::create');
    $routes->post('update/(:num)', 'SchedulesController::update/$1');
    $routes->post('delete/(:num)', 'SchedulesController::delete/$1');
});
$routes->post('schedules/drag-update', 'SchedulesController::dragUpdate', [
    'filter' => ['session', 'group:admin'],
]);
