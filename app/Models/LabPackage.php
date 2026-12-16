<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use App\Traits\TamperEvident;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LabPackage extends Model
{
    use Syncable, SoftDeletes, TamperEvident;
    use HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'code',
        'name',
        'description',
        'price_walk_in',
        'price_hmo',
        'price_doctor_referred',
        'is_active',
    ];

    protected $casts = [
        'price_walk_in' => 'decimal:2',
        'price_hmo' => 'decimal:2',
        'price_doctor_referred' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(LabPackageItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function tests()
    {
        return $this->belongsToMany(Test::class, 'lab_package_items', 'lab_package_id', 'test_id')
            ->withPivot(['id', 'sort_order', 'lab_id'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    public function sales()
    {
        return $this->hasMany(PackageSale::class, 'lab_package_id');
    }
}
