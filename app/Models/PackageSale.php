<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use App\Traits\TamperEvident;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PackageSale extends Model
{
    use Syncable, SoftDeletes, TamperEvident;
    use HasFactory, Auditable, HasLab;

    protected $fillable = [
        'lab_id',
        'lab_package_id',
        'patient_id',
        'order_number',
        'price',
        'discount',
        'amount_paid',
        'payment_status',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'discount' => 'decimal:2',
        'amount_paid' => 'decimal:2',
    ];

    public function package()
    {
        return $this->belongsTo(LabPackage::class, 'lab_package_id');
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function testOrders()
    {
        return $this->hasMany(TestOrder::class, 'package_sale_id');
    }
}
