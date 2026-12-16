<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Models\AccessKey;
use Illuminate\Http\Request;
use Carbon\Carbon;

use Inertia\Inertia;

class SubscriptionController extends Controller
{
    /**
     * Display the subscription status page.
     */
    public function show()
    {
        return Inertia::render('Lab/Subscription', [
            'lab' => auth()->user()?->lab ?? \App\Models\Lab::first(),
        ]);
    }

    /**
     * Activate an access key for the current user's lab.
     */
    public function activate(Request $request)
    {
        $request->validate([
            'access_key' => 'required|string',
        ]);

        $lab = auth()->user()?->lab ?? \App\Models\Lab::first();

        if (!$lab) {
            return redirect()->back()->withErrors(['error' => 'You are not associated with any laboratory.']);
        }

        // If running as Desktop App (NativePHP), we MUST verify the key with the live server.
        if (\App\Support\DesktopRuntime::isDesktop()) {
            $syncUrl = \App\Support\DesktopRuntime::resolveSyncUrl($lab);
            
            try {
                $caBundle = \App\Support\DesktopRuntime::caBundlePath();
                $verifySsl = config('services.sync_ssl_verify', true);
                $http = \Illuminate\Support\Facades\Http::timeout(30)->withOptions([
                    'verify' => $verifySsl ? ($caBundle ?: true) : false,
                ]);

                $response = $http->post("{$syncUrl}/activate", [
                    'access_key' => $request->access_key,
                    'lab_sync_id' => $lab->sync_id,
                ]);

                if ($response->successful() && $response->json('status') === 'success') {
                    $newExpiry = Carbon::parse($response->json('new_expires_at'));
                    $cloudSig = $response->json('license_signature');
                    
                    // Secure the local SQLite database with cloud Ed25519 signature (or fallback HMAC)
                    $lab->update([
                        'expires_at' => $newExpiry,
                        'is_active' => true,
                    ]);
                    $lab->update([
                        'license_signature' => (is_string($cloudSig) && trim($cloudSig) !== '')
                            ? trim($cloudSig)
                            : $lab->generateLicenseSignature(),
                    ]);

                    return redirect()->back()->with('success', "Subscription extended by " . $response->json('duration_days') . " days. New expiry: " . $newExpiry->format('Y-m-d'));
                }

                return redirect()->back()->withErrors(['access_key' => $response->json('message') ?? 'Invalid or already activated access key on the live server.']);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Cloud Activation Failed: " . $e->getMessage());
                return redirect()->back()->withErrors(['access_key' => 'Could not connect to the live server to verify the key. Please check your internet connection.']);
            }
        }

        // ---------------------------------------------------------
        // Standard Web Server Activation (Local Database Check)
        // ---------------------------------------------------------
        $key = AccessKey::where('key', $request->access_key)
            ->where('is_activated', false)
            ->first();

        if (!$key) {
            return redirect()->back()->withErrors(['access_key' => 'Invalid or already activated access key.']);
        }

        // Calculate new expiry date
        $currentExpiry = $lab->expires_at && $lab->expires_at->isFuture()
            ? $lab->expires_at
            : now();

        $newExpiry = $currentExpiry->addDays($key->duration_days);

        // Update Lab
        $lab->update([
            'expires_at' => $newExpiry,
            'is_active' => true,
        ]);

        // Mark Key as activated
        $key->update([
            'lab_id' => $lab->id,
            'is_activated' => true,
            'activated_at' => now(),
            'expires_at' => $newExpiry,
        ]);

        return redirect()->back()->with('success', "Subscription extended by {$key->duration_days} days. New expiry: " . $newExpiry->format('Y-m-d'));
    }
}
