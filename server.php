<?php

/**
 * Laravel - A PHP Framework For Web Artisans
 *
 * @package  Laravel
 * @author   Taylor Otwell <taylor@laravel.com>
 */

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''
);

// This file allows us to emulate Apache's "mod_rewrite" functionality from the
// built-in PHP web server. This provides a convenient way to test a Laravel
// application without having installed a "real" web server software here.
if ($uri !== '/' && file_exists(__DIR__.'/public'.$uri)) {
    // PHP built-in server on Windows notoriously returns incorrect MIME types
    // if the OS registry is altered. We manually handle static assets to fix blank screens.
    $path = __DIR__.'/public'.$uri;
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    
    $mimes = [
        'css' => 'text/css',
        'js'  => 'application/javascript',
        'mjs' => 'application/javascript',
        'svg' => 'image/svg+xml',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'json' => 'application/json',
    ];

    if (isset($mimes[$extension])) {
        header('Content-Type: ' . $mimes[$extension]);
        readfile($path);
        exit;
    }

    return false;
}

if (getenv('NATIVEPHP_RUNNING') === 'true') {
    putenv('DB_CONNECTION=sqlite');
    putenv('DB_DATABASE=' . getenv('NATIVEPHP_DATABASE_PATH'));
    putenv('SESSION_DRIVER=file');
    putenv('CACHE_STORE=file');
    $_ENV['DB_CONNECTION'] = 'sqlite';
    $_ENV['DB_DATABASE'] = getenv('NATIVEPHP_DATABASE_PATH');
    $_ENV['SESSION_DRIVER'] = 'file';
    $_ENV['CACHE_STORE'] = 'file';
    $_SERVER['DB_CONNECTION'] = 'sqlite';
    $_SERVER['DB_DATABASE'] = getenv('NATIVEPHP_DATABASE_PATH');
    $_SERVER['SESSION_DRIVER'] = 'file';
    $_SERVER['CACHE_STORE'] = 'file';
}

require_once __DIR__.'/public/index.php';
