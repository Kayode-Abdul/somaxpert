<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiting\Limit;
use App\Models\User;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $isNative = env('NATIVEPHP_RUNNING', false) 
            || isset($_SERVER['NATIVEPHP_RUNNING']) 
            || getenv('NATIVEPHP_RUNNING') 
            || (function_exists('config') && config('nativephp-internal.running'));

        if ($isNative) {
            // Force app.debug to false so NativePHP doesn't try to create development nativephp.sqlite
            config(['app.debug' => false]);
            // Force the SQLite database path
            $dbPath = config('database.connections.sqlite.database');
            config(['database.connections.nativephp.database' => $dbPath]);
            config(['database.default' => 'sqlite']);
            config(['session.driver' => 'file']);
            config(['queue.default' => 'sync']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
        Vite::createAssetPathsUsing(fn ($path) => '/' . ltrim($path, '/'));

        $isNative = env('NATIVEPHP_RUNNING', false) 
            || isset($_SERVER['NATIVEPHP_RUNNING']) 
            || getenv('NATIVEPHP_RUNNING') 
            || (function_exists('config') && config('nativephp-internal.running'));

        if ($isNative) {
            \Illuminate\Support\Facades\Http::globalOptions(['verify' => false]);
            $dbPath = config('database.connections.sqlite.database');
            config(['database.connections.nativephp.database' => $dbPath]);
            config(['database.default' => 'sqlite']);
            config(['session.driver' => 'file']);
            config(['queue.default' => 'sync']);
            \Illuminate\Support\Facades\DB::purge('nativephp');
            \Illuminate\Support\Facades\DB::purge('sqlite');
            \Illuminate\Support\Facades\DB::purge('mysql');

            // Self-healing: Reconcile single-tenant desktop lab ID if there's any mismatch between labs and users
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('labs') && \Illuminate\Support\Facades\Schema::hasTable('users')) {
                    $firstLab = \Illuminate\Support\Facades\DB::table('labs')->first();
                    $userWithLab = \Illuminate\Support\Facades\DB::table('users')->whereNotNull('lab_id')->first();

                    if ($firstLab && $userWithLab && $firstLab->id !== $userWithLab->lab_id) {
                        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
                        \Illuminate\Support\Facades\DB::table('labs')
                            ->where('id', $firstLab->id)
                            ->update(['id' => $userWithLab->lab_id]);
                        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
                    } elseif ($firstLab && !$userWithLab) {
                        \Illuminate\Support\Facades\DB::table('users')
                            ->whereNull('lab_id')
                            ->update(['lab_id' => $firstLab->id]);
                    }

                    // Auto-sign the local lab record if active and unexpired
                    $activeLab = \App\Models\Lab::first();
                    if ($activeLab && $activeLab->is_active && (!$activeLab->expires_at || !$activeLab->expires_at->isPast())) {
                        if (empty($activeLab->license_signature) || !$activeLab->isSignatureValid()) {
                            $sig = $activeLab->generateLicenseSignature();
                            \Illuminate\Support\Facades\DB::table('labs')
                                ->where('id', $activeLab->id)
                                ->update(['license_signature' => $sig]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignore during pre-migration startup
            }
        }

        RateLimiter::for('api', function (Request $request) {
            // If running as a Desktop App, NO rate limits!
            if (env('NATIVEPHP_RUNNING', false)) {
                return Limit::none();
            }
            
            // If running on the Live Cloud Server, limit to 60 requests per minute
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        Gate::before(function ($user, $ability) {
            if ($user->is_super_admin) {
                return true;
            }
            if (method_exists($user, 'hasPermission') && $user->hasPermission($ability)) {
                return true;
            }
        });

        Gate::define('access-super-admin', function ($user) {
            return (bool) $user->is_super_admin;
        });
    }
}
