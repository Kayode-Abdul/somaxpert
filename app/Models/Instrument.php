<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Instrument extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'name',
        'code',
        'department',
        'protocol',
        'watch_folder',
        'processed_folder',
        'connection_meta',
        'auto_promote',
        'is_active',
        'notes',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'auto_promote' => 'boolean',
        'connection_meta' => 'array',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function qcRuns()
    {
        return $this->hasMany(QcRun::class);
    }

    public function testMaps()
    {
        return $this->hasMany(InstrumentTestMap::class);
    }

    public function messages()
    {
        return $this->hasMany(InstrumentMessage::class);
    }
}
