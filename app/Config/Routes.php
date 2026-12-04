<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('spaces', 'Spaces::index', ['as' => 'spaces']);
$routes->get('spaces/(:num)', 'Spaces::show/$1', ['as' => 'spaces.show']);
service('auth')->routes($routes, ['only' => ['login', 'logout']]);
$routes->get('register', 'Registration::registerView', ['as' => 'register']);
$routes->post('register', 'Registration::registerAction');

$routes->get('account', 'Home::account', ['filter' => 'session']);
$routes->group('admin', ['filter' => ['session', 'group:admin']], static function (RouteCollection $routes) {
    $routes->get('accounts', 'Accounts::index');
    $routes->post('accounts/(:num)', 'Accounts::update/$1');
});
