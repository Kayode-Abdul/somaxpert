<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// ──────────────────────────────────────────────────────────
// PRE-BOOT: Ensure SQLite tables exist BEFORE Laravel boots.
// When running inside NativePHP/Electron, the session/auth
// middleware will query the `users` table during the very
// first request.  If the database is blank (fresh install),
// that query crashes the entire PHP process before any
// service provider has a chance to run migrations.
// ──────────────────────────────────────────────────────────
if (getenv('NATIVEPHP_RUNNING') === 'true') {
    $dbPath = getenv('DB_DATABASE') ?: (getenv('NATIVEPHP_DATABASE_PATH') ?: null);
    $flagFile = $dbPath ? dirname($dbPath) . '/.migrated' : null;

    // Fingerprint = app version (passed by main.cjs) + number of migration files, so ANY
    // upgrade or newly added migration re-runs `migrate` without editing this file.
    $migrationCount = count(glob(__DIR__ . '/../database/migrations/*.php') ?: []);
    $appVersion = (getenv('LIMS_APP_VERSION') ?: '1.9.2') . '|' . $migrationCount;
    $needsMigration = !$flagFile || !file_exists($flagFile) || trim((string)@file_get_contents($flagFile)) !== $appVersion;

    // Serialise: several first requests (window + readiness probe + PHP workers) may arrive together.
    $lockHandle = ($dbPath && $needsMigration) ? @fopen(dirname($dbPath) . '/.migrate.lock', 'c') : false;
    if ($lockHandle) {
        flock($lockHandle, LOCK_EX);
        clearstatcache();
        $needsMigration = !file_exists($flagFile) || trim((string)@file_get_contents($flagFile)) !== $appVersion;
    }

    if ($dbPath && $flagFile && $needsMigration && file_exists($dbPath)) {
        try {
            // Find the PHP binary used by this process
            $phpBin = PHP_BINARY ?: 'php';
            $artisanPath = realpath(__DIR__ . '/../artisan');

            if ($artisanPath) {
                $cmd = escapeshellarg($phpBin)
                     . ' ' . escapeshellarg($artisanPath)
                     . ' migrate --database=sqlite --force 2>&1';

                $output = [];
                $exitCode = 0;
                exec($cmd, $output, $exitCode);

                // Log the result for debugging
                $logDir = dirname($dbPath);
                @file_put_contents(
                    $logDir . '/pre_boot_migration.log',
                    date('Y-m-d H:i:s') . " | exit={$exitCode}\n" . implode("\n", $output) . "\n",
                    FILE_APPEND
                );

                if ($exitCode === 0) {
                    @file_put_contents($flagFile, $appVersion);
                }
            }

            // Execution finished
        } catch (\Exception $e) {
            // Silently continue — Laravel will report the error properly
            $logDir = dirname($dbPath ?? '/tmp/fallback');
            @file_put_contents(
                $logDir . '/pre_boot_migration.log',
                date('Y-m-d H:i:s') . " | PRE-BOOT ERROR: " . $e->getMessage() . "\n",
                FILE_APPEND
            );
        }
    }

    if ($lockHandle) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
