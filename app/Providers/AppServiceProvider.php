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
            // Never let a stray public/hot (left by `npm run dev`) point the desktop app at the
            // Vite dev server on 127.0.0.1:5173 – always use the built manifest instead.
            Vite::useHotFile(storage_path('framework/vite.hot.never'));

            // Prefer verifying TLS; allow opt-out for self-signed lab servers only.
            \Illuminate\Support\Facades\Http::globalOptions([
                'verify' => (bool) config('services.sync_ssl_verify', true),
            ]);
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
                    // SECURITY: Do NOT auto-re-sign labs.license_signature here — doing so would
                    // allow local SQLite edits to labs.expires_at to self-sign on boot.
                }
            } catch (\Throwable $e) {
                // Ignore during pre-migration startup
            }
        }

        // Desktop runtime runs locally on 127.0.0.1 and must never be rate-limited;
        // on the multi-tenant cloud server, DesktopRuntime::isDesktop() is always false.
        $runningNative = \App\Support\DesktopRuntime::isDesktop();

        RateLimiter::for('api', function (Request $request) use ($runningNative) {
            // If running as a Desktop App, NO rate limits!
            if ($runningNative) {
                return Limit::none();
            }

            // Live Cloud Server: generic JSON API, per user (or IP when anonymous)
            return Limit::perMinute(config('services.rate_limits.api', 120))
                ->by('api:' . ($request->user()?->id ?: $request->ip()));
        });

        // Desktop sync engine (push/pull/media). Keyed per Sanctum token so several
        // desktops logged in with the same account don't share (and exhaust) one bucket.
        RateLimiter::for('sync', function (Request $request) use ($runningNative) {
            if ($runningNative) {
                return Limit::none();
            }
            $user = $request->user();
            $tokenId = $user && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken()?->id : null;
            $key = $tokenId ? "token:{$tokenId}" : ($user ? "user:{$user->id}" : 'ip:' . $request->ip());

            return Limit::perMinute(config('services.rate_limits.sync', 600))->by('sync:' . $key);
        });

        // Unauthenticated credential / license endpoints: brute-force protection.
        RateLimiter::for('sync-auth', function (Request $request) use ($runningNative) {
            if ($runningNative) {
                return Limit::none();
            }
            $perMinute = config('services.rate_limits.sync_auth', 10);
            $identity = strtolower((string) ($request->input('email') ?: $request->input('access_key') ?: ''));

            return [
                Limit::perMinute($perMinute)->by('sync-auth:' . $request->ip() . '|' . $identity),
                Limit::perMinute($perMinute * 5)->by('sync-auth-ip:' . $request->ip()),
            ];
        });

        // Web login: IP-wide bucket in addition to LoginRequest's email|IP limiter.
        RateLimiter::for('login', function (Request $request) use ($runningNative) {
            if ($runningNative) {
                return Limit::none();
            }

            return [
                Limit::perMinute(config('services.rate_limits.login', 10))->by('login-ip:' . $request->ip()),
                Limit::perMinute(5)->by('login-email:' . $request->ip() . '|' . strtolower((string) $request->input('email', ''))),
            ];
        });

        // OTP send/verify: stop mail flooding and 6-digit brute force.
        RateLimiter::for('otp', function (Request $request) use ($runningNative) {
            if ($runningNative) {
                return Limit::none();
            }
            $userId = $request->user()?->id ?: 'guest';

            return [
                Limit::perMinute(config('services.rate_limits.otp', 5))->by('otp-user:' . $userId),
                Limit::perMinute(20)->by('otp-ip:' . $request->ip()),
            ];
        });

        // Registration, key checks, password reset, subscription activate.
        RateLimiter::for('auth-sensitive', function (Request $request) use ($runningNative) {
            if ($runningNative) {
                return Limit::none();
            }

            return Limit::perMinute(config('services.rate_limits.auth_sensitive', 10))
                ->by('auth-sensitive:' . $request->ip());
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
