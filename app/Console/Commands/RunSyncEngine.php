<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RunSyncEngine extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'sync:run';

    /**
     * The console command description.
     */
    protected $description = 'Runs the offline-to-online background synchronization engine.';

    /**
     * The Live Server URL base
     */
    protected $liveServerUrl;

    /**
     * The authorization token for sync endpoints
     */
    protected $syncToken;

    public function __construct()
    {
        parent::__construct();
        $this->liveServerUrl = env('SYNC_LIVE_SERVER_URL', 'https://somaxpert.com/api/sync');
    }

    /**
     * The definitive list of tables to sync in topological dependency order
     */
    protected $tables = [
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
    protected function resolveForeignKeys(string $tableName, array &$recordData): void
    {
        $fkDefs = self::$foreignKeyMap[$tableName] ?? [];
        if (empty($fkDefs)) {
            return;
        }

        foreach ($fkDefs as $fkColumn => $parentTable) {
            $metaKey = '_fk_' . $fkColumn;
            if (!empty($recordData[$metaKey])) {
                $parentSyncId = $recordData[$metaKey];
                $resolvedId = DB::table($parentTable)->where('sync_id', $parentSyncId)->value('id');
                if ($resolvedId !== null) {
                    $recordData[$fkColumn] = $resolvedId;
                }
            }
            unset($recordData[$metaKey]);
        }
    }

    /**
     * Resolves the true storage path, bypassing NativePHP cron env-loss bugs.
     */
    protected function getNativeStoragePath($path = '')
    {
        $base = env('NATIVEPHP_STORAGE_PATH') 
            ?: (getenv('APPDATA') ? (getenv('APPDATA') . '/somaxpert/storage') : storage_path());

        return $path ? (rtrim($base, '/\\') . DIRECTORY_SEPARATOR . ltrim($path, '/\\')) : $base;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info("Starting Offline Sync Engine...");

        // Prevent overlapping sync processes
        if (\Illuminate\Support\Facades\Cache::get('is_syncing')) {
            $this->info("Sync engine is already running. Aborting to prevent overlap.");
            return Command::SUCCESS;
        }

        // One-time self-healing repair: re-mark recently created dependent records
        // as unsynced so they get re-pushed with _fk_* metadata, healing any
        // disassociated orders, billings, or patients on the live server.
        $repairFile = $this->getNativeStoragePath('fk_sync_repair_v1.done');
        if (!file_exists($repairFile)) {
            try {
                DB::table('test_orders')->where('is_synced', true)->update(['is_synced' => false]);
                DB::table('payments')->where('is_synced', true)->update(['is_synced' => false]);
                DB::table('specimens')->where('is_synced', true)->update(['is_synced' => false]);
                DB::table('test_results')->where('is_synced', true)->update(['is_synced' => false]);
                DB::table('patient_wallet_transactions')->where('is_synced', true)->update(['is_synced' => false]);
                @file_put_contents($repairFile, now()->toDateTimeString());
                $this->info("One-time foreign key sync repair initialized: marked dependent records for re-push.");
            } catch (\Throwable $e) {
                Log::warning("One-time sync repair initialization failed: " . $e->getMessage());
            }
        }

        // Self-healing: Repair any local order collisions where different patients share an order_number
        $this->repairLocalOrderCollisions();

        // Dynamically set the live server URL from the Lab settings if available
        $lab = \App\Models\Lab::first(); // Assuming a single lab context for the desktop app
        if ($lab && $lab->sync_url) {
            $this->liveServerUrl = $lab->sync_url;
            $this->info("Using configured Sync URL: {$this->liveServerUrl}");
        }
        else {
            $this->liveServerUrl = env('SYNC_LIVE_SERVER_URL', 'https://somaxpert.com/api/sync');
            $this->info("Using default Sync URL (from .env): {$this->liveServerUrl}");
        }

        // 1. Get Authentication Token (Provided locally when desktop app logs in to the cloud)
        $this->syncToken = file_exists($this->getNativeStoragePath('sync_token.txt')) ? trim(file_get_contents($this->getNativeStoragePath('sync_token.txt'))) : null;

        if (!$this->syncToken) {
            $this->info("No sync token found in local storage. Sync engine is idle until user authenticates with cloud.");
            \Illuminate\Support\Facades\Cache::forget('is_syncing');
            return Command::SUCCESS;
        }

        // 2. Check Internet Connection
        if (!$this->isOnline()) {
            $this->warn("No internet connection detected. Aborting sync.");
            \Illuminate\Support\Facades\Cache::forget('is_syncing');
            return Command::SUCCESS;
        }

        $this->info("Internet connection detected. Proceeding...");

        try {
            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 300);
            // 3. Perform PUSH (Send local unsynced data to Live Server)
            $this->pushLocalData();

            // 4. Perform PULL (Get new Live Server data down to local)
            $this->pullRemoteData();

            $this->info("Sync Cycle Complete.");
            $displayTime = file_exists($this->getNativeStoragePath('last_sync_time.txt')) 
                ? trim(file_get_contents($this->getNativeStoragePath('last_sync_time.txt')))
                : now()->format('Y-m-d H:i:s');
            \Illuminate\Support\Facades\Cache::put('last_sync_time', $displayTime, 86400);
            return Command::SUCCESS;
        } finally {
            \Illuminate\Support\Facades\Cache::forget('is_syncing');
        }
    }

    /**
     * Gather local unsynced records and push them to the Live Server.
     */
    protected function pushLocalData()
    {
        $this->info("Gathering local records for Push in chunks...");

        foreach ($this->tables as $tableName) {
            DB::table($tableName)
                ->where('is_synced', false)
                ->orderBy('id')
                ->chunk(2000, function ($unsyncedRecords) use ($tableName) {
                    $recordsArray = $unsyncedRecords->map(fn($r) => (array)$r)->toArray();
                    $this->attachForeignSyncIds($tableName, $recordsArray);
                    
                    $pushPayload = [$tableName => $recordsArray];
                    $recordsToMarkSynced = [$tableName => $unsyncedRecords->pluck('sync_id')->toArray()];

                    \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
                    $this->line("Sending Push payload for {$tableName} (Chunk size: " . count($recordsArray) . ")...");

                    try {
                        $response = Http::withoutVerifying()->withToken($this->syncToken)->timeout(180)->post("{$this->liveServerUrl}/push", [
                            'sync_data' => $pushPayload
                        ]);

                        if ($response->successful() && $response->json('status') === 'success') {
                            $this->info("Push accepted by Live Server for {$tableName}.");

                            // Reassigned orders...
                            $reassignedOrders = $response->json('reassigned_orders', []);
                            if (!empty($reassignedOrders)) {
                                foreach ($reassignedOrders as $oldNum => $newNum) {
                                    DB::table('test_orders')
                                        ->where('order_number', $oldNum)
                                        ->update([
                                            'order_number' => $newNum,
                                            'is_synced' => true,
                                            'last_modified_at' => now()->toDateTimeString(),
                                        ]);
                                    DB::table('patient_wallet_transactions')
                                        ->where('order_number', $oldNum)
                                        ->update([
                                            'order_number' => $newNum,
                                            'is_synced' => true,
                                            'last_modified_at' => now()->toDateTimeString(),
                                        ]);
                                }
                                $this->info("Local orders updated with server-reassigned numbers for {$tableName}.");
                            }

                            // Mark locally as synced
                            DB::table($tableName)->whereIn('sync_id', $recordsToMarkSynced[$tableName])->update(['is_synced' => true]);

                            $this->pushLocalFiles($pushPayload);
                        } else {
                            $this->error("Live Server rejected push payload for {$tableName}: " . $response->body());
                            Log::error("Sync Push Error: " . $response->body());
                        }
                    } catch (\Exception $e) {
                        $this->error("Failed to push data for {$tableName}: " . $e->getMessage());
                    }
                });
        }
    }

    /**
     * Pull new records from the Live Server and merge them locally.
     */
    protected function pullRemoteData()
    {
        $this->info("Requesting Pull from Live Server in chunks...");

        // Find the most recent sync time we know about to ask the server for what's new since then
        $lastSyncFile = $this->getNativeStoragePath('last_sync_time.txt');
        $lastSyncTime = file_exists($lastSyncFile) ? trim(file_get_contents($lastSyncFile)) : '2000-01-01 00:00:00';

        // Critical Safety: If core tables are empty locally (initial sync or fresh installation),
        // always force a full pull horizon so pre-existing cloud records are fully imported.
        try {
            $isDatabaseEmpty = (DB::table('patients')->count() === 0 || DB::table('tests')->count() === 0);
            if ($isDatabaseEmpty) {
                $lastSyncTime = '2000-01-01 00:00:00';
                $this->info("Local database is missing core records (initial sync). Forcing full pull horizon (2000-01-01)...");
            }
        } catch (\Throwable $e) {
            $lastSyncTime = '2000-01-01 00:00:00';
        }

        $globalServerTime = null;
        $allSuccessful = true;

        foreach ($this->tables as $tableName) {
            $page = 1;
            do {
                $this->line("Pulling {$tableName} page {$page}...");
                try {
                    $response = Http::withoutVerifying()->withToken($this->syncToken)->timeout(180)->get("{$this->liveServerUrl}/pull", [
                        'last_sync_time' => $lastSyncTime,
                        'table' => $tableName,
                        'page' => $page,
                        'limit' => 2000
                    ]);

                    if ($response->successful() && $response->json('status') === 'success') {
                        $pullData = $response->json('sync_data', []);
                        $hasMore = $response->json('has_more', false);
                        
                        if ($globalServerTime === null) {
                            $globalServerTime = $response->json('server_time');
                        }

                        if (!empty($pullData)) {
                            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
                            $this->mergePulledData($pullData);
                            $this->pullLocalFiles($pullData);
                        }

                        $page++;
                    } else {
                        $this->error("Failed to pull {$tableName}: " . $response->body());
                        $allSuccessful = false;
                        break;
                    }
                } catch (\Exception $e) {
                    $this->error("Failed to pull {$tableName} page {$page}: " . $e->getMessage());
                    $allSuccessful = false;
                    break;
                }
            } while ($hasMore);
            
            if (!$allSuccessful) {
                break; // Stop pulling further tables to maintain foreign key integrity
            }
        }

        if ($globalServerTime && $allSuccessful) {
            file_put_contents($this->getNativeStoragePath('last_sync_time.txt'), $globalServerTime);
            $this->info("Pull successful. Horizon timestamp updated to {$globalServerTime}.");
        }
    }

    /**
     * Merges pulled data carefully into the local SQLite/DB.
     */
    protected function mergePulledData(array $pullData)
    {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::beginTransaction();

        try {
            $tableOrder = array_unique(array_merge($this->tables, array_keys($pullData)));
            foreach ($tableOrder as $tableName) {
                if (!isset($pullData[$tableName]) || !is_array($pullData[$tableName])) {
                    continue;
                }
                $records = $pullData[$tableName];

                // Get valid columns for this table so we don't try to insert computed/appended attributes
                $validColumns = \Illuminate\Support\Facades\Schema::getColumnListing($tableName);
                $insertCount = 0;
                $updateCount = 0;
                $skipCount = 0;
                
                foreach ($records as $recordData) {
                    $recordData = (array)$recordData;
                    if (empty($recordData['sync_id']))
                        continue;

                    try {
                        $existingRecord = DB::table($tableName)->where('sync_id', $recordData['sync_id'])->first();

                        $recordData['is_synced'] = true; // Data from server is inherently synced

                        // Resolve foreign keys from _fk_* metadata
                        $this->resolveForeignKeys($tableName, $recordData);

                        // Filter recordData to ONLY include valid columns
                        $cleanRecordData = \Illuminate\Support\Arr::only($recordData, $validColumns);

                        // Cast any arrays/objects back to JSON strings for DB query builder
                        foreach ($cleanRecordData as $key => $value) {
                            if (is_array($value) || is_object($value)) {
                                $cleanRecordData[$key] = json_encode($value);
                            }
                        }

                        if (!$existingRecord) {
                            // Preserve server primary IDs to maintain foreign key integrity across tables (e.g. patient_id, test_order_id).
                            // Only strip ID if an existing local record with a different sync_id already claimed that ID.
                            if ($tableName !== 'labs' && isset($cleanRecordData['id'])) {
                                $idCollision = DB::table($tableName)->where('id', $cleanRecordData['id'])->first();
                                if ($idCollision && ($idCollision->sync_id ?? null) !== ($cleanRecordData['sync_id'] ?? null)) {
                                    unset($cleanRecordData['id']);
                                }
                            }
                            
                            DB::table($tableName)->insert($cleanRecordData);

                            if ($tableName === 'labs') {
                                $newLab = \App\Models\Lab::where('sync_id', $cleanRecordData['sync_id'])->first();
                                if ($newLab && $newLab->is_active && (!$newLab->expires_at || !$newLab->expires_at->isPast())) {
                                    DB::table($tableName)->where('id', $newLab->id)->update([
                                        'license_signature' => $newLab->generateLicenseSignature()
                                    ]);
                                }
                            }

                            $insertCount++;
                        }
                        else {
                            // Foreign key self-healing for existing records if keys differ
                            $fkUpdates = [];
                            foreach (self::$foreignKeyMap[$tableName] ?? [] as $fkCol => $parentTbl) {
                                if (isset($cleanRecordData[$fkCol]) && !empty($cleanRecordData[$fkCol]) && $cleanRecordData[$fkCol] != $existingRecord->{$fkCol}) {
                                    $fkUpdates[$fkCol] = $cleanRecordData[$fkCol];
                                }
                            }
                            if (!empty($fkUpdates)) {
                                DB::table($tableName)->where('id', $existingRecord->id)->update($fkUpdates);
                            }

                            // Conflict resolution locally
                            $localTime = strtotime($existingRecord->last_modified_at ?? 'now');
                            $remoteTime = strtotime($cleanRecordData['last_modified_at'] ?? 'now');

                            // Always accept server order_number updates for test_orders to sync reassigned numbers
                            $hasOrderNumberChanged = ($tableName === 'test_orders' && isset($cleanRecordData['order_number']) && $cleanRecordData['order_number'] !== ($existingRecord->order_number ?? null));

                            if ($remoteTime > $localTime || $hasOrderNumberChanged) {
                                if ($tableName !== 'labs') {
                                    // Never overwrite the local auto-increment ID for general records
                                    unset($cleanRecordData['id']);
                                }
                                
                                if ($tableName === 'labs') {
                                    unset($cleanRecordData['license_signature']);
                                    DB::table($tableName)->where('sync_id', $cleanRecordData['sync_id'])->update($cleanRecordData);
                                    $updatedLab = \App\Models\Lab::where('sync_id', $cleanRecordData['sync_id'])->first();
                                    if ($updatedLab) {
                                        DB::table($tableName)->where('id', $updatedLab->id)->update([
                                            'license_signature' => $updatedLab->generateLicenseSignature()
                                        ]);
                                    }
                                } else {
                                    DB::table($tableName)->where('sync_id', $cleanRecordData['sync_id'])->update($cleanRecordData);
                                }
                                $updateCount++;
                            } else {
                                $skipCount++;
                            }
                        }
                    } catch (\Exception $recordException) {
                        // Log the error but continue processing remaining records
                        Log::warning("Sync merge skipped record in {$tableName} (sync_id: " . ($recordData['sync_id'] ?? 'unknown') . "): " . $recordException->getMessage());
                        $skipCount++;
                        continue;
                    }
                }
                $this->line("Merged {$tableName}: {$insertCount} inserted, {$updateCount} updated, {$skipCount} skipped");
            }
            DB::commit();
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

            // Self-healing: reconcile lab ID with user lab_id if there is any mismatch in the local single-tenant store
            try {
                $syncedLab = DB::table('labs')->first();
                $userWithLab = DB::table('users')->whereNotNull('lab_id')->first();
                if ($syncedLab && $userWithLab && $syncedLab->id !== $userWithLab->lab_id) {
                    \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
                    DB::table('labs')->where('id', $syncedLab->id)->update(['id' => $userWithLab->lab_id]);
                    \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
                }

                // Always ensure local lab has a valid signed license if active and unexpired
                $finalLab = \App\Models\Lab::first();
                if ($finalLab && $finalLab->is_active && (!$finalLab->expires_at || !$finalLab->expires_at->isPast())) {
                    DB::table('labs')->where('id', $finalLab->id)->update([
                        'license_signature' => $finalLab->generateLicenseSignature()
                    ]);
                }
            } catch (\Throwable $reconcileEx) {
                Log::warning("Lab ID reconciliation warning: " . $reconcileEx->getMessage());
            }
        }
        catch (\Exception $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
            $this->error("Failed to merge pulled data: " . $e->getMessage());
            Log::error("Sync Merge Error: " . $e->getMessage());
            throw $e; // Rethrow so we don't update last_sync_time
        }
    }

    /**
     * Parse the pushed payload for file paths (logos, signatures) and upload the physical files to the Live Server.
     */
    protected function pushLocalFiles(array $pushPayload)
    {
        $fileFields = ['logo_path', 'header_image_path', 'footer_image_path', 'signature_path'];

        foreach ($pushPayload as $tableName => $records) {
            foreach ($records as $record) {
                // StdClass or array handling
                $recordArray = (array)$record;

                foreach ($fileFields as $field) {
                    if (!empty($recordArray[$field])) {
                        $localPath = $this->getNativeStoragePath('app/public/' . $recordArray[$field]);

                        if (file_exists($localPath)) {
                            // Upload the physical file to a dedicated media-sync endpoint on the live server
                            try {
                                Http::withoutVerifying()->withToken($this->syncToken)->timeout(60)
                                    ->attach('file', \App\Services\FileEncryptionService::getDecryptedContents($localPath), basename($localPath))
                                    ->post("{$this->liveServerUrl}/push-media", [
                                    'sync_id' => $recordArray['sync_id'] ?? null,
                                    'table' => $tableName,
                                    'field' => $field,
                                    'path' => $recordArray[$field]
                                ]);
                                $this->line("Successfully pushed physical media file: " . basename($localPath));
                            }
                            catch (\Exception $e) {
                                $this->error("Failed to push physical media file: " . $e->getMessage());
                            }
                        }
                    }
                }

                // Add tinymce parsing for test_results notes
                if ($tableName === 'test_results' && !empty($recordArray['sync_id'])) {
                    $testResult = \App\Models\TestResult::withoutGlobalScopes()->where('sync_id', $recordArray['sync_id'])->first();
                    if ($testResult && !empty($testResult->notes)) {
                        if (preg_match_all('/<img[^>]+src=(["\'])(.*?)\1/i', $testResult->notes, $matches)) {
                            foreach ($matches[2] as $url) {
                                if (str_contains($url, 'tinymce_images')) {
                                    $parts = explode('storage/', $url);
                                    if (count($parts) > 1) {
                                        $relativePath = end($parts);
                                        $localPath = $this->getNativeStoragePath('app/public/' . ltrim($relativePath, '/'));
                                        
                                        if (!file_exists($localPath)) {
                                            $localPath = $this->getNativeStoragePath('app/public/public/' . ltrim($relativePath, '/'));
                                        }
                                        
                                        if (file_exists($localPath)) {
                                            try {
                                                Http::withoutVerifying()->withToken($this->syncToken)->timeout(60)
                                                    ->attach('file', \App\Services\FileEncryptionService::getDecryptedContents($localPath), basename($localPath))
                                                    ->post("{$this->liveServerUrl}/push-media", [
                                                    'sync_id' => $recordArray['sync_id'] ?? null,
                                                    'table' => $tableName,
                                                    'field' => 'notes_image',
                                                    'path' => 'public/' . ltrim($relativePath, '/')
                                                ]);
                                                $this->line("Successfully pushed tinymce media file: " . basename($localPath));
                                            } catch (\Exception $e) {
                                                $this->error("Failed to push tinymce media file: " . $e->getMessage());
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Parse the pulled payload for file paths and download missing files from Live Server.
     */
    protected function pullLocalFiles(array $pullData)
    {
        $fileFields = ['logo_path', 'header_image_path', 'footer_image_path', 'signature_path'];

        foreach ($pullData as $tableName => $records) {
            foreach ($records as $record) {
                $recordArray = (array)$record;

                // Pull standard fields
                foreach ($fileFields as $field) {
                    if (!empty($recordArray[$field])) {
                        $this->downloadFileIfMissing($recordArray[$field]);
                    }
                }

                // Pull tinymce images in notes
                if ($tableName === 'test_results' && !empty($recordArray['sync_id'])) {
                    $testResult = \App\Models\TestResult::withoutGlobalScopes()->where('sync_id', $recordArray['sync_id'])->first();
                    if ($testResult && !empty($testResult->notes)) {
                        if (preg_match_all('/<img[^>]+src=(["\'])(.*?)\1/i', $testResult->notes, $matches)) {
                            foreach ($matches[2] as $url) {
                                if (str_contains($url, 'tinymce_images')) {
                                    $parts = explode('storage/', $url);
                                    if (count($parts) > 1) {
                                        $relativePath = 'public/' . ltrim(end($parts), '/');
                                        $relativePath = str_replace('public/public/', 'public/', $relativePath);
                                        $this->downloadFileIfMissing($relativePath);
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    protected function downloadFileIfMissing($path)
    {
        $localPath = $this->getNativeStoragePath('app/public/' . ltrim(str_replace('public/', '', $path), '/'));
        
        if (!file_exists($localPath)) {
            $altLocalPath = $this->getNativeStoragePath('app/public/' . ltrim($path, '/'));
            if (file_exists($altLocalPath)) {
                return;
            }
            
            $this->line("Downloading missing media file: " . $path);
            try {
                $response = Http::withoutVerifying()->withToken($this->syncToken)->timeout(60)
                    ->get("{$this->liveServerUrl}/pull-media", ['path' => $path]);
                    
                if ($response->successful()) {
                    $savePath = $this->getNativeStoragePath('app/public/' . ltrim($path, '/'));
                    $dir = dirname($savePath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    file_put_contents($savePath, $response->body());
                    \App\Services\FileEncryptionService::encryptAndStore($savePath);
                } else {
                    $this->error("Failed to download media: " . $response->status());
                }
            } catch (\Exception $e) {
                $this->error("Failed to download media file: " . $e->getMessage());
            }
        }
    }

    /**
     * Basic check to see if the machine handles outbound traffic.
     */
    protected function isOnline()
    {
        try {
            // Using Http to ping the Live Server directly is much more reliable on Windows 
            // than fsockopen to Google on port 80, which is often blocked by firewalls.
            \Illuminate\Support\Facades\Http::withoutVerifying()->timeout(5)->get($this->liveServerUrl);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Self-healing: Detects any order_number in the local database that is shared by
     * different patients, and reassigns unique order numbers so POS 1, 2, and 3 never
     * experience double order ID bugs.
     */
    protected function repairLocalOrderCollisions(): void
    {
        try {
            $collided = DB::table('test_orders')
                ->select('order_number', 'lab_id')
                ->whereNull('deleted_at')
                ->groupBy('order_number', 'lab_id')
                ->havingRaw('COUNT(DISTINCT patient_id) > 1')
                ->get();

            if ($collided->isEmpty()) {
                return;
            }

            foreach ($collided as $col) {
                $orderNum = $col->order_number;
                $labId = $col->lab_id;

                $orders = DB::table('test_orders')
                    ->where('lab_id', $labId)
                    ->where('order_number', $orderNum)
                    ->whereNull('deleted_at')
                    ->orderBy('id', 'asc')
                    ->get();

                $patientBatches = [];
                foreach ($orders as $o) {
                    $patientBatches[$o->patient_id][] = $o;
                }

                $firstPatientId = array_key_first($patientBatches);

                foreach ($patientBatches as $patientId => $batchOrders) {
                    if ($patientId === $firstPatientId) {
                        continue;
                    }

                    $parts = explode('/', $orderNum);
                    $prefixAndSeq = $parts[0];
                    $yearPart = $parts[1] ?? date('y');

                    preg_match('/^(.*?)(\d+)$/', $prefixAndSeq, $m);
                    $prefixPart = $m[1] ?? '';
                    $originalSeq = intval($m[2] ?? 1);
                    $padLen = max(3, strlen($m[2] ?? '001'));

                    $existing = DB::table('test_orders')
                        ->where('lab_id', $labId)
                        ->where('order_number', 'LIKE', $prefixPart . '%/' . $yearPart)
                        ->pluck('order_number');

                    $maxSeq = $originalSeq;
                    foreach ($existing as $exNum) {
                        $p = explode('/', $exNum);
                        if (isset($p[0]) && preg_match('/(\d+)$/', $p[0], $md)) {
                            $v = intval($md[1]);
                            if ($v > $maxSeq) $maxSeq = $v;
                        }
                    }

                    $nextSeq = $maxSeq + 1;
                    $newOrderNum = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;
                    while (DB::table('test_orders')->where('lab_id', $labId)->where('order_number', $newOrderNum)->exists()) {
                        $nextSeq++;
                        $newOrderNum = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;
                    }

                    $orderIds = array_column($batchOrders, 'id');
                    DB::table('test_orders')->whereIn('id', $orderIds)->update([
                        'order_number' => $newOrderNum,
                        'is_synced' => false,
                        'last_modified_at' => now()->toDateTimeString(),
                    ]);

                    DB::table('patient_wallet_transactions')
                        ->where('patient_id', $patientId)
                        ->where('order_number', $orderNum)
                        ->update([
                            'order_number' => $newOrderNum,
                            'is_synced' => false,
                            'last_modified_at' => now()->toDateTimeString(),
                        ]);

                    $this->info("Self-healed duplicate order {$orderNum} for patient {$patientId} -> reassigned to {$newOrderNum}");
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Self-healing order collision repair failed: " . $e->getMessage());
        }
    }
}