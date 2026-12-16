<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Shared helpers for detecting and interacting with the Electron / NativePHP desktop runtime.
 */
class DesktopRuntime
{
    /**
     * True only when PHP is actually executing inside the desktop runtime (not on the cloud server).
     */
    public static function isDesktop(): bool
    {
        if (
            filter_var(getenv('NATIVEPHP_RUNNING'), FILTER_VALIDATE_BOOLEAN)
            || filter_var($_SERVER['NATIVEPHP_RUNNING'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($_ENV['NATIVEPHP_RUNNING'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ) {
            return true;
        }

        if (function_exists('config') && filter_var(config('nativephp-internal.running', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return false;
    }

    /**
     * True when running in the desktop runtime OR serving a request from the Electron desktop shell.
     */
    public static function isDesktopRequest(): bool
    {
        if (self::isDesktop()) {
            return true;
        }

        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

        return is_string($ua) && (str_contains($ua, 'Electron') || str_contains($ua, 'somaXpert'));
    }

    /**
     * Resolve the bundled PHP binary path for spawning background artisan commands on desktop.
     */
    public static function phpBinary(): string
    {
        $phpBin = getenv('PHP_BINARY') ?: (defined('PHP_BINARY') ? PHP_BINARY : '');

        if ($phpBin && $phpBin !== 'php' && is_file($phpBin)) {
            return $phpBin;
        }

        $candidates = [
            base_path('../php/php'),
            base_path('../php/php.exe'),
            base_path('vendor/nativephp/php-bin/bin/mac/arm64/php'),
            base_path('vendor/nativephp/php-bin/bin/mac/x64/php'),
            base_path('vendor/nativephp/php-bin/bin/win/x64/php.exe'),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate && is_file($candidate)) {
                return $candidate;
            }
        }

        return 'php';
    }

    /**
     * Locate a bundled CA certificate bundle so HTTPS sync works reliably on Windows/macOS static PHP binaries.
     */
    public static function caBundlePath(): ?string
    {
        $candidates = [
            getenv('SOMAXPERT_CA_BUNDLE') ?: null,
            base_path('build/certs/cacert.pem'),
            base_path('../php/cacert.pem'),
            base_path('vendor/nativephp/php-bin/cacert.pem'),
            base_path('vendor/composer/ca-bundle/res/cacert.pem'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Resolve and validate the cloud sync API base URL.
     *
     * Protects desktop installs against malformed Lab `sync_url` values (for example,
     * a missing TLD like `https://somaxpert/api/sync` saved in Lab Settings) by repairing
     * known typos or falling back to `config('services.sync_live_server_url')`.
     */
    public static function resolveSyncUrl(?\App\Models\Lab $lab = null): string
    {
        $default = rtrim((string) config('services.sync_live_server_url', 'https://somaxpert.com/api/sync'), '/');
        if ($default === '') {
            $default = 'https://somaxpert.com/api/sync';
        }

        $candidate = is_string($lab?->sync_url) ? trim($lab->sync_url) : '';
        if ($candidate === '') {
            return $default;
        }

        $candidate = rtrim($candidate, '/');
        $parts = parse_url($candidate);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            Log::warning("Ignoring malformed lab sync_url '{$candidate}'; falling back to {$default}");
            return $default;
        }

        // Auto-repair the common missing-TLD typo (`https://somaxpert/api/sync` -> `https://somaxpert.com/api/sync`)
        if ($host === 'somaxpert') {
            $repaired = preg_replace('#^(https?://)somaxpert(?=/|:|$)#i', '$1somaxpert.com', $candidate) ?: $default;
            if (\Illuminate\Support\Facades\Cache::add('desktop_sync_url_typo_logged', true, 3600)) {
                Log::warning("Auto-repaired lab sync_url typo '{$candidate}' -> '{$repaired}'");
            }
            return $repaired;
        }

        // Reject single-label hostnames (missing TLD) unless explicitly localhost or a valid IP
        $isLocalOrIp = $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (!$isLocalOrIp && !str_contains($host, '.')) {
            Log::warning("Ignoring unresolvable lab sync_url host '{$host}'; falling back to {$default}");
            return $default;
        }

        return $candidate;
    }

    /**
     * Launch `php artisan sync:run` asynchronously without blocking the web request.
     * Note: Never pre-set Cache('is_syncing') here — RunSyncEngine sets it after acquiring sync.lock.
     * Instead, write a short-lived `phase: starting` marker so /sync/status knows a boot is in progress.
     */
    public static function spawnBackgroundSync(): void
    {
        if (!self::isDesktopRequest()) {
            return;
        }

        $phpBin = self::phpBinary();
        $artisan = base_path('artisan');
        $dbPath = (string) (config('database.connections.sqlite.database') ?: (getenv('APPDATA') . '/somaxpert/database.sqlite'));
        $storagePath = storage_path();
        $appData = getenv('APPDATA') ?: dirname($storagePath);
        $caBundle = self::caBundlePath();

        // If sync:run is already running (holds sync.lock), do NOT overwrite its live
        // sync_progress.json back to 0% or spawn a duplicate process.
        $lockPath = rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR . 'sync.lock';
        $probe = @fopen($lockPath, 'c+');
        if ($probe) {
            $gotLock = flock($probe, LOCK_EX | LOCK_NB);
            if ($gotLock) {
                flock($probe, LOCK_UN);
                fclose($probe);
            } else {
                fclose($probe);
                return;
            }
        }

        // Mark starting state in sync_progress.json (does NOT touch sync.lock or Cache is_syncing)
        try {
            $progressPath = rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR . 'sync_progress.json';
            @file_put_contents($progressPath, json_encode([
                'phase' => 'starting',
                'message' => 'Starting synchronization…',
                'percent' => 1,
                'table' => null,
                'batch' => 0,
                'tables_done' => 0,
                'tables_total' => count(SyncSchema::TABLES),
                'records_in_batch' => 0,
                'is_initial' => !file_exists(rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR . 'last_sync_time.txt'),
                'updated_at' => now()->toDateTimeString(),
            ]));
        } catch (\Throwable $e) {
            // Non-fatal
        }

        try {
            // Preferred: ask Electron's localhost control server to spawn sync:run directly
            // in-memory with phpEnv (zero .cmd files and zero secrets written to disk).
            $controlPort = (int) (getenv('SOMAXPERT_CONTROL_PORT') ?: 0);
            $ingestToken = (string) (config('services.desktop_ingest_token') ?: getenv('DESKTOP_INGEST_TOKEN') ?: '');
            if ($controlPort > 0 && $ingestToken !== '') {
                $resp = \Illuminate\Support\Facades\Http::timeout(3)
                    ->withHeaders(['X-Desktop-Ingest-Token' => $ingestToken])
                    ->post("http://127.0.0.1:{$controlPort}/trigger-sync");

                if ($resp->successful()) {
                    return;
                }
            }

            if (PHP_OS_FAMILY === 'Windows') {
                // Fallback when running outside packaged Electron (dev/CLI):
                // Never write APP_KEY or tokens to disk; child inherits them in memory.
                $cacheDir = rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'cache';
                $logDir = rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR . 'logs';
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0755, true);
                }
                if (!is_dir($logDir)) {
                    @mkdir($logDir, 0755, true);
                }

                $cmdFile = $cacheDir . DIRECTORY_SEPARATOR . 'run_sync.cmd';
                $logFile = $logDir . DIRECTORY_SEPARATOR . 'sync_spawn.log';

                $lines = [
                    '@echo off',
                    'set "NATIVEPHP_RUNNING=true"',
                    'set "DB_CONNECTION=sqlite"',
                    'set "DB_DATABASE=' . $dbPath . '"',
                    'set "NATIVEPHP_DATABASE_PATH=' . $dbPath . '"',
                    'set "NATIVEPHP_STORAGE_PATH=' . $storagePath . '"',
                    'set "LARAVEL_STORAGE_PATH=' . $storagePath . '"',
                    'set "APPDATA=' . $appData . '"',
                    'set "CACHE_STORE=file"',
                    'set "PHP_BINARY=' . $phpBin . '"',
                ];

                $phpArgs = '"' . $phpBin . '"';
                if ($caBundle !== null) {
                    $phpArgs .= ' -d "curl.cainfo=' . $caBundle . '" -d "openssl.cafile=' . $caBundle . '"';
                }
                $phpArgs .= ' "' . $artisan . '" sync:run >> "' . $logFile . '" 2>&1';
                $lines[] = $phpArgs;

                file_put_contents($cmdFile, implode("\r\n", $lines) . "\r\n");

                // Redirect stdin/stdout/stderr away from popen()'s pipe so pclose() never
                // kills the detached sync process with "The process tried to write to a nonexistent pipe."
                $handle = popen('start "" /B "' . $cmdFile . '" < NUL > NUL 2>&1', 'r');
                if (is_resource($handle)) {
                    pclose($handle);
                }
            } else {
                $iniFlags = '';
                if ($caBundle !== null) {
                    $iniFlags = ' -d ' . escapeshellarg('curl.cainfo=' . $caBundle)
                        . ' -d ' . escapeshellarg('openssl.cafile=' . $caBundle);
                }
                $logFile = rtrim($storagePath, '/\\') . '/logs/sync_spawn.log';
                $cmd = 'NATIVEPHP_RUNNING=true'
                    . ' DB_CONNECTION=sqlite'
                    . ' DB_DATABASE=' . escapeshellarg($dbPath)
                    . ' NATIVEPHP_DATABASE_PATH=' . escapeshellarg($dbPath)
                    . ' NATIVEPHP_STORAGE_PATH=' . escapeshellarg($storagePath)
                    . ' LARAVEL_STORAGE_PATH=' . escapeshellarg($storagePath)
                    . ' APPDATA=' . escapeshellarg($appData)
                    . ' CACHE_STORE=file'
                    . ' PHP_BINARY=' . escapeshellarg($phpBin)
                    . ' ' . escapeshellarg($phpBin)
                    . $iniFlags
                    . ' ' . escapeshellarg($artisan)
                    . ' sync:run >> ' . escapeshellarg($logFile) . ' 2>&1 &';

                exec($cmd);
            }
        } catch (\Throwable $e) {
            Log::warning('Background Sync Trigger Failed: ' . $e->getMessage());
            throw $e;
        }
    }
}
