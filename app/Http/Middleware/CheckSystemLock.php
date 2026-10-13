<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSystemLock
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isNative = env('NATIVEPHP_RUNNING', false) 
            || isset($_SERVER['NATIVEPHP_RUNNING']) 
            || getenv('NATIVEPHP_RUNNING') 
            || (function_exists('config') && config('nativephp-internal.running'));

        if ($isNative) {
            if (config('database.default') !== 'sqlite') {
                $dbPath = config('database.connections.sqlite.database');
                config(['database.connections.nativephp.database' => $dbPath]);
                config(['database.default' => 'sqlite']);
                config(['session.driver' => 'file']);
                \Illuminate\Support\Facades\DB::purge('nativephp');
                \Illuminate\Support\Facades\DB::purge('sqlite');
                \Illuminate\Support\Facades\DB::purge('mysql');
            }
        }

        if (\App\Services\LedgerVerificationService::isSystemLocked()) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'System is locked due to detected tampering.',
                    'reason' => \App\Services\LedgerVerificationService::getLockReason(),
                ], 403);
            }
            abort(403, 'System Locked: ' . \App\Services\LedgerVerificationService::getLockReason());
        }

        return $next($request);
    }
}
