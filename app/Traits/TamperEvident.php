<?php

namespace App\Traits;

use App\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;

trait TamperEvident
{
    public static function bootTamperEvident()
    {
        static::created(function ($model) {
            $model->recordLedgerEntry('INSERT');
        });

        static::updated(function ($model) {
            $model->recordLedgerEntry('UPDATE');
        });

        static::deleted(function ($model) {
            $model->recordLedgerEntry('DELETE');
        });
    }

    protected function recordLedgerEntry($action)
    {
        $tableName = $this->getTable();
        $recordId = $this->getKey();
        
        // We use DB::table to fetch exact raw string values from the database,
        // avoiding Eloquent's type casting which causes hash mismatches during verification.
        if ($action === 'DELETE') {
            $attributes = [];
        } else {
            $dbRow = DB::table($tableName)->where($this->getKeyName(), $recordId)->first();
            $attributes = $dbRow ? (array) $dbRow : $this->getAttributes();
        }
        
        $attributes = \Illuminate\Support\Arr::except($attributes, ['is_synced', 'last_modified_at', 'sync_id']);
        ksort($attributes);
        $payload = json_encode($attributes);
        
        $recordHash = hash('sha256', $payload);

        DB::transaction(function () use ($tableName, $recordId, $action, $recordHash) {
            // Lock the ledger entries to prevent race conditions while fetching the latest hash
            $lastEntry = LedgerEntry::lockForUpdate()->latest('id')->first();
            $previousHash = $lastEntry ? $lastEntry->signature : null;

            // Generate HMAC signature using the APP_KEY
            $signaturePayload = $previousHash . $recordHash . $action . $tableName . $recordId;
            $signature = hash_hmac('sha256', $signaturePayload, config('app.key'));

            LedgerEntry::create([
                'table_name' => $tableName,
                'record_id' => $recordId,
                'action' => $action,
                'record_hash' => $recordHash,
                'previous_hash' => $previousHash,
                'signature' => $signature,
            ]);
        });
    }
}
