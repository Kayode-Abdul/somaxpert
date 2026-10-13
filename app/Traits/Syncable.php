<?php

namespace App\Traits;

use Illuminate\Support\Str;

trait Syncable
{
    /**
     * Boot the Syncable trait for a model.
     *
     * @return void
     */
    public static function bootSyncable()
    {
        static::creating(function ($model) {
            if (empty($model->sync_id)) {
                $model->sync_id = (string)Str::uuid();
            }
            if (!isset($model->is_synced)) {
                $model->is_synced = false;
            }
            if (empty($model->last_modified_at)) {
                $model->last_modified_at = $model->freshTimestamp();
            }
        });

        static::updating(function ($model) {
            // When a model is updated locally, it is no longer synced with the live server
            // Only flip this if the update isn't explicitly coming from a Sync job
            if (!$model->isDirty('is_synced')) {
                $model->is_synced = false;
                $model->last_modified_at = $model->freshTimestamp();
            }
        });

        static::deleted(function ($model) {
            // For soft deletes, the updating event is bypassed. We need to manually mark it as unsynced
            // so the sync engine knows to push the deletion to the live server.
            if (method_exists($model, 'trashed') && $model->trashed()) {
                $model->newQuery()->where($model->getKeyName(), $model->getKey())
                    ->update([
                        'is_synced' => false,
                        'last_modified_at' => $model->freshTimestamp()
                    ]);
            }
        });
    }
}