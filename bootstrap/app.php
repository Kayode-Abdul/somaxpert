<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            \App\Http\Middleware\CheckSystemLock::class,
            \App\Http\Middleware\EnforceLocalLicense::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'lab.subscription' => \App\Http\Middleware\LabSubscriptionMiddleware::class,
            'desktop.ingest' => \App\Http\Middleware\DesktopIngestAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

if (PHP_OS_FAMILY === 'Windows') {
    foreach (range('A', 'Z') as $drive) {
        $app->addAbsoluteCachePathPrefix($drive . ':\\');
        $app->addAbsoluteCachePathPrefix($drive . ':/');
        $app->addAbsoluteCachePathPrefix(strtolower($drive) . ':\\');
        $app->addAbsoluteCachePathPrefix(strtolower($drive) . ':/');
    }

    // PackageManifest was instantiated inside Application::__construct() before prefixes
    // were added above; rebind it so APP_PACKAGES_CACHE on Windows resolves cleanly.
    $app->instance(
        \Illuminate\Foundation\PackageManifest::class,
        new \Illuminate\Foundation\PackageManifest(
            new \Illuminate\Filesystem\Filesystem,
            $app->basePath(),
            $app->getCachedPackagesPath()
        )
    );
}

if (env('NATIVEPHP_STORAGE_PATH')) {
    $app->useStoragePath(env('NATIVEPHP_STORAGE_PATH'));
}

return $app;
