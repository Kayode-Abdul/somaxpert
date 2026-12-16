<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiagnosticResource extends Model
{
    use HasFactory, SoftDeletes, Syncable, HasLab, Auditable;

    protected $fillable = [
        'lab_id',
        'name',
        'resource_type',
        'modality',
        'location',
        'is_active',
        'notes',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_synced' => 'boolean',
        'last_modified_at' => 'datetime',
    ];

    public function studies()
    {
        return $this->hasMany(DiagnosticStudy::class, 'resource_id');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class, 'resource_id');
    }
}
