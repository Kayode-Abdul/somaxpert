<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SyncLoadTestController extends Controller
{
    protected function authorizeSyncTest(Request $request): void
    {
        if (!config('services.sync_test.enabled', false)) {
            abort(404);
        }

        $secretKey = (string) config('services.sync_test.key', '');
        $minLen = app()->environment('production') ? 32 : 16;
        if ($secretKey === '' || strlen($secretKey) < $minLen) {
            abort(403, "SYNC_TEST_KEY must be set to a strong secret ({$minLen}+ chars).");
        }
        if (!hash_equals($secretKey, (string) $request->query('key', ''))) {
            abort(403, 'Unauthorized.');
        }
        if (!(auth()->check() && auth()->user()->is_super_admin)) {
            abort(403, 'Unauthorized. Super admin session required.');
        }
    }

    public function seed(Request $request): JsonResponse
    {
        $this->authorizeSyncTest($request);

        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $count = min(intval($request->query('count', 20000)), 65000);
        $labId = $request->query('lab_id');
        $lab = $labId
            ? DB::table('labs')->where('id', $labId)->first()
            : DB::table('labs')->first();

        if (!$lab) {
            return response()->json(['status' => 'error', 'message' => 'No lab found in database.'], 404);
        }

        $now = now();
        $batch = [];
        $totalInserted = 0;

        for ($i = 1; $i <= $count; $i++) {
            $batch[] = [
                'sync_id' => Str::uuid()->toString(),
                'lab_id' => $lab->id,
                'first_name' => 'FakeUser',
                'last_name' => "Test_{$i}",
                'phone' => '0800000' . str_pad((string) ($i % 10000), 4, '0', STR_PAD_LEFT),
                'sex' => 'Male',
                'date_of_birth' => '1990-01-01',
                'is_synced' => false,
                'last_modified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) === 1000) {
                DB::table('patients')->insert($batch);
                $totalInserted += count($batch);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            DB::table('patients')->insert($batch);
            $totalInserted += count($batch);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Successfully seeded {$totalInserted} dummy patients into the database.",
            'total_inserted' => $totalInserted,
            'lab_id' => $lab->id,
        ]);
    }

    public function flush(Request $request): JsonResponse
    {
        $this->authorizeSyncTest($request);

        set_time_limit(300);
        $mode = $request->query('mode', 'hard');

        if ($mode === 'soft') {
            $updated = DB::table('patients')
                ->where('first_name', 'FakeUser')
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => now(),
                    'last_modified_at' => now(),
                    'is_synced' => false,
                ]);

            return response()->json([
                'status' => 'success',
                'mode' => 'soft',
                'message' => "Soft-deleted {$updated} dummy records.",
                'affected_rows' => $updated,
            ]);
        }

        $deleted = 0;
        do {
            $batch = DB::table('patients')
                ->where('first_name', 'FakeUser')
                ->limit(5000)
                ->pluck('id');

            if ($batch->isEmpty()) {
                break;
            }

            DB::table('patients')->whereIn('id', $batch)->delete();
            $deleted += $batch->count();
        } while ($batch->count() > 0);

        return response()->json([
            'status' => 'success',
            'mode' => 'hard',
            'message' => "Successfully purged {$deleted} dummy patient records from the database.",
            'deleted_count' => $deleted,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $this->authorizeSyncTest($request);

        $dummyCount = DB::table('patients')->where('first_name', 'FakeUser')->count();
        $activeDummyCount = DB::table('patients')->where('first_name', 'FakeUser')->whereNull('deleted_at')->count();
        $totalPatients = DB::table('patients')->count();

        return response()->json([
            'status' => 'success',
            'dummy_patients_total' => $dummyCount,
            'dummy_patients_active' => $activeDummyCount,
            'dummy_patients_soft_deleted' => $dummyCount - $activeDummyCount,
            'total_patients_in_db' => $totalPatients,
            'real_patients_estimate' => $totalPatients - $dummyCount,
        ]);
    }
}

