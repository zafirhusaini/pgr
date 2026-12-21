<?php
use CodeIgniter\Router\RouteCollection;
/** @var RouteCollection $routes */
$routes->match(['get','head'], '/', 'Shop::home');
$routes->match(['get','head'], 'equipment', 'Shop::catalogue');
$routes->match(['get','head'], 'equipment/(:num)', 'Shop::item/$1');
$routes->post('equipment/(:num)', 'Shop::preview/$1');
foreach (['login','register'] as $path) {
    $routes->match(['get','head'], $path, 'Account::form/'.$path);
    $routes->post($path, 'Account::'.$path);
}
// No public provider callbacks on InfinityFree. Local fixture tests call the service directly.
$routes->post('logout', 'Account::logout');
$routes->group('', ['filter'=>'role:hiker'], static function ($r) {
    $r->get('payments', 'Payments::listing');
    $r->get('payments/(:num)', 'Payments::detail/$1');
    $r->get('payments/(:num)/return', 'Payments::back/$1');
    $r->get('payments/(:num)/receipt', 'Payments::receipt/$1');
    $r->post('payments/(:num)/close', 'Payments::close/$1');
    $r->get('bookings/(:num)/pay', 'Payments::checkout/$1');
    $r->post('bookings/(:num)/pay', 'Payments::pay/$1');
    $r->get('dashboard', 'Hiker::dashboard');
    $r->get('profile', 'Hiker::profile');
    $r->post('profile', 'Hiker::save');
    $r->get('password', 'Hiker::password');
    $r->post('password', 'Hiker::changePassword');
    $r->get('bookings/(:num)/confirmed', 'Bookings::confirmation/$1');
    $r->get('cart', 'Shop::cart');
    $r->get('cart/availability', 'Shop::availability');
    $r->post('cart/(:num)', 'Shop::change/$1');
    $r->get('checkout', 'Shop::expiredReview');
    $r->get('checkout/confirm', 'Shop::expiredReview');
    $r->post('checkout', 'Shop::checkout');
    $r->post('checkout/confirm', 'Shop::confirmCheckout');
    $r->get('bookings', 'Bookings::listing');
    $r->get('bookings/(:num)', 'Bookings::detail/$1');
    $r->get('bookings/(:num)/receipt', 'Bookings::receipt/$1');
    $r->get('bookings/(:num)/pdf', 'Bookings::slip/$1');
    $r->post('bookings/(:num)/cancel', 'Bookings::cancel/$1');
});
$routes->group('management', ['filter'=>'role:admin'], static function ($r) {
    $r->get('/', 'Office::dashboard');
    $r->get('password', 'Hiker::password');
    $r->post('password', 'Hiker::changePassword');
    $r->post('rentals/(:num)/cancel', 'Bookings::staffCancel/$1');
    $r->get('equipment', 'Gear::listing');
    $r->get('equipment/new', 'Gear::form');
    $r->get('equipment/(:num)', 'Gear::form/$1');
    $r->post('equipment', 'Gear::save');
    $r->post('equipment/(:num)', 'Gear::save/$1');
    $r->post('equipment/(:num)/delete', 'Gear::remove/$1');
    $r->post('equipment/(:num)/adjust', 'Gear::adjust/$1');
    $r->get('danger-zone', 'DangerZone::index');
    $r->post('danger-zone/preview', 'DangerZone::preview');
    $r->post('danger-zone/delete', 'DangerZone::delete');
    $r->get('payments', 'Payments::listing');
    $r->get('payments/pdf', 'Payments::listing/pdf');
    $r->get('payments/(:num)', 'Payments::detail/$1');
    $r->get('payments/(:num)/receipt', 'Payments::receipt/$1');
    $r->post('payments/(:num)/refund', 'Payments::refund/$1');
    $r->get('collections', 'Bookings::collections');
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
    $r->get('reports/csv', 'Office::reports/csv');
    $r->get('reports/excel', 'Office::reports/csv');
});
foreach (array_keys(\App\Controllers\Guide::PAGES) as $slug) {
    $routes->match(['get','head'], $slug, 'Guide::show/'.$slug);
}
