<?php

namespace App\Http\Controllers;

use App\Support\DesktopRuntime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DesktopSyncStatusController extends Controller
{
    public function trigger(): RedirectResponse
    {
        if (!DesktopRuntime::isDesktopRequest()) {
            return back()->with('info', 'Cloud sync is only required on the desktop application.');
        }

        try {
            DesktopRuntime::spawnBackgroundSync();

            return back()->with('success', 'Synchronization cycle started in background.');
        } catch (\Throwable $e) {
            Cache::forget('is_syncing');

            return back()->with('error', 'Failed to trigger sync: ' . $e->getMessage());
        }
    }

    public function status(): JsonResponse
    {
        $file = storage_path('last_sync_time.txt');
        $lastSync = file_exists($file) ? trim((string) @file_get_contents($file)) : null;

        $progressFile = storage_path('sync_progress.json');
        $progress = null;
        $progressAgeSeconds = null;

        if (file_exists($progressFile)) {
            $progress = json_decode((string) @file_get_contents($progressFile), true) ?: null;
            if (is_array($progress) && !empty($progress['updated_at'])) {
                try {
                    // Carbon 3 diffInSeconds is signed: $past->diffInSeconds(now(), false) is positive for past timestamps.
                    $progressAgeSeconds = Carbon::parse($progress['updated_at'])->diffInSeconds(now(), false);
                    // Drop stale progress older than 2 hours
                    if ($progressAgeSeconds > 7200) {
                        $progress = null;
                        $progressAgeSeconds = null;
                    }
                } catch (\Throwable $e) {
                    // keep as-is
                }
            }
        }
        if (!$progress) {
            $progress = Cache::get('sync_progress');
            if (is_array($progress) && !empty($progress['updated_at'])) {
                try {
                    $progressAgeSeconds = Carbon::parse($progress['updated_at'])->diffInSeconds(now(), false);
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        $isSyncing = (bool) Cache::get('is_syncing', false);

        // Safety net: if is_syncing stayed true after a crashed worker (> 10 min without any progress update), clear it.
        if ($isSyncing && $progressAgeSeconds !== null && $progressAgeSeconds > 600) {
            Cache::forget('is_syncing');
            $isSyncing = false;
        }

        // Startup grace window: when LoginRequest or /sync/trigger just spawned `sync:run`,
        // PHP on Windows takes 2–5 seconds to boot Laravel and acquire sync.lock.
        // Treat ONLY a fresh unfinished `phase=starting` marker (0..20s old) as actively syncing.
        if (
            !$isSyncing
            && is_array($progress)
            && ($progress['phase'] ?? null) === 'starting'
            && empty($progress['finished_at'])
            && $progressAgeSeconds !== null
            && $progressAgeSeconds >= 0
            && $progressAgeSeconds <= 20
        ) {
            $isSyncing = true;
        }

        return response()->json([
            'is_syncing' => $isSyncing,
            'last_sync_time' => $lastSync,
            'progress' => $progress,
        ]);
    }
}
