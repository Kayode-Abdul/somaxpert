<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\SyncSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SyncController extends Controller
{
    public static $foreignKeyMap = SyncSchema::FOREIGN_KEY_MAP;

    /**
     * Attach parent sync_ids to records as _fk_* metadata so relationships
     * can be translated accurately across different database instances.
     */
    protected function attachForeignSyncIds(string $tableName, array &$records): void
    {
        $fkDefs = self::$foreignKeyMap[$tableName] ?? [];
        if (empty($fkDefs) || empty($records)) {
            return;
        }

        foreach ($fkDefs as $fkColumn => $parentTable) {
            $ids = [];
            foreach ($records as $r) {
                $val = is_object($r) ? ($r->{$fkColumn} ?? null) : ($r[$fkColumn] ?? null);
                if (!empty($val)) {
                    $ids[$val] = true;
                }
            }
            if (empty($ids)) {
                continue;
            }

            $idToSyncId = DB::table($parentTable)
                ->whereIn('id', array_keys($ids))
                ->pluck('sync_id', 'id')
                ->toArray();

            $metaKey = '_fk_' . $fkColumn;
            foreach ($records as &$record) {
                $val = is_object($record) ? ($record->{$fkColumn} ?? null) : ($record[$fkColumn] ?? null);
                if (!empty($val) && isset($idToSyncId[$val])) {
                    if (is_object($record)) {
                        $record->{$metaKey} = $idToSyncId[$val];
                    } else {
                        $record[$metaKey] = $idToSyncId[$val];
                    }
                }
            }
            unset($record);
        }
    }

    /**
     * Per-request memo of parentTable => [sync_id => local id], filled in bulk.
     */
    protected array $fkCache = [];

    /**
     * Bulk-load parent ids for every _fk_* reference in a batch (1 query per FK column
     * instead of 1 query per record per FK column).
     */
    protected function prefetchForeignKeys(string $tableName, array $records): void
    {
        foreach (self::$foreignKeyMap[$tableName] ?? [] as $fkColumn => $parentTable) {
            $metaKey = '_fk_' . $fkColumn;
            $syncIds = [];
            foreach ($records as $r) {
                $r = (array) $r;
                if (!empty($r[$metaKey]) && !isset($this->fkCache[$parentTable][$r[$metaKey]])) {
                    $syncIds[$r[$metaKey]] = true;
                }
            }
            foreach (array_chunk(array_keys($syncIds), 1000) as $chunk) {
                $map = DB::table($parentTable)->whereIn('sync_id', $chunk)->pluck('id', 'sync_id')->toArray();
                foreach ($chunk as $sid) {
                    $this->fkCache[$parentTable][$sid] = $map[$sid] ?? null;
                }
            }
        }
    }

    /**
     * Resolve _fk_* metadata keys to local primary keys using the parent sync_id.
     */
    protected function resolveForeignKeys(string $tableName, array &$recordData, array &$batchInsertedIds = []): void
    {
        $fkDefs = self::$foreignKeyMap[$tableName] ?? [];
        if (empty($fkDefs)) {
            return;
        }

        foreach ($fkDefs as $fkColumn => $parentTable) {
            $metaKey = '_fk_' . $fkColumn;
            $resolvedId = null;

            if (!empty($recordData[$metaKey])) {
                $parentSyncId = $recordData[$metaKey];
                if (array_key_exists($parentSyncId, $this->fkCache[$parentTable] ?? []) && $this->fkCache[$parentTable][$parentSyncId] !== null) {
                    $resolvedId = $this->fkCache[$parentTable][$parentSyncId];
                } else {
                    // Parent may have been inserted earlier in this same request
                    $resolvedId = DB::table($parentTable)->where('sync_id', $parentSyncId)->value('id');
                    $this->fkCache[$parentTable][$parentSyncId] = $resolvedId;
                }
            }

            // Fallback: check if the client ID was mapped in the current batch
            if ($resolvedId === null && !empty($recordData[$fkColumn]) && isset($batchInsertedIds[$parentTable][$recordData[$fkColumn]])) {
                $resolvedId = $batchInsertedIds[$parentTable][$recordData[$fkColumn]];
            }

            if ($resolvedId !== null) {
                $recordData[$fkColumn] = $resolvedId;
            }

            unset($recordData[$metaKey]);
        }
    }

    /**
     * Handle the Push Request from the Offline Desktop App.
     * The offline app sends a payload of all locally created/updated records.
     */
    public function push(Request $request)
    {
        $user = $request->user();
        $labId = $user ? $user->lab_id : null;

        if (!$labId) {
            return response()->json(['message' => 'Unauthorized: No laboratory associated with this account.', 'status' => 'error'], 403);
        }

        $payload = $request->input('sync_data', []);

        // Return early if nothing to sync
        if (empty($payload)) {
            return response()->json(['message' => 'No data provided', 'status' => 'success']);
        }

        DB::beginTransaction();

        try {
            $syncResults = [];
            $batchInsertedIds = [];

            // Enforce topological order so parent tables are inserted before children
            $orderedPayload = [];
            foreach ($this->getAllowedSyncTables() as $table) {
                if (isset($payload[$table]) && Schema::hasTable($table)) {
                    $orderedPayload[$table] = $payload[$table];
                }
            }

            $canManageStaff = $user->isAdmin() || $user->hasPermission('staff.manage');
            $reassignedOrders = []; // old_order_number => new_order_number

            foreach ($orderedPayload as $tableName => &$records) {
                // If syncing test_orders, detect if another offline POS or user already used this order_number
                if ($tableName === 'test_orders') {
                    $this->detectAndResolveOrderCollisions($labId, $records, $orderedPayload, $reassignedOrders);
                }

                $tableResults = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
                $validColumns = \Illuminate\Support\Facades\Schema::getColumnListing($tableName);

                // Bulk prefetch: parents for FK translation + existing rows by sync_id
                $this->prefetchForeignKeys($tableName, $records);
                $incomingSyncIds = [];
                foreach ($records as $r) {
                    $r = (array) $r;
                    if (!empty($r['sync_id'])) {
                        $incomingSyncIds[] = $r['sync_id'];
                    }
                }
                $existingBySyncId = [];
                foreach (array_chunk(array_unique($incomingSyncIds), 1000) as $chunk) {
                    foreach (DB::table($tableName)->whereIn('sync_id', $chunk)->get() as $row) {
                        $existingBySyncId[$row->sync_id] = $row;
                    }
                }

                foreach ($records as $rawRecordData) {
                    $recordData = (array)$rawRecordData;
                    if (empty($recordData['sync_id'])) {
                        $tableResults['skipped']++;
                        continue;
                    }

                    $clientLocalId = $recordData['id'] ?? null;

                    // Dynamically resolve foreign keys to Server primary IDs using sync_ids
                    $this->resolveForeignKeys($tableName, $recordData, $batchInsertedIds);

                    // Look for existing record on live server via sync_id (prefetched)
                    $existingRecord = $existingBySyncId[$recordData['sync_id']] ?? null;

                    unset($recordData['id']); // Never overwrite the auto-increment ID on the live server
                    $recordData['is_synced'] = true;

                    // SECURITY: Strip sensitive fields that the client shouldn't modify
                    if ($tableName === 'users') {
                        unset($recordData['is_super_admin']);
                        if (!$canManageStaff) {
                            // Non-admin sync tokens cannot create/edit other staff or escalate privileges.
                            if (!$existingRecord || (int) $existingRecord->id !== (int) $user->id) {
                                $tableResults['skipped']++;
                                continue;
                            }
                            unset($recordData['role'], $recordData['permissions'], $recordData['is_active'], $recordData['password']);
                        }
                    }
                    if ($tableName === 'roles' && !$canManageStaff) {
                        $tableResults['skipped']++;
                        continue;
                    }
                    if ($tableName === 'labs') {
                        unset($recordData['expires_at'], $recordData['license_signature'], $recordData['is_active'], $recordData['subscription_status']);
                    }
                    
                    // SECURITY: Force lab_id isolation
                    if ($tableName !== 'labs') {
                        $recordData['lab_id'] = $labId;
                    }

                    // Keep only valid columns for this table to prevent unknown column errors
                    $cleanRecordData = \Illuminate\Support\Arr::only($recordData, $validColumns);

                    // Cast arrays/objects to JSON strings for Query Builder
                    foreach ($cleanRecordData as $key => $value) {
                        if (is_array($value) || is_object($value)) {
                            $cleanRecordData[$key] = json_encode($value);
                        }
                    }

                    if (!$existingRecord) {
                        if ($tableName === 'labs' && ($cleanRecordData['sync_id'] ?? null) !== \App\Models\Lab::find($labId)?->sync_id) {
                            $tableResults['skipped']++;
                            continue;
                        }

                        $newServerId = DB::table($tableName)->insertGetId($cleanRecordData);
                        $existingBySyncId[$cleanRecordData['sync_id']] = (object) array_merge($cleanRecordData, ['id' => $newServerId]);
                        $this->fkCache[$tableName][$cleanRecordData['sync_id']] = $newServerId;
                        if ($clientLocalId) {
                            $batchInsertedIds[$tableName][$clientLocalId] = $newServerId;
                        }
                        $tableResults['inserted']++;
                    }
                    else {
                        if ($clientLocalId) {
                            $batchInsertedIds[$tableName][$clientLocalId] = $existingRecord->id;
                        }

                        // SECURITY: Verify existing record belongs to this lab before updating
                        if ($tableName === 'labs' && $existingRecord->id != $labId) {
                            $tableResults['skipped']++;
                            continue;
                        } elseif ($tableName !== 'labs' && isset($existingRecord->lab_id) && $existingRecord->lab_id != $labId) {
                            $tableResults['skipped']++;
                            continue;
                        }

                        $clientTime = strtotime($cleanRecordData['last_modified_at'] ?? 'now');
                        $serverTime = strtotime($existingRecord->last_modified_at ?? 'now');

                        if ($clientTime > $serverTime) {
                            DB::table($tableName)->where('sync_id', $cleanRecordData['sync_id'])->update($cleanRecordData);
                            $tableResults['updated']++;
                        }
                        else {
                            // Self-healing: if foreign keys (e.g. patient_id or test_order_id) are different or broken, heal them
                            $healUpdates = [];
                            foreach (self::$foreignKeyMap[$tableName] ?? [] as $fkColumn => $parentTable) {
                                if (isset($cleanRecordData[$fkColumn]) && $cleanRecordData[$fkColumn] != ($existingRecord->{$fkColumn} ?? null)) {
                                    $healUpdates[$fkColumn] = $cleanRecordData[$fkColumn];
                                }
                            }
                            if (!empty($healUpdates)) {
                                DB::table($tableName)->where('sync_id', $cleanRecordData['sync_id'])->update($healUpdates);
                                $tableResults['updated']++;
                            } else {
                                $tableResults['skipped']++;
                            }
                        }
                    }
                }

                $syncResults[$tableName] = $tableResults;
            }
            unset($records);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Sync push processed successfully.',
                'reassigned_orders' => $reassignedOrders,
                'results' => $syncResults
            ]);

        }
        catch (\Exception $e) {
            DB::rollBack();
            Log::error('Offline Sync Push Failed: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);

            $body = [
                'status' => 'error',
                'message' => 'An error occurred processing the sync data.',
            ];
            if (config('app.debug')) {
                $body['error'] = $e->getMessage();
            }

            return response()->json($body, 500);
        }
    }

    /**
     * Handle the Pull Request from the Offline Desktop App.
     * The offline app requests any records updated since its last sync time.
     */
    public function pull(Request $request)
    {
        // Shared hosting: finish one page before PHP / proxy timeouts (typically 30–120s).
        $httpTimeout = max(15, min(300, (int) config('services.sync_http_timeout', 60)));
        @set_time_limit(max(60, $httpTimeout + 30));
        @ini_set('memory_limit', '256M');

        $user = $request->user();
        $labId = $user ? $user->lab_id : null;

        if (!$labId) {
            return response()->json(['message' => 'Unauthorized: No laboratory associated with this account.', 'status' => 'error'], 403);
        }

        $lastSyncTime = $request->input('last_sync_time', '2000-01-01 00:00:00');
        $table = $request->input('table');
        $page = (int) $request->input('page', 1);
        // Cap pages using SYNC_BATCH_SIZE so shared-host operators can throttle sync
        // page sizes from .env without rebuilding desktop clients (clamped 50..1000).
        $maxBatch = max(50, min(1000, (int) config('services.sync_batch_size', 500)));
        $defaultLimit = min(250, $maxBatch);
        $limit = min(max((int) $request->input('limit', $defaultLimit), 1), $maxBatch);
        // Keyset cursor (preferred): resume strictly after (cursor_time, cursor_id).
        $cursorTime = $request->input('cursor_time');
        $cursorId = $request->input('cursor_id');
        
        $pullData = [];
        $hasMore = false;
        $nextCursor = null;

        if ($table) {
            // Explicit table requested: never fall through to an unpaginated multi-table dump
            // when a desktop requests a newer optional table not yet present or migrated here.
            if (in_array($table, $this->getAllowedSyncTables(), true)
                && Schema::hasTable($table)
                && Schema::hasColumn($table, 'last_modified_at')
            ) {
                $query = DB::table($table)->where('last_modified_at', '>', $lastSyncTime);
                if ($table === 'labs') {
                    $query->where('id', $labId);
                } else {
                    $query->where('lab_id', $labId);
                }

                if ($cursorTime !== null && $cursorId !== null) {
                    // Keyset pagination: O(log n) per page, no COUNT(*), and stable even
                    // when rows are modified while a long pull is in progress.
                    $query->where(function ($q) use ($cursorTime, $cursorId) {
                        $q->where('last_modified_at', '>', $cursorTime)
                          ->orWhere(function ($q2) use ($cursorTime, $cursorId) {
                              $q2->where('last_modified_at', '=', $cursorTime)->where('id', '>', (int) $cursorId);
                          });
                    });
                    $rows = $query->orderBy('last_modified_at')->orderBy('id')->limit($limit + 1)->get();
                } else {
                    // Legacy offset mode (older desktop builds) – no COUNT(*) query.
                    $rows = $query->orderBy('last_modified_at')->orderBy('id')
                        ->offset(($page - 1) * $limit)->limit($limit + 1)->get();
                }

                $hasMore = $rows->count() > $limit;
                $rows = $rows->take($limit);
                $records = $rows->map(fn($r) => (array)$r)->values()->toArray();

                if (!empty($records)) {
                    $last = end($records);
                    $nextCursor = ['time' => $last['last_modified_at'], 'id' => $last['id']];
                    if ($table === 'labs') {
                        $labModel = \App\Models\Lab::find($labId);
                        $cloudSig = $labModel ? \App\Support\LicenseSigner::signCloudEd25519($labModel) : null;
                        if ($cloudSig !== null) {
                            foreach ($records as &$rec) {
                                $rec['license_signature'] = $cloudSig;
                            }
                            unset($rec);
                        }
                    }
                    $this->attachForeignSyncIds($table, $records);
                    $pullData[$table] = $records;
                }
            }
        } else {
            foreach ($this->getAllowedSyncTables() as $tableName) {
                if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'last_modified_at')) {
                    continue;
                }
                $query = DB::table($tableName)->where('last_modified_at', '>', $lastSyncTime);
                
                // SECURITY: Only pull records for this specific lab
                if ($tableName === 'labs') {
                    $query->where('id', $labId);
                } else {
                    $query->where('lab_id', $labId);
                }
                
                // Capped per table so large labs can't exhaust server memory.
                $records = $query->orderBy('last_modified_at')->orderBy('id')
                    ->limit($limit + 1)->get()->map(fn($r) => (array)$r)->toArray();
                if (count($records) > $limit) {
                    array_pop($records);
                    $hasMore = true;
                }

                if (!empty($records)) {
                    $this->attachForeignSyncIds($tableName, $records);
                    $pullData[$tableName] = $records;
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'server_time' => now()->toDateTimeString(),
            'sync_data' => $pullData,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
            'limit' => $limit,
        ]);
    }

    /**
     * Handle Cloud Login for new desktop installations.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'lab_sync_id' => 'nullable|string',
        ]);

        // Emails are unique per lab — several user rows may share an address.
        $candidates = \App\Models\User::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(email) = ?', [strtolower($credentials['email'])])
            ->where('is_active', true)
            ->get();

        $user = null;
        foreach ($candidates as $candidate) {
            if (!\Illuminate\Support\Facades\Hash::check($credentials['password'], $candidate->password)) {
                continue;
            }
            $user = $candidate;
            break;
        }

        if ($user && !empty($credentials['lab_sync_id'])) {
            $preferred = $candidates->first(function ($candidate) use ($credentials) {
                if (!\Illuminate\Support\Facades\Hash::check($credentials['password'], $candidate->password)) {
                    return false;
                }
                $lab = $candidate->lab ?: \App\Models\Lab::find($candidate->lab_id);

                return $lab && $lab->sync_id === $credentials['lab_sync_id'];
            });
            if ($preferred) {
                $user = $preferred;
            }
        }

        if ($user) {
            $lab = $user->lab ?: \App\Models\Lab::find($user->lab_id);
            $labPayload = $lab ? $lab->toArray() : null;
            if ($lab && is_array($labPayload)) {
                $cloudSig = \App\Support\LicenseSigner::signCloudEd25519($lab);
                if ($cloudSig !== null) {
                    $labPayload['license_signature'] = $cloudSig;
                }
            }

            // Never expose password hashes. Desktop clients re-hash the plaintext
            // password they already collected during local provisioning.
            return response()->json([
                'status' => 'success',
                'user' => $user->makeHidden(['password', 'remember_token'])->toArray(),
                'lab' => $labPayload,
                'token' => $user->createToken('desktop-sync')->plainTextToken,
                'message' => 'Authentication successful'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid credentials'
        ], 401);
    }

    /**
     * Handle Cloud License Activation for Desktop instances.
     */
    public function activate(Request $request)
    {
        $request->validate([
            'access_key' => 'required|string',
            'lab_sync_id' => 'required|string',
        ]);

        return DB::transaction(function () use ($request) {
            $key = \App\Models\AccessKey::where('key', $request->access_key)
                ->where('is_activated', false)
                ->lockForUpdate()
                ->first();

            if (!$key) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid or already activated access key.'
                ], 422);
            }

            $lab = \App\Models\Lab::where('sync_id', $request->lab_sync_id)
                ->lockForUpdate()
                ->first();

            if (!$lab) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Laboratory not found on the live server.'
                ], 404);
            }

            // Keys pre-assigned to a lab may only be redeemed for that lab.
            // Unassigned keys (lab_id null) bind to the activating lab on first use.
            if ($key->lab_id !== null && (int) $key->lab_id !== (int) $lab->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This access key is not valid for the selected laboratory.'
                ], 422);
            }

            // Calculate new expiry date on the live server
            $currentExpiry = $lab->expires_at && $lab->expires_at->isFuture()
                ? $lab->expires_at->copy()
                : now();

            $newExpiry = $currentExpiry->addDays($key->duration_days);

            // Update Lab on live server
            $lab->update([
                'expires_at' => $newExpiry,
                'is_active' => true,
            ]);

            // Mark Key as activated on live server
            $key->update([
                'lab_id' => $lab->id,
                'is_activated' => true,
                'activated_at' => now(),
                'expires_at' => $newExpiry,
            ]);

            $lab->refresh();
            $cloudSig = \App\Support\LicenseSigner::signCloudEd25519($lab);

            return response()->json([
                'status' => 'success',
                'message' => 'Activation successful.',
                'new_expires_at' => $newExpiry->toIso8601String(),
                'duration_days' => $key->duration_days,
                'license_signature' => $cloudSig,
            ]);
        });
    }

    /**
     * Handle Media Push from Offline Desktop App
     */
    public function pushMedia(Request $request)
    {
        $user = $request->user();
        $lab = $user?->lab ?: ($user?->lab_id ? \App\Models\Lab::find($user->lab_id) : null);

        if (!$lab) {
            return response()->json(['message' => 'Unauthorized', 'status' => 'error'], 403);
        }

        $path = ltrim(str_replace('\\', '/', (string) $request->input('path')), '/');
        $isStudyAttachment = str_starts_with($path, 'diagnostic_studies/');

        $request->validate([
            'path' => 'required|string|max:500',
            'file' => $isStudyAttachment
                ? 'required|file|max:51200'
                : \App\Support\ImageUpload::syncFileRules(10240),
        ]);

        if (str_contains($path, '..') || !\App\Support\LabMediaPath::isAllowedForLab($path, $lab)) {
            return response()->json(['message' => 'Invalid path for this laboratory', 'status' => 'error'], 400);
        }

        // Path extension must match allowed media types (keep basename — DB rows reference it).
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowedExt = $isStudyAttachment
            ? array_values(array_unique(array_merge(\App\Support\ImageUpload::ALLOWED_MIMES, ['pdf', 'dcm', 'dicom', 'txt', 'csv'])))
            : \App\Support\ImageUpload::ALLOWED_MIMES;
        if (!in_array($ext, $allowedExt, true)) {
            return response()->json(['message' => 'Invalid media file extension', 'status' => 'error'], 400);
        }

        $file = $request->file('file');
        $directory = dirname($path);
        $filename = basename($path);
        $targetDir = $directory === '.' ? '' : $directory;

        // Always store on Laravel's canonical 'public' disk (matches LabSettings/Profile/Staff uploads).
        // If a separate legacy 'public_html' disk root is configured on shared hosting, mirror there too.
        $file->storeAs($targetDir, $filename, 'public');
        $publicRoot = realpath((string) config('filesystems.disks.public.root')) ?: (string) config('filesystems.disks.public.root');
        $publicHtmlRoot = config('filesystems.disks.public_html.root');
        if (is_string($publicHtmlRoot) && $publicHtmlRoot !== '') {
            $resolvedPublicHtml = realpath($publicHtmlRoot) ?: $publicHtmlRoot;
            if (rtrim(str_replace('\\', '/', $resolvedPublicHtml), '/') !== rtrim(str_replace('\\', '/', $publicRoot), '/')) {
                try {
                    $src = \Illuminate\Support\Facades\Storage::disk('public')->path($path);
                    if (is_file($src)) {
                        \Illuminate\Support\Facades\Storage::disk('public_html')->put($path, file_get_contents($src));
                    }
                } catch (\Throwable $e) {
                    Log::warning('Sync pushMedia mirror to public_html failed: ' . $e->getMessage());
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Media pushed successfully'
        ]);
    }

    /**
     * Handle Media Pull from Offline Desktop App
     */
    public function pullMedia(Request $request)
    {
        $user = $request->user();
        $lab = $user?->lab ?: ($user?->lab_id ? \App\Models\Lab::find($user->lab_id) : null);

        if (!$lab) {
            return response()->json(['message' => 'Unauthorized', 'status' => 'error'], 403);
        }

        $path = $request->input('path');
        if (!$path) {
            return response()->json(['message' => 'Path required', 'status' => 'error'], 400);
        }

        $path = \App\Support\LabMediaPath::normalize((string) $path);
        if (str_contains($path, '..') || !\App\Support\LabMediaPath::isAllowedForLab($path, $lab)) {
            return response()->json(['message' => 'Invalid path for this laboratory', 'status' => 'error'], 400);
        }

        // Check every storage location where web uploads or legacy shared-host files may reside,
        // matching StorageMediaController so a custom live public_html root never causes 404s.
        $variants = array_values(array_unique(array_filter([
            $path,
            str_starts_with($path, 'public/') ? substr($path, 7) : ('public/' . $path),
        ])));

        $candidates = [];
        foreach ($variants as $rel) {
            $candidates[] = storage_path('app/public/' . $rel);
            $candidates[] = storage_path('app/' . $rel);
            $candidates[] = public_path('storage/' . $rel);

            $publicHtmlRoot = config('filesystems.disks.public_html.root');
            if (is_string($publicHtmlRoot) && $publicHtmlRoot !== '') {
                $root = rtrim(str_replace('\\', '/', $publicHtmlRoot), '/');
                $candidates[] = $root . '/' . $rel;
                $candidates[] = $root . '/storage/' . $rel;
                $candidates[] = $root . '/app/public/' . $rel;
            }
        }

        $fullPath = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $fullPath = $candidate;
                break;
            }
        }

        if (!$fullPath) {
            return response()->json(['message' => 'File not found', 'status' => 'error'], 404);
        }

        // The file on the Live Server is encrypted. We must send it decrypted
        // so the desktop app can encrypt it properly (avoiding double encryption).
        try {
            $contents = \App\Services\FileEncryptionService::getDecryptedContents($fullPath);
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($contents);

            return response($contents, 200)->header('Content-Type', $mime)
                ->header('Content-Disposition', 'attachment; filename="' . basename($fullPath) . '"');
        } catch (\Exception $e) {
            // Fallback to direct download if not encrypted or decryption fails
            return response()->download($fullPath);
        }
    }

    /**
     * The definitive list of tables that the offline app is allowed to interact with.
     */
    protected function getAllowedSyncTables(): array
    {
        return SyncSchema::TABLES;
    }

    /**
     * Detect if any incoming test_orders have an order_number that was already
     * assigned to a DIFFERENT order batch on the live server for this lab.
     * If so, assign a new unique order_number to avoid double/colliding orders.
     */
    protected function detectAndResolveOrderCollisions(int $labId, array &$records, array &$orderedPayload, array &$reassignedOrders): void
    {
        $incomingBatches = [];
        foreach ($records as $index => $rawRecordData) {
            $rec = (array)$rawRecordData;
            $orderNum = $rec['order_number'] ?? null;
            $syncId = $rec['sync_id'] ?? null;
            if (!empty($orderNum) && !empty($syncId)) {
                $incomingBatches[$orderNum][] = [
                    'index' => $index,
                    'sync_id' => $syncId,
                ];
            }
        }

        foreach ($incomingBatches as $orderNum => $batchItems) {
            $existingOrders = DB::table('test_orders')
                ->where('lab_id', $labId)
                ->where('order_number', $orderNum)
                ->get();

            if ($existingOrders->isEmpty()) {
                continue;
            }

            $incomingSyncIds = array_column($batchItems, 'sync_id');
            $existingSyncIds = $existingOrders->pluck('sync_id')->toArray();

            // If any sync_id matches, this incoming batch is an update to the existing batch on the server (NOT a collision)
            $isSameBatch = !empty(array_intersect($incomingSyncIds, $existingSyncIds));
            if ($isSameBatch) {
                continue;
            }

            // COLLISION! The same order_number was used by a different order.
            $newOrderNumber = $this->generateUniqueOrderNumberForLab($labId, $orderNum);
            $reassignedOrders[$orderNum] = $newOrderNumber;

            Log::info("Offline Sync Push: Detected Order ID collision for {$orderNum} in lab {$labId}. Reassigned to {$newOrderNumber}.");

            // Update order_number in incoming test_orders
            foreach ($batchItems as $item) {
                $idx = $item['index'];
                if (is_object($records[$idx])) {
                    $records[$idx]->order_number = $newOrderNumber;
                } else {
                    $records[$idx]['order_number'] = $newOrderNumber;
                }
            }

            // Re-map in incoming patient_wallet_transactions
            if (isset($orderedPayload['patient_wallet_transactions']) && is_array($orderedPayload['patient_wallet_transactions'])) {
                foreach ($orderedPayload['patient_wallet_transactions'] as &$tx) {
                    if (is_array($tx) && ($tx['order_number'] ?? null) === $orderNum) {
                        $tx['order_number'] = $newOrderNumber;
                        if (isset($tx['notes'])) {
                            $tx['notes'] = str_replace($orderNum, $newOrderNumber, $tx['notes']);
                        }
                    } elseif (is_object($tx) && ($tx->order_number ?? null) === $orderNum) {
                        $tx->order_number = $newOrderNumber;
                        if (isset($tx->notes)) {
                            $tx->notes = str_replace($orderNum, $newOrderNumber, $tx->notes);
                        }
                    }
                }
                unset($tx);
            }

            // Re-map in incoming payments notes
            if (isset($orderedPayload['payments']) && is_array($orderedPayload['payments'])) {
                foreach ($orderedPayload['payments'] as &$pm) {
                    if (is_array($pm) && isset($pm['notes'])) {
                        $pm['notes'] = str_replace($orderNum, $newOrderNumber, $pm['notes']);
                    } elseif (is_object($pm) && isset($pm->notes)) {
                        $pm->notes = str_replace($orderNum, $newOrderNumber, $pm->notes);
                    }
                }
                unset($pm);
            }
        }
    }

    /**
     * Generate a new, non-colliding order number on the server for a given lab.
     */
    protected function generateUniqueOrderNumberForLab(int $labId, string $collidedOrderNum): string
    {
        $parts = explode('/', $collidedOrderNum);
        $prefixAndSeq = $parts[0] ?? $collidedOrderNum;
        $yearPart = $parts[1] ?? date('y');

        // Extract prefix and trailing sequence number
        if (preg_match('/^(.*?)(\d+)$/', $prefixAndSeq, $m)) {
            $prefixPart = $m[1]; // e.g. "GD-P2-" or "GD-" or ""
            $originalSeq = intval($m[2]);
            $padLen = max(3, strlen($m[2]));
        } else {
            $prefixPart = $prefixAndSeq . '-';
            $originalSeq = 1;
            $padLen = 3;
        }

        // Find the highest sequence on the server for this prefix and year
        $likePattern = $prefixPart . '%/' . $yearPart;
        $existing = DB::table('test_orders')
            ->where('lab_id', $labId)
            ->where('order_number', 'LIKE', $likePattern)
            ->pluck('order_number');

        $maxSeq = $originalSeq;
        foreach ($existing as $existingNum) {
            $p = explode('/', $existingNum);
            if (isset($p[0]) && preg_match('/(\d+)$/', $p[0], $matchDigits)) {
                $val = intval($matchDigits[1]);
                if ($val > $maxSeq) {
                    $maxSeq = $val;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $candidate = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;

        // In the extremely rare case of any race, loop until completely unique
        while (DB::table('test_orders')->where('lab_id', $labId)->where('order_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;
        }

        return $candidate;
    }
}