<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use Illuminate\Database\Eloquent\Model;
use App\Models\Patient;
use App\Models\Test;
use App\Traits\HasLab; // Added this line
use Illuminate\Database\Eloquent\Factories\HasFactory; // Added this line for HasFactory

use App\Traits\Auditable;

class Appointment extends Model
{
    use Syncable, SoftDeletes, Auditable;

    use HasFactory, HasLab; // Modified this line
    protected $fillable = [
        'patient_id',
        'test_id',
        'resource_id',
        'appointment_type',
        'doctor_name',
        'department',
        'scheduled_at',
        'duration',
        'status',
        'notes',
        'order_number',
        'checked_in_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'duration' => 'integer',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }

    public function resource()
    {
        return $this->belongsTo(DiagnosticResource::class, 'resource_id');
    }

    public function diagnosticStudies()
    {
        return $this->hasMany(DiagnosticStudy::class);
    }

    public function testOrders()
    {
        return $this->hasMany(TestOrder::class);
    }

    public function isCheckedIn(): bool
    {
        return !empty($this->order_number) || $this->status === 'checked_in';
    }
}
