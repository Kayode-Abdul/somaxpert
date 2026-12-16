<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcResult extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'qc_run_id',
        'qc_lot_id',
        'measured_value',
        'z_score',
        'flags',
        'rule_status',
        'comment',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'measured_value' => 'decimal:4',
        'z_score' => 'decimal:4',
        'flags' => 'array',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function run()
    {
        return $this->belongsTo(QcRun::class, 'qc_run_id');
    }

    public function lot()
    {
        return $this->belongsTo(QcLot::class, 'qc_lot_id');
    }
}
