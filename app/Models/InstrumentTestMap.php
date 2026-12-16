<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InstrumentTestMap extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'instrument_id',
        'assay_code',
        'test_id',
        'subtest_key',
        'units_override',
        'is_active',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function instrument()
    {
        return $this->belongsTo(Instrument::class);
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }
}
