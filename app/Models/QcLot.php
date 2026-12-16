<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcLot extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'qc_material_id',
        'lot_number',
        'expires_at',
        'mean',
        'sd',
        'min_value',
        'max_value',
        'is_active',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'expires_at' => 'date',
        'mean' => 'decimal:4',
        'sd' => 'decimal:4',
        'min_value' => 'decimal:4',
        'max_value' => 'decimal:4',
        'is_active' => 'boolean',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function material()
    {
        return $this->belongsTo(QcMaterial::class, 'qc_material_id');
    }

    public function results()
    {
        return $this->hasMany(QcResult::class);
    }
}
