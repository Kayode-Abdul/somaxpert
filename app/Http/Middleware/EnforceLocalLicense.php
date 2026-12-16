<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceLocalLicense
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Local single-tenant license & clock-rollback enforcement is strictly for the offline desktop app.
        // The multi-tenant shared-host cloud server enforces per-lab subscriptions in LabSubscriptionMiddleware.
        if (!\App\Support\DesktopRuntime::isDesktop()) {
            return $next($request);
        }

        // Don't run this check if the system is already locked by the other middleware
        if (\App\Services\LedgerVerificationService::isSystemLocked()) {
            return $next($request);
        }

        // Fast-path: Skip license enforcement for guest, welcome, and auth routes
        if ($request->is('desktop-welcome', 'login', 'register*', 'onboarding*', 'clear-cache')) {
            return $next($request);
        }

        try {
            $lab = \App\Models\Lab::first(); // Assuming a single lab configuration per offline instance
        } catch (\Exception $e) {
            // If the table doesn't exist yet (fresh install) or DB is inaccessible, allow the request to proceed so migrations can run.
            return $next($request);
        }
        
        if ($lab && $lab->expires_at) {
            $now = \Carbon\Carbon::now();
            $expiresAt = \Carbon\Carbon::parse($lab->expires_at);
            
            if ($now->greaterThan($expiresAt)) {
                if ($request->wantsJson()) {
                    return response()->json(['message' => 'Your offline license has expired. Please sync with the live server or renew your subscription.'], 403);
                }
                abort(403, 'Offline License Expired.');
            }
            
            // Check for clock rollback using LedgerEntry
            $lastEntry = \App\Models\LedgerEntry::latest('id')->first();
            if ($lastEntry && $now->lessThan($lastEntry->created_at)) {
                $service = new \App\Services\LedgerVerificationService();
                $service->lockSystem('Clock rollback detected! Current time is older than the last recorded ledger entry.');
                abort(403, 'System Locked due to clock anomaly.');
            }
        }

        return $next($request);
    }
}
