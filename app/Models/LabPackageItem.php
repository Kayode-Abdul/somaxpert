<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use App\Traits\TamperEvident;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LabPackageItem extends Model
{
    use Syncable, SoftDeletes, TamperEvident;
    use HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'lab_package_id',
        'test_id',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function package()
    {
        return $this->belongsTo(LabPackage::class, 'lab_package_id');
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }
}
