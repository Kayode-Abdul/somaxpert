<?php

namespace App\Models;

use App\Casts\LabEncrypted;
use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TestResultRevision extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'test_result_id',
        'revision',
        'result_value',
        'subtest_results',
        'sensitivities',
        'culture_isolates',
        'reference_range',
        'units',
        'is_abnormal',
        'is_critical',
        'notes',
        'verified_by',
        'verified_at',
        'printed_at',
        'entered_by',
        'reason',
        'amended_by',
        'amended_at',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'revision' => 'integer',
        'subtest_results' => 'array',
        'sensitivities' => 'array',
        'culture_isolates' => 'array',
        'is_abnormal' => 'boolean',
        'is_critical' => 'boolean',
        'verified_at' => 'datetime',
        'printed_at' => 'datetime',
        'amended_at' => 'datetime',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
        'result_value' => LabEncrypted::class,
        'notes' => LabEncrypted::class,
    ];

    public function testResult()
    {
        return $this->belongsTo(TestResult::class);
    }

    public function amendedBy()
    {
        return $this->belongsTo(User::class, 'amended_by');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
