<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\TamperEvident;
use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TestOrder extends Model
{
    use Syncable, SoftDeletes, TamperEvident;

    use HasFactory, Auditable, HasLab;

    protected $fillable = [
        'order_number',
        'patient_id',
        'patient_type',
        'test_id',
        'package_id',
        'package_sale_id',
        'service_type',
        'appointment_id',
        'hospital_id',
        'doctor_id',
        'hmo_id',
        'ordered_by',
        'ordered_at',
        'price',
        'amount_paid',
        'discount',
        'payment_status',
        'status',
        'notes',
        'lab_id',
        'sample_type',
        'selected_subtests',
        'discount_type',
    ];

    protected $casts = [
        'ordered_at' => 'datetime',
        'selected_subtests' => 'array',
        'price' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'discount' => 'decimal:2',
    ];

    protected $appends = ['balance', 'net_price'];

    public function setNotesAttribute($value): void
    {
        $this->attributes['notes'] = HtmlSanitizer::clean($value);
    }

    public function getBalanceAttribute()
    {
        if (array_key_exists('balance', $this->attributes) && $this->attributes['balance'] !== null) {
            return (float) $this->attributes['balance'];
        }
        $price = (float) ($this->price ?? $this->total_price ?? 0);
        $amountPaid = (float) ($this->amount_paid ?? $this->total_paid ?? 0);
        $discount = (float) ($this->discount ?? $this->total_discount ?? 0);
        return max(0, $price - $discount - $amountPaid);
    }

    public function getNetPriceAttribute()
    {
        $price = (float) ($this->price ?? $this->total_price ?? 0);
        $discount = (float) ($this->discount ?? $this->total_discount ?? 0);
        return max(0, $price - $discount);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }

    public function package()
    {
        return $this->belongsTo(LabPackage::class, 'package_id');
    }

    public function packageSale()
    {
        return $this->belongsTo(PackageSale::class, 'package_sale_id');
    }

    public function hospital()
    {
        return $this->belongsTo(Hospital::class);
    }

    public function hmo()
    {
        return $this->belongsTo(Hmo::class);
    }

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }

    public function orderedBy()
    {
        return $this->belongsTo(User::class , 'ordered_by');
    }

    public function result()
    {
        return $this->hasOne(TestResult::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    public function diagnosticStudy()
    {
        return $this->hasOne(DiagnosticStudy::class);
    }

    public function isLabService(): bool
    {
        return ($this->service_type ?? 'lab') === 'lab';
    }
}