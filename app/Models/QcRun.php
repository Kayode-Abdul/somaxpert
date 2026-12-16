<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcRun extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'instrument_id',
        'run_at',
        'performed_by',
        'status',
        'westgard_summary',
        'notes',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'run_at' => 'datetime',
        'westgard_summary' => 'array',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function instrument()
    {
        return $this->belongsTo(Instrument::class);
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function results()
    {
        return $this->hasMany(QcResult::class);
    }
}
