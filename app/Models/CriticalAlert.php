<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CriticalAlert extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'test_result_id',
        'test_name',
        'analyte',
        'result_value',
        'flag',
        'critical_low',
        'critical_high',
        'detected_at',
        'detected_by',
        'notified_to',
        'acknowledged_by',
        'acknowledged_at',
        'ack_note',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'critical_low' => 'decimal:4',
        'critical_high' => 'decimal:4',
        'detected_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function testResult()
    {
        return $this->belongsTo(TestResult::class);
    }

    public function detectedBy()
    {
        return $this->belongsTo(User::class, 'detected_by');
    }

    public function acknowledgedBy()
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('acknowledged_at');
    }

    public function isOpen(): bool
    {
        return $this->acknowledged_at === null;
    }
}
