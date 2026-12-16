<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasLab;
use App\Traits\Auditable;

use App\Casts\LabEncrypted;

class TestResult extends Model
{
    use Syncable, SoftDeletes;

    use HasFactory, HasLab, Auditable;

    protected $fillable = [
        'test_order_id',
        'result_value',
        'subtest_results',
        'sensitivities',
        'result_type',
        'reference_range',
        'units',
        'is_abnormal',
        'is_critical',
        'verified_by',
        'entered_by',
        'verified_at',
        'notes',
        'lab_id',
        'culture_isolates',
        'printed_at',
        'revision',
        'is_amended',
        'amendment_reason',
        'amended_at',
        'amended_by',
    ];

    protected $casts = [
        'is_abnormal' => 'boolean',
        'is_critical' => 'boolean',
        'is_amended' => 'boolean',
        'revision' => 'integer',
        'verified_at' => 'datetime',
        'printed_at' => 'datetime',
        'amended_at' => 'datetime',
        'subtest_results' => 'array',
        'sensitivities' => 'array',
        'culture_isolates' => 'array',
        
        'result_value' => LabEncrypted::class,
        'notes' => LabEncrypted::class,
    ];

    public function testOrder()
    {
        return $this->belongsTo(TestOrder::class);
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class , 'verified_by');
    }

    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function criticalAlerts()
    {
        return $this->hasMany(CriticalAlert::class);
    }

    public function openCriticalAlerts()
    {
        return $this->hasMany(CriticalAlert::class)->whereNull('acknowledged_at');
    }

    public function revisions()
    {
        return $this->hasMany(TestResultRevision::class)->orderByDesc('revision');
    }

    public function amendedBy()
    {
        return $this->belongsTo(User::class, 'amended_by');
    }

    public function isLockedForEdit(): bool
    {
        return $this->verified_at !== null || $this->printed_at !== null;
    }
}