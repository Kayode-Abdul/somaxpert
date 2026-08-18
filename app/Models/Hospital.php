<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use App\Traits\HasLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\Auditable;

class Hospital extends Model
{
    use Syncable, SoftDeletes, Auditable;

    use HasFactory, HasLab;

    protected $fillable = [
        'lab_id',
        'name',
        'address',
        'email',
        'phone',
        'is_active',
        'receipt_blocked',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'receipt_blocked' => 'boolean',
    ];

    public function doctors()
    {
        return $this->hasMany(Doctor::class);
    }

    public function patients()
    {
        return $this->hasMany(Patient::class);
    }
}