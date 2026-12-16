<?php

namespace App\Console\Commands;

use App\Support\SyncSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class RunSyncEngine extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'sync:run {--force : Allow running outside desktop runtime (dev/testing only)}';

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
        $this->liveServerUrl = config('services.sync_live_server_url', 'https://somaxpert.com/api/sync');
    }

    /**
     * Batch sizes tuned for large datasets / shared hosting:
     * - Push: moderate chunks keep SQLite write locks short.
     * - Pull: start smaller on initial sync so PHP/proxy timeouts do not kill the request;
     *   adaptive shrink on 504/timeout; larger chunks for routine deltas.
     */
    const PUSH_CHUNK = 500;
    const PULL_CHUNK = 1000;
    const PULL_CHUNK_INITIAL = 250;
    const PULL_CHUNK_MIN = 100;

    /**
     * The definitive list of tables to sync in topological dependency order (shared with SyncController).
     */
    protected $tables = SyncSchema::TABLES;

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
     * Per-run memo of parentTable => [sync_id => local id].
     */
    protected array $fkCache = [];

    /**
     * Bulk-load local parent ids for all _fk_* references in a pulled page.
     */
    protected function prefetchForeignKeys(string $tableName, array $records): void
    {
        foreach (self::$foreignKeyMap[$tableName] ?? [] as $fkColumn => $parentTable) {
            $metaKey = '_fk_' . $fkColumn;
            $syncIds = [];
            foreach ($records as $r) {
                $r = (array) $r;
                if (!empty($r[$metaKey]) && empty($this->fkCache[$parentTable][$r[$metaKey]])) {
                    $syncIds[$r[$metaKey]] = true;
                }
            }
            foreach (array_chunk(array_keys($syncIds), 500) as $chunk) {
                $map = DB::table($parentTable)->whereIn('sync_id', $chunk)->pluck('id', 'sync_id')->toArray();
                foreach ($map as $sid => $id) {
                    $this->fkCache[$parentTable][$sid] = $id;
                }
            }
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
                $resolvedId = $this->fkCache[$parentTable][$parentSyncId] ?? null;
                if ($resolvedId === null) {
                    $resolvedId = DB::table($parentTable)->where('sync_id', $parentSyncId)->value('id');
                    if ($resolvedId !== null) {
                        $this->fkCache[$parentTable][$parentSyncId] = $resolvedId;
                    }
                }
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
        if (!\App\Support\DesktopRuntime::isDesktop() && !$this->option('force')) {
            $this->info('sync:run is desktop-only and skipped on the cloud server.');
            return Command::SUCCESS;
        }

        $this->info("Starting Offline Sync Engine...");

        // Use a real process lock — never the UI "is_syncing" cache flag.
        // Login/manual trigger used to set is_syncing=true before spawn, which made
        // every sync:run abort immediately and left the desktop stuck at 0%.
        $lockPath = $this->getNativeStoragePath('sync.lock');
        @mkdir(dirname($lockPath), 0755, true);
        $lockHandle = @fopen($lockPath, 'c+');
        if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
            $this->info("Sync engine is already running. Aborting to prevent overlap.");
            if ($lockHandle) {
                fclose($lockHandle);
            }
            return Command::SUCCESS;
        }
        // Record owner pid for diagnostics
        ftruncate($lockHandle, 0);
        fwrite($lockHandle, (string) getmypid());
        fflush($lockHandle);

        try {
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

            // Self-healing: Repair any local order collisions only when unsynced orders exist
            // or at most once per hour (avoids scanning 15k+ test_orders on every routine sync).
            $hasUnsyncedOrders = DB::table('test_orders')->where('is_synced', false)->exists();
            if ($hasUnsyncedOrders || \Illuminate\Support\Facades\Cache::add('sync_order_collision_check', true, 3600)) {
                $this->repairLocalOrderCollisions();
            }

            // Dynamically set & validate the live server URL from Lab settings (with typo protection & fallback)
            $lab = \App\Models\Lab::first(); // Assuming a single lab context for the desktop app
            $this->liveServerUrl = \App\Support\DesktopRuntime::resolveSyncUrl($lab);
            $this->info("Using Sync URL: {$this->liveServerUrl}");

            // 1. Get Authentication Token (encrypted at rest in sync_token.enc via DesktopSecretStore)
            $this->syncToken = \App\Support\DesktopSecretStore::getSyncToken($this->getNativeStoragePath());

            if (!$this->syncToken) {
                $this->info("No sync token found in local storage. Sync engine is idle until user authenticates with cloud.");
                \Illuminate\Support\Facades\Cache::forget('is_syncing');
                $this->failStaleStartingProgress('Cloud session token missing — please sign in again to sync.');
                return Command::SUCCESS;
            }

            // Immediately advance progress off 0% before network probe so manual Sync clicks show feedback right away.
            $isInitialRun = !file_exists($this->getNativeStoragePath('last_sync_time.txt'))
                || (!DB::table('patients')->exists() || !DB::table('tests')->exists());
            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
            $this->writeSyncProgress([
                'phase' => 'starting',
                'message' => $isInitialRun ? 'Connecting to cloud for initial sync…' : 'Connecting to cloud server…',
                'percent' => 3,
                'table' => null,
                'batch' => 0,
                'tables_done' => 0,
                'tables_total' => count($this->tables),
                'records_in_batch' => 0,
                'is_initial' => $isInitialRun,
                'updated_at' => now()->toDateTimeString(),
            ]);

            // 2. Check Internet Connection
            $onlineError = null;
            if (!$this->isOnline($onlineError)) {
                $this->warn("No internet connection detected ({$onlineError}). Aborting sync.");
                \Illuminate\Support\Facades\Cache::forget('is_syncing');
                $this->failStaleStartingProgress('Cannot reach somaXpert cloud server (' . ($onlineError ?: 'offline') . '). Will retry automatically.');
                return Command::SUCCESS;
            }

            $this->info("Internet connection detected. Proceeding...");

            try {
                // Advance progress now that cloud connectivity is confirmed
                $this->writeSyncProgress([
                    'phase' => 'push',
                    'message' => $isInitialRun ? 'Preparing initial sync…' : 'Checking local changes to upload…',
                    'percent' => 5,
                    'table' => null,
                    'batch' => 0,
                    'tables_done' => 0,
                    'tables_total' => count($this->tables),
                    'records_in_batch' => 0,
                    'is_initial' => $isInitialRun,
                    'updated_at' => now()->toDateTimeString(),
                ]);

                // 3. Perform PUSH (Send local unsynced data to Live Server)
                $this->pushLocalData();

                // 4. Perform PULL (Get new Live Server data down to local)
                $pullResult = $this->pullRemoteData();

                if ($pullResult['ok']) {
                    $this->info('Sync Cycle Complete.');
                    $displayTime = file_exists($this->getNativeStoragePath('last_sync_time.txt'))
                        ? trim((string) file_get_contents($this->getNativeStoragePath('last_sync_time.txt')))
                        : now()->format('Y-m-d H:i:s');
                    \Illuminate\Support\Facades\Cache::put('last_sync_time', $displayTime, 86400);
                    $this->writeSyncProgress([
                        'phase' => 'complete',
                        'message' => 'Sync complete',
                        'percent' => 100,
                        'table' => null,
                        'batch' => 0,
                        'tables_done' => count($this->tables),
                        'tables_total' => count($this->tables),
                        'records_in_batch' => 0,
                        'records_pulled' => (int) ($pullResult['records_pulled'] ?? 0),
                        'is_initial' => false,
                        'updated_at' => now()->toDateTimeString(),
                    ]);

                    return Command::SUCCESS;
                }

                $errorMsg = $pullResult['error'] ?: 'Sync interrupted — will retry automatically.';
                $this->error('Sync Cycle Incomplete: ' . $errorMsg);
                $this->writeSyncProgress([
                    'phase' => 'error',
                    'message' => $errorMsg,
                    'percent' => (int) ($pullResult['percent'] ?? 0),
                    'table' => $pullResult['table'] ?? null,
                    'batch' => 0,
                    'tables_done' => (int) ($pullResult['tables_done'] ?? 0),
                    'tables_total' => count($this->tables),
                    'records_in_batch' => 0,
                    'records_pulled' => (int) ($pullResult['records_pulled'] ?? 0),
                    'is_initial' => (bool) ($pullResult['is_initial'] ?? false),
                    'updated_at' => now()->toDateTimeString(),
                ]);

                return Command::FAILURE;
            } catch (\Throwable $e) {
                Log::error('Sync Engine Exception: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
                $this->error('Sync Engine Exception: ' . $e->getMessage());
                $this->writeSyncProgress([
                    'phase' => 'error',
                    'message' => 'Sync failed: ' . $e->getMessage(),
                    'percent' => 0,
                    'table' => null,
                    'batch' => 0,
                    'tables_done' => 0,
                    'tables_total' => count($this->tables),
                    'records_in_batch' => 0,
                    'is_initial' => $isInitialRun,
                    'updated_at' => now()->toDateTimeString(),
                ]);

                return Command::FAILURE;
            } finally {
                \Illuminate\Support\Facades\Cache::forget('is_syncing');
                // Keep last progress briefly for UI, then clear so a stale banner does not stick.
                $this->clearSyncProgressSoon();
            }
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
            @unlink($lockPath);
        }
    }

    /**
     * Persist sync progress for the desktop UI (/sync/status).
     */
    protected function writeSyncProgress(array $progress): void
    {
        $path = $this->getNativeStoragePath('sync_progress.json');
        @file_put_contents($path, json_encode($progress));
        \Illuminate\Support\Facades\Cache::put('sync_progress', $progress, 3600);
    }

    protected function clearSyncProgressSoon(): void
    {
        // Leave the file for one final UI poll; marker age is checked by /sync/status.
        $path = $this->getNativeStoragePath('sync_progress.json');
        if (file_exists($path)) {
            $data = json_decode((string) @file_get_contents($path), true) ?: [];
            if (($data['phase'] ?? null) === 'starting') {
                $data['phase'] = 'error';
                $data['message'] = $data['message'] ?? 'Sync ended before completing.';
            } else {
                $data['phase'] = $data['phase'] ?? 'complete';
            }
            $data['finished_at'] = now()->toDateTimeString();
            $data['updated_at'] = now()->toDateTimeString();
            @file_put_contents($path, json_encode($data));
        }
    }

    /**
     * If a manual or post-login trigger wrote `phase: starting`, convert it to `error`
     * when sync:run exits early (offline, missing token, etc.) so the UI never hangs at 0%.
     */
    protected function failStaleStartingProgress(string $message): void
    {
        $path = $this->getNativeStoragePath('sync_progress.json');
        if (!file_exists($path)) {
            return;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        if (is_array($data) && ($data['phase'] ?? null) === 'starting') {
            $data['phase'] = 'error';
            $data['message'] = $message;
            $data['finished_at'] = now()->toDateTimeString();
            $data['updated_at'] = now()->toDateTimeString();
            @file_put_contents($path, json_encode($data));
            \Illuminate\Support\Facades\Cache::put('sync_progress', $data, 3600);
        }
    }

    protected function humanTableName(string $table): string
    {
        return str_replace('_', ' ', $table);
    }

    /**
     * Gather local unsynced records and push them to the Live Server.
     */
    protected function pushLocalData()
    {
        $this->info("Gathering local records for Push in chunks...");
        $tableIndex = 0;
        $tablesTotal = count($this->tables);

        $pushChunk = max(50, min(self::PUSH_CHUNK, (int) config('services.sync_batch_size', self::PUSH_CHUNK)));
        $pushTimeout = max(60, (int) config('services.sync_http_timeout', 60) * 2);

        foreach ($this->tables as $tableName) {
            $tableIndex++;
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            $pushBatch = 0;
            // IMPORTANT: chunkById (keyset) instead of chunk (offset). The callback flips
            // is_synced=true, which shrinks the WHERE result set; with offset paging that
            // silently skipped every other chunk on large backlogs.
            DB::table($tableName)
                ->where('is_synced', false)
                ->chunkById($pushChunk, function ($unsyncedRecords) use ($tableName, $tableIndex, $tablesTotal, &$pushBatch, $pushTimeout) {
                    $pushBatch++;
                    $recordsArray = $unsyncedRecords->map(fn($r) => (array)$r)->toArray();
                    $this->attachForeignSyncIds($tableName, $recordsArray);
                    
                    $pushPayload = [$tableName => $recordsArray];
                    $recordsToMarkSynced = [$tableName => $unsyncedRecords->pluck('sync_id')->toArray()];

                    \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
                    // Push is the first half of the cycle (0–40%).
                    $percent = (int) min(40, round((($tableIndex - 1) / max(1, $tablesTotal)) * 40));
                    $this->writeSyncProgress([
                        'phase' => 'push',
                        'message' => 'Uploading local changes…',
                        'percent' => $percent,
                        'table' => $tableName,
                        'table_label' => $this->humanTableName($tableName),
                        'batch' => $pushBatch,
                        'tables_done' => max(0, $tableIndex - 1),
                        'tables_total' => $tablesTotal,
                        'records_in_batch' => count($recordsArray),
                        'is_initial' => false,
                        'updated_at' => now()->toDateTimeString(),
                    ]);
                    $this->line("Sending Push payload for {$tableName} (Chunk size: " . count($recordsArray) . ")...");

                    try {
                        $response = $this->httpWithRetry(fn() => $this->syncHttp()->withToken($this->syncToken)->timeout($pushTimeout)->post("{$this->liveServerUrl}/push", [
                            'sync_data' => $pushPayload
                        ]));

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
     *
     * @return array{ok: bool, error: ?string, records_pulled: int, tables_done: int, table: ?string, percent: int, is_initial: bool}
     */
    protected function pullRemoteData(): array
    {
        $this->info("Requesting Pull from Live Server in chunks...");
        $lastError = null;
        $lastTable = null;
        $lastPercent = 40;

        // Find the most recent sync time we know about to ask the server for what's new since then
        $lastSyncFile = $this->getNativeStoragePath('last_sync_time.txt');
        $lastSyncTime = file_exists($lastSyncFile) ? trim(file_get_contents($lastSyncFile)) : '2000-01-01 00:00:00';

        // Critical Safety: If core tables are empty locally (initial sync or fresh installation),
        // always force a full pull horizon so pre-existing cloud records are fully imported.
        try {
            // exists() instead of count(): O(1) instead of a full scan on large tables
            $isDatabaseEmpty = (!DB::table('patients')->exists() || !DB::table('tests')->exists());
            if ($isDatabaseEmpty) {
                $lastSyncTime = '2000-01-01 00:00:00';
                $this->info("Local database is missing core records (initial sync). Forcing full pull horizon (2000-01-01)...");
            }
        } catch (\Throwable $e) {
            $lastSyncTime = '2000-01-01 00:00:00';
        }

        // Resumable checkpoint: if a previous large pull was interrupted (network drop,
        // app closed), resume each table from its last committed cursor instead of
        // restarting the whole initial download.
        $checkpointFile = $this->getNativeStoragePath('pull_checkpoint.json');
        $checkpoint = file_exists($checkpointFile) ? (json_decode(file_get_contents($checkpointFile), true) ?: []) : [];
        if (($checkpoint['horizon'] ?? null) !== $lastSyncTime) {
            $checkpoint = ['horizon' => $lastSyncTime, 'server_time' => null, 'cursors' => [], 'done' => [], 'records_pulled' => 0];
        }
        $checkpoint['records_pulled'] = (int) ($checkpoint['records_pulled'] ?? 0);

        $globalServerTime = $checkpoint['server_time'] ?? null;
        $allSuccessful = true;
        $tablesTotal = count($this->tables);
        $isInitial = ($lastSyncTime === '2000-01-01 00:00:00');
        $doneCount = count($checkpoint['done'] ?? []);
        // Initial sync on shared hosting: smaller pages finish before PHP/proxy kill the request.
        $configuredBatch = max(50, min(1000, (int) config('services.sync_batch_size', 500)));
        $pullLimit = $isInitial
            ? min(self::PULL_CHUNK_INITIAL, $configuredBatch)
            : min(self::PULL_CHUNK, $configuredBatch);
        $pullTimeout = max(60, (int) config('services.sync_http_timeout', 60) * 2);

        foreach ($this->tables as $tableName) {
            if (!Schema::hasTable($tableName) || in_array($tableName, $checkpoint['done'] ?? [], true)) {
                continue;
            }
            $cursor = $checkpoint['cursors'][$tableName] ?? null;
            $legacyPaging = false;
            $page = 1;
            $tableRecords = 0;
            do {
                $hasMore = false;
                $this->line("Pulling {$tableName} batch {$page} (limit {$pullLimit})...");
                // Pull spans 40–99%: table completion is the coarse axis; batch # nudges within a table.
                $tableSpan = 59 / max(1, $tablesTotal);
                $withinTable = min(0.95, log(1 + $page) / log(50));
                $percent = (int) min(99, 40 + round(($doneCount * $tableSpan) + ($withinTable * $tableSpan)));
                $this->writeSyncProgress([
                    'phase' => 'pull',
                    'message' => $isInitial
                        ? 'Downloading laboratory records (large labs resume automatically if interrupted)…'
                        : 'Downloading updates from the cloud…',
                    'percent' => $percent,
                    'table' => $tableName,
                    'table_label' => $this->humanTableName($tableName),
                    'batch' => $page,
                    'tables_done' => $doneCount,
                    'tables_total' => $tablesTotal,
                    'records_in_batch' => 0,
                    'records_pulled' => (int) $checkpoint['records_pulled'],
                    'is_initial' => $isInitial,
                    'updated_at' => now()->toDateTimeString(),
                ]);
                try {
                    $buildParams = function () use ($lastSyncTime, $tableName, &$pullLimit, $page, $legacyPaging, $cursor) {
                        $params = [
                            'last_sync_time' => $lastSyncTime,
                            'table' => $tableName,
                            'limit' => $pullLimit,
                            'page' => $page,
                        ];
                        if ($legacyPaging) {
                            // old server: page numbers only
                        } elseif ($cursor) {
                            $params['cursor_time'] = $cursor['time'];
                            $params['cursor_id'] = $cursor['id'];
                        } else {
                            // First page: request keyset mode from the very start
                            $params['cursor_time'] = '1970-01-01 00:00:00';
                            $params['cursor_id'] = 0;
                        }
                        return $params;
                    };

                    $response = $this->httpWithRetry(
                        fn() => $this->syncHttp()->withToken($this->syncToken)->timeout($pullTimeout)
                            ->get("{$this->liveServerUrl}/pull", $buildParams()),
                        4,
                        function () use (&$pullLimit, $tableName) {
                            // Shared-host 504/timeout: shrink page size so the next attempt fits.
                            if ($pullLimit > self::PULL_CHUNK_MIN) {
                                $pullLimit = max(self::PULL_CHUNK_MIN, (int) floor($pullLimit / 2));
                                $this->warn("Reducing pull page size to {$pullLimit} for {$tableName} (shared-host resilience)…");
                            }
                        }
                    );

                    if ($response->successful() && $response->json('status') === 'success') {
                        $pullData = $response->json('sync_data', []);
                        $hasMore = (bool) $response->json('has_more', false);
                        $nextCursor = $response->json('next_cursor');

                        // Backward compatibility: older cloud servers don't know SyncSchema::OPTIONAL_TABLES
                        // and fall through to returning a multi-table blob with next_cursor=null. Skip cleanly.
                        $isOptional = in_array($tableName, SyncSchema::OPTIONAL_TABLES, true);
                        $isOlderServerFallback = is_array($pullData)
                            && !empty($pullData)
                            && (!array_key_exists($tableName, $pullData) || count($pullData) > 1);
                        if ($isOptional && $isOlderServerFallback) {
                            $this->warn("Cloud server does not yet support optional table {$tableName}; skipping.");
                            $hasMore = false;
                            break;
                        }

                        $batchCount = isset($pullData[$tableName]) ? count($pullData[$tableName]) : 0;
                        $tableRecords += $batchCount;
                        $checkpoint['records_pulled'] = (int) $checkpoint['records_pulled'] + $batchCount;
                        $lastPercent = $percent;
                        $lastTable = $tableName;

                        if ($globalServerTime === null) {
                            $globalServerTime = $response->json('server_time');
                            $checkpoint['server_time'] = $globalServerTime;
                        }

                        if (!empty($pullData)) {
                            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
                            $this->writeSyncProgress([
                                'phase' => 'pull',
                                'message' => $isInitial
                                    ? 'Downloading laboratory records (large labs resume automatically if interrupted)…'
                                    : 'Downloading updates from the cloud…',
                                'percent' => $percent,
                                'table' => $tableName,
                                'table_label' => $this->humanTableName($tableName),
                                'batch' => $page,
                                'tables_done' => $doneCount,
                                'tables_total' => $tablesTotal,
                                'records_in_batch' => $batchCount,
                                'records_pulled' => (int) $checkpoint['records_pulled'],
                                'is_initial' => $isInitial,
                                'updated_at' => now()->toDateTimeString(),
                            ]);
                            $this->mergePulledData($pullData);
                            // Defer heavy TinyMCE/media walks on huge initial pages — logos still pulled.
                            if ($isInitial && $batchCount >= self::PULL_CHUNK_INITIAL) {
                                $this->pullLocalFiles($pullData, true);
                            } else {
                                $this->pullLocalFiles($pullData, false);
                            }
                        }

                        if ($nextCursor) {
                            $cursor = $nextCursor;
                        } elseif ($hasMore) {
                            // Server too old to return a cursor: fall back to page numbers
                            $legacyPaging = true;
                            $cursor = null;
                        }
                        $checkpoint['cursors'][$tableName] = $cursor;
                        @file_put_contents($checkpointFile, json_encode($checkpoint));

                        $page++;
                    } else {
                        $status = $response->status();
                        $isOptional = in_array($tableName, SyncSchema::OPTIONAL_TABLES, true);
                        if ($isOptional && in_array($status, [400, 404, 422, 500], true)) {
                            $this->warn("Optional table {$tableName} unavailable on cloud (HTTP {$status}); skipping.");
                            $hasMore = false;
                            break;
                        }

                        // Gateway / host timeout: keep checkpoint and stop cleanly so next cycle resumes.
                        if (in_array($status, [408, 502, 503, 504], true) || $status === 0) {
                            $lastError = "Cloud server timed out on {$tableName} (HTTP {$status}). Will resume automatically.";
                            $this->warn("Pull of {$tableName} interrupted (HTTP {$status}). Checkpoint saved — will resume on next sync.");
                            if ($pullLimit > self::PULL_CHUNK_MIN) {
                                $pullLimit = max(self::PULL_CHUNK_MIN, (int) floor($pullLimit / 2));
                            }
                        } else {
                            $lastError = "Sync pull failed on {$tableName} (HTTP {$status}).";
                            $this->error("Failed to pull {$tableName}: " . $response->body());
                        }
                        $lastTable = $tableName;
                        $allSuccessful = false;
                        break;
                    }
                } catch (\Exception $e) {
                    $lastError = "Pull failed on {$tableName}: " . $e->getMessage();
                    $lastTable = $tableName;
                    $this->error("Failed to pull {$tableName} batch {$page}: " . $e->getMessage());
                    $this->warn('Checkpoint preserved — next sync will resume from the last successful cursor.');
                    $allSuccessful = false;
                    break;
                }
            } while ($hasMore);

            if (!$allSuccessful) {
                break; // Stop pulling further tables to maintain foreign key integrity
            }
            $checkpoint['done'][] = $tableName;
            $doneCount = count($checkpoint['done']);
            @file_put_contents($checkpointFile, json_encode($checkpoint));
            $this->info("Finished {$tableName} ({$tableRecords} records this run).");
        }

        if ($globalServerTime && $allSuccessful) {
            file_put_contents($this->getNativeStoragePath('last_sync_time.txt'), $globalServerTime);
            @unlink($checkpointFile);
            $this->info("Pull successful. Horizon timestamp updated to {$globalServerTime}.");
        } elseif (!$allSuccessful) {
            @file_put_contents($checkpointFile, json_encode($checkpoint));
            $this->warn('Pull incomplete — progress saved. Re-run sync to continue from checkpoint.');
        }

        // Self-heal any missing local branding/signature files (e.g. after a previous transient 404/network error).
        $this->syncMissingBrandingAndSignatures();

        return [
            'ok' => $allSuccessful,
            'error' => $lastError,
            'records_pulled' => (int) ($checkpoint['records_pulled'] ?? 0),
            'tables_done' => $doneCount,
            'table' => $lastTable,
            'percent' => $lastPercent,
            'is_initial' => $isInitial,
        ];
    }

    /**
     * HTTP client for cloud sync. TLS verification is on by default; set SYNC_SSL_VERIFY=false only for self-signed setups.
     */
    protected function syncHttp()
    {
        return Http::withOptions([
            'verify' => (bool) config('services.sync_ssl_verify', true),
        ]);
    }

    /**
     * Retry transient network / shared-host failures with exponential backoff.
     * Optional $onTransient runs before each retry (e.g. shrink pull page size on 504).
     */
    protected function httpWithRetry(callable $request, int $attempts = 3, ?callable $onTransient = null)
    {
        $delay = 1;
        for ($i = 1; ; $i++) {
            try {
                $response = $request();
                $status = $response->status();

                // Cloud rate limit hit: wait as instructed by the server, then retry.
                if ($status === 429 && $i < $attempts + 2) {
                    $retryAfter = (int) ($response->header('Retry-After') ?: $delay);
                    $wait = max(1, min($retryAfter, 60));
                    $this->warn("Cloud rate limit reached, retrying in {$wait}s...");
                    if ($onTransient) {
                        $onTransient($status);
                    }
                    sleep($wait);
                    continue;
                }

                // Shared hosting / proxy often returns these mid large-lab pull.
                if (in_array($status, [408, 502, 503, 504], true) && $i < $attempts) {
                    $this->warn("Transient HTTP {$status}, retrying in {$delay}s…");
                    if ($onTransient) {
                        $onTransient($status);
                    }
                    sleep($delay);
                    $delay = min(30, $delay * 2);
                    continue;
                }

                if ($response->successful() || $response->clientError() || $i >= $attempts) {
                    return $response;
                }

                if ($onTransient) {
                    $onTransient($status);
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                if ($i >= $attempts) {
                    throw $e;
                }
                $this->warn('Connection error, retrying in ' . $delay . 's…');
                if ($onTransient) {
                    $onTransient(0);
                }
            }
            sleep($delay);
            $delay = min(30, $delay * 2);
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

                // Bulk prefetch existing local rows + FK parents (avoids N+1 on large pages)
                $this->prefetchForeignKeys($tableName, $records);
                $existingBySyncId = [];
                $pageSyncIds = array_values(array_filter(array_map(fn($r) => ((array) $r)['sync_id'] ?? null, $records)));
                foreach (array_chunk(array_unique($pageSyncIds), 500) as $chunk) {
                    foreach (DB::table($tableName)->whereIn('sync_id', $chunk)->get() as $row) {
                        $existingBySyncId[$row->sync_id] = $row;
                    }
                }
                
                foreach ($records as $recordData) {
                    $recordData = (array)$recordData;
                    if (empty($recordData['sync_id']))
                        continue;

                    try {
                        $existingRecord = $existingBySyncId[$recordData['sync_id']] ?? null;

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
                                if ($newLab) {
                                    $cloudSig = is_string($cleanRecordData['license_signature'] ?? null) ? $cleanRecordData['license_signature'] : null;
                                    $effectiveSig = \App\Support\LicenseSigner::isAsymmetricSignature($cloudSig)
                                        ? $cloudSig
                                        : $newLab->generateLicenseSignature();
                                    DB::table($tableName)->where('id', $newLab->id)->update([
                                        'license_signature' => $effectiveSig,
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
                                    $cloudSig = is_string($cleanRecordData['license_signature'] ?? null) ? $cleanRecordData['license_signature'] : null;
                                    unset($cleanRecordData['license_signature']);
                                    DB::table($tableName)->where('sync_id', $cleanRecordData['sync_id'])->update($cleanRecordData);
                                    $updatedLab = \App\Models\Lab::where('sync_id', $cleanRecordData['sync_id'])->first();
                                    if ($updatedLab) {
                                        $effectiveSig = \App\Support\LicenseSigner::isAsymmetricSignature($cloudSig)
                                            ? $cloudSig
                                            : $updatedLab->generateLicenseSignature();
                                        DB::table($tableName)->where('id', $updatedLab->id)->update([
                                            'license_signature' => $effectiveSig,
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
                // SECURITY: Never auto-re-sign labs.license_signature here outside an actual cloud labs pull.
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
        $fileFields = ['logo_path', 'header_image_path', 'footer_image_path', 'signature_pad_path', 'signature_path', 'disk_path'];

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
                                $this->syncHttp()->withToken($this->syncToken)->timeout(60)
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
                                                $this->syncHttp()->withToken($this->syncToken)->timeout(60)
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
     * When $brandingOnly is true (large initial pages), skip TinyMCE note images so the
     * bulk record pull stays under shared-host time budgets; notes images catch up later.
     */
    protected function pullLocalFiles(array $pullData, bool $brandingOnly = false)
    {
        $fileFields = ['logo_path', 'header_image_path', 'footer_image_path', 'signature_pad_path', 'signature_path', 'disk_path'];

        foreach ($pullData as $tableName => $records) {
            foreach ($records as $record) {
                $recordArray = (array)$record;

                // Pull standard fields
                foreach ($fileFields as $field) {
                    if (!empty($recordArray[$field])) {
                        $this->downloadFileIfMissing($recordArray[$field]);
                    }
                }

                if ($brandingOnly) {
                    continue;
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

    /**
     * Retry downloading any lab branding images or staff signatures that are referenced
     * in local SQLite but missing on disk (for example after an earlier 404 or offline drop).
     */
    protected function syncMissingBrandingAndSignatures(): void
    {
        try {
            if (Schema::hasTable('labs')) {
                $labs = DB::table('labs')
                    ->select('logo_path', 'header_image_path', 'footer_image_path', 'signature_pad_path')
                    ->get();
                foreach ($labs as $lab) {
                    foreach (['logo_path', 'header_image_path', 'footer_image_path', 'signature_pad_path'] as $field) {
                        if (!empty($lab->{$field})) {
                            $this->downloadFileIfMissing($lab->{$field});
                        }
                    }
                }
            }

            if (Schema::hasTable('users')) {
                $signatures = DB::table('users')
                    ->whereNotNull('signature_path')
                    ->where('signature_path', '!=', '')
                    ->pluck('signature_path');
                foreach ($signatures as $sigPath) {
                    $this->downloadFileIfMissing($sigPath);
                }
            }

            // Catch up any TinyMCE images deferred during initial bulk pull of test_results.
            // Scans up to 250 results with notes per sync cycle (newest-first, persisted cursor)
            // so initial sync stays fast while 100% of historical note images download automatically.
            if (Schema::hasTable('test_results')) {
                $cursorFile = $this->getNativeStoragePath('tinymce_media_backfill_cursor.txt');
                $cursorVal = file_exists($cursorFile) ? trim((string) @file_get_contents($cursorFile)) : '';
                if ($cursorVal !== 'done') {
                    $query = \App\Models\TestResult::withoutGlobalScopes()
                        ->select(['id', 'lab_id', 'notes'])
                        ->whereNotNull('notes')
                        ->where('notes', '!=', '')
                        ->orderByDesc('id')
                        ->limit(250);
                    if ($cursorVal !== '' && ctype_digit($cursorVal)) {
                        $query->where('id', '<', (int) $cursorVal);
                    }

                    $batch = $query->get();
                    if ($batch->isEmpty()) {
                        @file_put_contents($cursorFile, 'done');
                    } else {
                        $downloaded = 0;
                        $hitLimit = false;
                        $lastProcessedId = null;
                        foreach ($batch as $testResult) {
                            $lastProcessedId = (int) $testResult->id;
                            if (empty($testResult->notes) || !str_contains($testResult->notes, 'tinymce_images')) {
                                continue;
                            }
                            if (preg_match_all('/<img[^>]+src=(["\'])(.*?)\1/i', $testResult->notes, $matches)) {
                                foreach ($matches[2] as $url) {
                                    if (!str_contains($url, 'tinymce_images')) {
                                        continue;
                                    }
                                    $parts = explode('storage/', $url);
                                    if (count($parts) > 1) {
                                        $relativePath = 'public/' . ltrim(end($parts), '/');
                                        $relativePath = str_replace('public/public/', 'public/', $relativePath);
                                        $this->downloadFileIfMissing($relativePath);
                                        $downloaded++;
                                        if ($downloaded >= 30) {
                                            $hitLimit = true;
                                            break 2;
                                        }
                                    }
                                }
                            }
                        }
                        if (!$hitLimit && $batch->count() < 250) {
                            @file_put_contents($cursorFile, 'done');
                        } elseif ($lastProcessedId !== null) {
                            @file_put_contents($cursorFile, (string) $lastProcessedId);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Missing branding/signature media backfill warning: ' . $e->getMessage());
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
                $response = $this->httpWithRetry(fn() => $this->syncHttp()->withToken($this->syncToken)->timeout(60)
                    ->get("{$this->liveServerUrl}/pull-media", ['path' => $path]));
                    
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
    protected function isOnline(?string &$error = null)
    {
        try {
            // Using Http to ping the Live Server directly is much more reliable on Windows
            // than fsockopen to Google on port 80, which is often blocked by firewalls.
            $this->syncHttp()->timeout(15)->get($this->liveServerUrl);
            return true;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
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