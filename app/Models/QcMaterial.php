<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcMaterial extends Model
{
    use Syncable, SoftDeletes, HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'test_id',
        'name',
        'level',
        'analyte_name',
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

    public function test()
    {
        return $this->belongsTo(Test::class);
    }

    public function lots()
    {
        return $this->hasMany(QcLot::class);
    }
}
