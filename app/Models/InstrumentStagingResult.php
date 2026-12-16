<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InstrumentStagingResult extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'instrument_message_id',
        'instrument_id',
        'sample_id',
        'order_number',
        'assay_code',
        'test_id',
        'subtest_key',
        'result_value',
        'units',
        'test_order_id',
        'specimen_id',
        'match_status',
        'status',
        'reject_reason',
        'promoted_result_id',
        'reviewed_by',
        'reviewed_at',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function message()
    {
        return $this->belongsTo(InstrumentMessage::class, 'instrument_message_id');
    }

    public function instrument()
    {
        return $this->belongsTo(Instrument::class);
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }

    public function testOrder()
    {
        return $this->belongsTo(TestOrder::class);
    }

    public function specimen()
    {
        return $this->belongsTo(Specimen::class);
    }

    public function promotedResult()
    {
        return $this->belongsTo(TestResult::class, 'promoted_result_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
