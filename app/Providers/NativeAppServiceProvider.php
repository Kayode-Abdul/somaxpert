<?php

namespace App\Providers;

use Native\Laravel\Facades\Window;
use Native\Laravel\Contracts\ProvidesPhpIni;
use Illuminate\Support\Facades\Artisan;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Executed once the native application has been booted.
     * Use this method to open windows, register global shortcuts, etc.
     */
    public function boot(): void
    {
        $dbPath = config('database.connections.sqlite.database');
        if (!file_exists($dbPath) || filesize($dbPath) === 0) {
            // Ensure the directory exists
            $dir = dirname($dbPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            touch($dbPath);
        }

        // Force SQLite connection for NativePHP to ignore any cached or .env MySQL settings
        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => $dbPath]);
        config(['database.connections.nativephp.database' => $dbPath]);
        config(['queue.failed.database' => 'sqlite']);
        config(['queue.batching.database' => 'sqlite']);
        config(['queue.connections.database.connection' => 'sqlite']);
        
        // Purge connections so Laravel reconnects with the forced config
        \Illuminate\Support\Facades\DB::purge('sqlite');
        \Illuminate\Support\Facades\DB::purge('mysql');
        \Illuminate\Support\Facades\DB::purge('nativephp');

        // Always open the main window first so the user sees the application immediately
        Window::open()
            ->route('desktop-welcome')
            ->title('SomaXpert')
            ->width(1280)
            ->height(900)
            ->minWidth(1024)
            ->minHeight(768)
            ->rememberState();

        try {
            Artisan::call('migrate', [
                '--database' => 'sqlite',
                '--path' => 'database/migrations',
                '--force' => true,
            ]);
            \Illuminate\Support\Facades\Log::info("Migration Output: " . Artisan::output());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Migration Notice: " . $e->getMessage());
        }
    }

    /**
     * Return an array of php.ini directives to be set.
     */
    public function phpIni(): array
    {
        return [
            'curl.cainfo' => base_path('vendor/nativephp/php-bin/cacert.pem'),
            'openssl.cafile' => base_path('vendor/nativephp/php-bin/cacert.pem'),
            'max_execution_time' => '120',
        ];
    }
}