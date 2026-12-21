<?php

namespace Config;

use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\FrameworkException;
use CodeIgniter\HotReloader\HotReloader;

/*
 * --------------------------------------------------------------------
 * Application Events
 * --------------------------------------------------------------------
 * Events allow you to tap into the execution of the program without
 * modifying or extending core files. This file provides a central
 * location to define your events, though they can always be added
 * at run-time, also, if needed.
 *
 * You create code that can execute by subscribing to events with
 * the 'on()' method. This accepts any form of callable, including
 * Closures, that will be executed when the event is triggered.
 *
 * Example:
 *      Events::on('create', [$myInstance, 'myMethod']);
 */

Events::on('pre_system', static function (): void {
    if (defined('PEAKGEAR_HOSTED')) {
        $app = config('App');
        $cookie = config('Cookie');
        $db = config('Database')->default;
        $ready = ENVIRONMENT === 'production' && str_starts_with($app->baseURL, 'https://')
            && $app->forceGlobalSecureRequests && $cookie->secure && $cookie->httponly
            && in_array($cookie->samesite,['Lax','Strict'],true)
            && !in_array($db['hostname'], ['localhost','127.0.0.1','YOUR_DATABASE_HOST'], true)
            && $db['username'] !== '' && $db['username'] !== 'YOUR_DATABASE_USER'
            && $db['password'] !== '' && $db['password'] !== 'YOUR_DATABASE_PASSWORD'
            && $db['database'] !== '' && $db['database'] !== 'YOUR_DATABASE_NAME'
            && in_array(env('PAYMENTS_MODE','off'), ['simulated','off'], true);
        foreach (['intl','mbstring','mysqli','dom','xml','fileinfo','ctype','iconv','session','openssl','zlib'] as $extension) {
            $ready = $ready && extension_loaded($extension);
        }
        foreach (['cache','logs','session','pdf'] as $name) {
            $ready = $ready && is_writable(WRITEPATH.$name);
        }
        $ready = $ready && is_writable(FCPATH.'uploads/equipment');
        if (!$ready) {
            http_response_code(503);
            exit('PeakGear configuration is incomplete. Contact the site administrator.');
        }
    }

    if (ENVIRONMENT !== 'testing') {
        $value = ini_get('zlib.output_compression');

        if (filter_var($value, FILTER_VALIDATE_BOOLEAN) || (int) $value > 0) {
            throw FrameworkException::forEnabledZlibOutputCompression();
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        ob_start(static fn ($buffer) => $buffer);
    }

    /*
     * --------------------------------------------------------------------
     * Debug Toolbar Listeners.
     * --------------------------------------------------------------------
     * If you delete, they will no longer be collected.
     */
    if (CI_DEBUG && ! is_cli()) {
        service('toolbar')->respond();
        // Hot Reload route - for framework use on the hot reloader.
        if (ENVIRONMENT === 'development') {
            service('routes')->get('__hot-reload', static function (): void {
                (new HotReloader())->run();
            });
        }
    }
});
