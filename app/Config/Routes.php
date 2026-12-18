<?php
use CodeIgniter\Router\RouteCollection;
/** @var RouteCollection $routes */
$routes->get('/', 'Shop::home');
$routes->get('equipment', 'Shop::catalogue');
$routes->get('equipment/(:num)', 'Shop::item/$1');
$routes->post('equipment/(:num)', 'Shop::preview/$1');
foreach (['login','register'] as $path) {
    $routes->get($path, 'Account::form/'.$path);
    $routes->post($path, 'Account::'.$path);
}
$routes->post('logout', 'Account::logout');
$routes->group('', ['filter'=>'role:hiker'], static function ($r) {
    $r->get('dashboard', 'Hiker::dashboard');
    $r->get('profile', 'Hiker::profile');
    $r->post('profile', 'Hiker::save');
    $r->get('password', 'Hiker::password');
    $r->post('password', 'Hiker::changePassword');
    $r->get('bookings/(:num)/confirmed', 'Bookings::confirmation/$1');
    $r->get('cart', 'Shop::cart');
    $r->post('cart/(:num)', 'Shop::change/$1');
    $r->post('checkout', 'Shop::checkout');
    $r->get('bookings', 'Bookings::listing');
    $r->get('bookings/(:num)', 'Bookings::detail/$1');
    $r->get('bookings/(:num)/pdf', 'Bookings::slip/$1');
    $r->post('bookings/(:num)/cancel', 'Bookings::cancel/$1');
});
$routes->group('management', ['filter'=>'role:admin'], static function ($r) {
    $r->get('/', 'Office::dashboard');
    $r->get('equipment', 'Gear::listing');
    $r->get('equipment/new', 'Gear::form');
    $r->get('equipment/(:num)', 'Gear::form/$1');
    $r->post('equipment', 'Gear::save');
    $r->post('equipment/(:num)', 'Gear::save/$1');
    $r->post('equipment/(:num)/delete', 'Gear::remove/$1');
    $r->post('equipment/(:num)/adjust', 'Gear::adjust/$1');
    $r->get('rentals', 'Bookings::listing');
    $r->get('rentals/(:num)', 'Bookings::detail/$1');
    $r->get('rentals/(:num)/pdf', 'Bookings::slip/$1');
    $r->post('rentals/(:num)/collect', 'Bookings::collect/$1');
    $r->post('rentals/(:num)/return', 'Bookings::inspect/$1');
    foreach (['calendar','customers','condition','utilisation'] as $path) {
        $r->get($path, 'Operations::'.$path);
    }
    $r->get('utilisation/pdf', 'Operations::utilisation/pdf');
    $r->get('reports', 'Office::reports');
    $r->get('reports/pdf', 'Office::reports/pdf');
});

foreach (array_keys(\App\Controllers\Guide::PAGES) as $slug) {
    $routes->get($slug, 'Guide::show/'.$slug);
}
