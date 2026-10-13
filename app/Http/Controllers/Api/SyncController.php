<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncController extends Controller
{
    public static $foreignKeyMap = [
        'doctors' => [
            'hospital_id' => 'hospitals',
        ],
        'tests' => [
            'category_id' => 'test_categories',
            'parent_id' => 'tests',
        ],
        'patients' => [
            'hospital_id' => 'hospitals',
            'doctor_id' => 'doctors',
            'hmo_id' => 'hmos',
            'patient_classification_id' => 'patient_classifications',
        ],
        'test_hmo_prices' => [
            'test_id' => 'tests',
            'hmo_id' => 'hmos',
        ],
        'test_hospital_prices' => [
            'test_id' => 'tests',
            'hospital_id' => 'hospitals',
        ],
        'test_orders' => [
            'patient_id' => 'patients',
            'test_id' => 'tests',
            'ordered_by' => 'users',
            'hospital_id' => 'hospitals',
            'doctor_id' => 'doctors',
            'hmo_id' => 'hmos',
        ],
        'test_results' => [
            'test_order_id' => 'test_orders',
            'verified_by' => 'users',
        ],
        'specimens' => [
            'test_order_id' => 'test_orders',
            'collected_by' => 'users',
        ],
        'payments' => [
            'test_order_id' => 'test_orders',
            'processed_by' => 'users',
        ],
        'appointments' => [
            'patient_id' => 'patients',
            'test_id' => 'tests',
        ],
        'patient_wallet_transactions' => [
            'patient_id' => 'patients',
            'processed_by' => 'users',
        ],
        'audit_logs' => [
            'user_id' => 'users',
        ],
    ];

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
                $resolvedId = DB::table($parentTable)->where('sync_id', $parentSyncId)->value('id');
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
                if (isset($payload[$table])) {
                    $orderedPayload[$table] = $payload[$table];
                }
            }

            $reassignedOrders = []; // old_order_number => new_order_number

            foreach ($orderedPayload as $tableName => &$records) {
                // If syncing test_orders, detect if another offline POS or user already used this order_number
                if ($tableName === 'test_orders') {
                    $this->detectAndResolveOrderCollisions($labId, $records, $orderedPayload, $reassignedOrders);
                }

                $tableResults = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
                $validColumns = \Illuminate\Support\Facades\Schema::getColumnListing($tableName);

                foreach ($records as $rawRecordData) {
                    $recordData = (array)$rawRecordData;
                    if (empty($recordData['sync_id'])) {
                        $tableResults['skipped']++;
                        continue;
                    }

                    $clientLocalId = $recordData['id'] ?? null;

                    // Dynamically resolve foreign keys to Server primary IDs using sync_ids
                    $this->resolveForeignKeys($tableName, $recordData, $batchInsertedIds);

                    // Look for existing record on live server via sync_id
                    $existingRecord = DB::table($tableName)->where('sync_id', $recordData['sync_id'])->first();

                    unset($recordData['id']); // Never overwrite the auto-increment ID on the live server
                    $recordData['is_synced'] = true;

                    // SECURITY: Strip sensitive fields that the client shouldn't modify
                    if ($tableName === 'users') {
                        unset($recordData['is_super_admin']);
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
                            foreach ($this->foreignKeyMap[$tableName] ?? [] as $fkColumn => $parentTable) {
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

            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred processing the sync data.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle the Pull Request from the Offline Desktop App.
     * The offline app requests any records updated since its last sync time.
     */
    public function pull(Request $request)
    {
        $user = $request->user();
        $labId = $user ? $user->lab_id : null;

        if (!$labId) {
            return response()->json(['message' => 'Unauthorized: No laboratory associated with this account.', 'status' => 'error'], 403);
        }

        $lastSyncTime = $request->input('last_sync_time', '2000-01-01 00:00:00');
        $table = $request->input('table');
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 2000);
        
        $pullData = [];
        $hasMore = false;

        if ($table && in_array($table, $this->getAllowedSyncTables())) {
            $query = DB::table($table)->where('last_modified_at', '>', $lastSyncTime);
            if ($table === 'labs') {
                $query->where('id', $labId);
            } else {
                $query->where('lab_id', $labId);
            }
            
            $paginator = $query->paginate($limit, ['*'], 'page', $page);
            $records = collect($paginator->items())->map(fn($r) => (array)$r)->toArray();

            if (!empty($records)) {
                $this->attachForeignSyncIds($table, $records);
                $pullData[$table] = $records;
            }
            $hasMore = $paginator->hasMorePages();
        } else {
            foreach ($this->getAllowedSyncTables() as $tableName) {
                $query = DB::table($tableName)->where('last_modified_at', '>', $lastSyncTime);
                
                // SECURITY: Only pull records for this specific lab
                if ($tableName === 'labs') {
                    $query->where('id', $labId);
                } else {
                    $query->where('lab_id', $labId);
                }
                
                $records = $query->get()->map(fn($r) => (array)$r)->toArray();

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
            'has_more' => $hasMore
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
        ]);

        $user = \App\Models\User::where('email', $credentials['email'])->first();

        if ($user && \Illuminate\Support\Facades\Hash::check($credentials['password'], $user->password)) {
            $lab = $user->lab ?: \App\Models\Lab::find($user->lab_id);

            return response()->json([
                'status' => 'success',
                'user' => $user->makeVisible(['password']), // Password hash needed for local login
                'lab' => $lab,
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

        $key = \App\Models\AccessKey::where('key', $request->access_key)
            ->where('is_activated', false)
            ->first();

        if (!$key) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid or already activated access key.'
            ], 422);
        }

        $lab = \App\Models\Lab::where('sync_id', $request->lab_sync_id)->first();

        if (!$lab) {
            return response()->json([
                'status' => 'error',
                'message' => 'Laboratory not found on the live server.'
            ], 404);
        }

        // Calculate new expiry date on the live server
        $currentExpiry = $lab->expires_at && $lab->expires_at->isFuture()
            ? $lab->expires_at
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

        return response()->json([
            'status' => 'success',
            'message' => 'Activation successful.',
            'new_expires_at' => $newExpiry->toIso8601String(),
            'duration_days' => $key->duration_days
        ]);
    }

    /**
     * Handle Media Push from Offline Desktop App
     */
    public function pushMedia(Request $request)
    {
        $user = $request->user();
        $labId = $user ? $user->lab_id : null;

        if (!$labId) {
            return response()->json(['message' => 'Unauthorized', 'status' => 'error'], 403);
        }

        $request->validate([
            'path' => 'required|string',
            'file' => 'required|file',
        ]);

        $path = $request->input('path');

        // Security: Prevent path traversal
        if (str_contains($path, '../')) {
            return response()->json(['message' => 'Invalid path', 'status' => 'error'], 400);
        }

        // Remove leading slash if any
        $path = ltrim($path, '/');
        
        $file = $request->file('file');
        
        $directory = dirname($path);
        $filename = basename($path);
        
        // Use their custom 'public_html' disk if available, otherwise 'public'
        $disk = config('filesystems.disks.public_html') ? 'public_html' : 'public';
        $file->storeAs($directory, $filename, $disk);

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
        $labId = $user ? $user->lab_id : null;

        if (!$labId) {
            return response()->json(['message' => 'Unauthorized', 'status' => 'error'], 403);
        }

        $path = $request->input('path');
        if (!$path) {
            return response()->json(['message' => 'Path required', 'status' => 'error'], 400);
        }

        // Security: Prevent path traversal
        $path = ltrim($path, '/');
        if (str_contains($path, '../')) {
            return response()->json(['message' => 'Invalid path', 'status' => 'error'], 400);
        }

        $diskName = config('filesystems.disks.public_html') ? 'public_html' : 'public';
        $fullPath = \Illuminate\Support\Facades\Storage::disk($diskName)->path($path);

        if (!file_exists($fullPath)) {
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
        return [
            // 1. Core / Independent Tables
            'labs',
            'departments',
            'test_categories',
            'patient_classifications',
            'hmos',
            'hospitals',
            'doctors',
            'users',
            'tests',

            // 2. Depends on 1
            'patients',
            'test_hmo_prices',
            'test_hospital_prices',
            'expenses',

            // 3. Depends on 2 (Orders & Transactions)
            'test_orders',
            'appointments',
            'patient_wallet_transactions',

            // 4. Depends on 3 (Results, Specimens, Payments)
            'specimens',
            'test_results',
            'payments',

            // 5. Microbiology / Culture (Depends on test_results)
            'culture_isolates',
            'sensitivities',

            // 6. Audit Logs
            'audit_logs'
        ];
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