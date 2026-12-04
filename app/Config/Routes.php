<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('spaces', 'Spaces::index', ['as' => 'spaces']);
$routes->get('spaces/map', 'Spaces::map', ['as' => 'spaces.map']);
$routes->get('spaces/(:num)', 'Spaces::show/$1', ['as' => 'spaces.show']);
$routes->get('spaces/(:num)/panorama', 'Spaces::panorama/$1', ['as' => 'spaces.panorama']);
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
});
