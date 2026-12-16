<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InstrumentMessage extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'instrument_id',
        'filename',
        'source',
        'raw_payload',
        'status',
        'error_message',
        'parsed_count',
        'received_by',
        'received_at',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function instrument()
    {
        return $this->belongsTo(Instrument::class);
    }

    public function stagingResults()
    {
        return $this->hasMany(InstrumentStagingResult::class);
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
