<?php

namespace App\Services;

use App\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LedgerVerificationService
{
    public function verify()
    {
        $entries = LedgerEntry::orderBy('id', 'asc')->get();
        
        $previousHash = null;

        foreach ($entries as $entry) {
            // Verify signature chain
            $signaturePayload = $previousHash . $entry->record_hash . $entry->action . $entry->table_name . $entry->record_id;
            $expectedSignature = hash_hmac('sha256', $signaturePayload, config('app.key'));

            if ($expectedSignature !== $entry->signature) {
                $this->lockSystem('Blockchain signature mismatch on entry ID ' . $entry->id);
                return false;
            }

            $previousHash = $entry->signature;
        }

        // Verify Data Integrity with actual tables
        $latestEntries = DB::table('ledger_entries')
            ->select('table_name', 'record_id', DB::raw('MAX(id) as max_id'))
            ->groupBy('table_name', 'record_id')
            ->get();

        foreach ($latestEntries as $latest) {
            $entry = LedgerEntry::find($latest->max_id);
            $modelClass = '\\App\\Models\\' . Str::studly(Str::singular($entry->table_name));
            
            if (!class_exists($modelClass)) {
                continue; // Skip if model doesn't exist
            }

            $model = $modelClass::withTrashed()->find($entry->record_id); // Include soft deletes as they might be legitimate "DELETES"
            
            if ($entry->action === 'DELETE') {
                // If it's a soft delete, the record might still exist, but we should consider the hash of its deleted state.
                // If it was hard deleted, $model will be null.
                if ($model && !$model->trashed()) {
                    $this->lockSystem("Record ID {$entry->record_id} in {$entry->table_name} was deleted in ledger but still active in DB.");
                    return false;
                }
            } else {
                if (!$model) {
                    $this->lockSystem("Record ID {$entry->record_id} in {$entry->table_name} exists in ledger but was hard-deleted from DB.");
                    return false;
                }
                
                $dbRow = DB::table($entry->table_name)->where('id', $entry->record_id)->first();
                $attributes = (array) $dbRow;
                $attributes = \Illuminate\Support\Arr::except($attributes, ['is_synced', 'last_modified_at', 'sync_id']);
                ksort($attributes);
                $encodedAttributes = json_encode($attributes);
                $currentHash = hash('sha256', $encodedAttributes);
                
                if ($currentHash !== $entry->record_hash) {
                    $this->lockSystem("Data tampering detected in {$entry->table_name} for Record ID {$entry->record_id}.");
                    return false;
                }
            }
        }

        return true;
    }

    public function lockSystem($reason)
    {
        Log::critical('SYSTEM LOCKED: ' . $reason);
        @file_put_contents(storage_path('framework/system.lock'), (string) $reason);

        // Also persist lock inside the database so simply deleting storage/framework/system.lock
        // in %APPDATA% cannot silently unlock a tampered desktop instance.
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('system_settings')) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => 'system_tamper_lock'],
                    ['value' => (string) $reason, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        } catch (\Throwable $e) {
            // File lock already written above
        }
    }

    public static function isSystemLocked()
    {
        if (file_exists(storage_path('framework/system.lock'))) {
            return true;
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('system_settings')) {
                $dbLock = DB::table('system_settings')->where('key', 'system_tamper_lock')->value('value');
                if (is_string($dbLock) && trim($dbLock) !== '') {
                    @file_put_contents(storage_path('framework/system.lock'), $dbLock);
                    return true;
                }
            }
        } catch (\Throwable $e) {
            // Ignore pre-migration startup
        }

        return false;
    }

    public static function getLockReason()
    {
        if (file_exists(storage_path('framework/system.lock'))) {
            return file_get_contents(storage_path('framework/system.lock'));
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('system_settings')) {
                $dbLock = DB::table('system_settings')->where('key', 'system_tamper_lock')->value('value');
                if (is_string($dbLock) && trim($dbLock) !== '') {
                    return $dbLock;
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return null;
    }
}
