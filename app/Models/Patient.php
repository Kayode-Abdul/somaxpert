<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Support\Str;

use App\Traits\HasLab;

use App\Casts\LabEncrypted;

class Patient extends Model
{
    use Syncable, SoftDeletes;

    use HasFactory, Auditable, HasLab;

    protected static function booted()
    {
        static::creating(function ($patient) {
            if (!$patient->patient_id) {
                // Generate PAT-XXXX per lab (other labs may reuse the same sequence).
                $labId = $patient->lab_id ?: (auth()->user()->lab_id ?? null);
                $isSqlite = $patient->getConnection()->getDriverName() === 'sqlite';
                $orderExpr = $isSqlite
                    ? 'CAST(SUBSTR(patient_id, 5) AS INTEGER) DESC'
                    : 'CAST(SUBSTRING(patient_id, 5) AS UNSIGNED) DESC';

                $lastPatient = static::withoutGlobalScopes()
                    ->when($labId, fn ($q) => $q->where('lab_id', $labId))
                    ->where('patient_id', 'LIKE', 'PAT-%')
                    ->orderByRaw($orderExpr)
                    ->first();

                $sequence = $lastPatient
                    ? intval(substr($lastPatient->patient_id, 4)) + 1
                    : 1;

                $id = 'PAT-' . str_pad($sequence, 4, '0', STR_PAD_LEFT);

                while (
                    static::withoutGlobalScopes()
                        ->when($labId, fn ($q) => $q->where('lab_id', $labId))
                        ->where('patient_id', $id)
                        ->exists()
                ) {
                    $sequence++;
                    $id = 'PAT-' . str_pad($sequence, 4, '0', STR_PAD_LEFT);
                }

                $patient->patient_id = $id;
            }

        });

        static::saving(function (Patient $patient) {
            $labId = $patient->lab_id ? (int) $patient->lab_id : (auth()->user()->lab_id ?? null);

            if ($patient->isDirty('phone') || ($patient->phone && empty($patient->phone_hash))) {
                $patient->phone_hash = LabEncrypted::blindIndex($patient->phone, $labId ? (int) $labId : null);
            }

            if ($patient->isDirty('email') || ($patient->email && empty($patient->email_hash))) {
                $patient->email_hash = LabEncrypted::blindIndex($patient->email, $labId ? (int) $labId : null);
            }
        });
    }


    protected $appends = ['age'];

    public function getAgeAttribute()
    {
        if (!$this->date_of_birth) return 'N/A';
        try {
            $dob = \Carbon\Carbon::parse($this->date_of_birth);
            $diff = $dob->diff(now());

            $years = $diff->y;
            $months = $diff->m;
            $days = $diff->d;

            if ($years > 0) {
                return $months > 0 ? $years . ' Yrs ' . $months . ' Mos' : $years . ' Yrs';
            }
            if ($months > 0) {
                return $days > 0 ? $months . ' Mos ' . $days . ' Days' : $months . ' Mos';
            }
            if ($days > 0) return $days . ' Days';
            return 'Newborn';
        } catch (\Throwable $e) {
            return 'N/A';
        }
    }

    protected $fillable = [
        'patient_type',
        'patient_id',
        'title',
        'first_name',
        'last_name',
        'other_names',
        'email',
        'phone',
        'date_of_birth',
        'sex',
        'address',
        'city',
        'state',
        'nationality',
        'blood_group',
        'genotype',
        'occupation',
        'marital_status',
        'next_of_kin',
        'next_of_kin_phone',
        'guardian_phone',
        'height',
        'weight',
        'bmi',
        'hospital_id',
        'doctor_id',
        'hmo_id',
        'hmo_type',
        'patient_classification_id',
        'age_group',
        'age_weeks',
        'age_days',
        'is_active',
        'wallet_balance',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'height' => 'decimal:2',
        'weight' => 'decimal:2',
        'bmi' => 'decimal:2',
        'wallet_balance' => 'decimal:2',
        
        'phone' => LabEncrypted::class,
        'email' => LabEncrypted::class,
        'address' => LabEncrypted::class,
        'date_of_birth' => LabEncrypted::class,
        'next_of_kin' => LabEncrypted::class,
        'next_of_kin_phone' => LabEncrypted::class,
        'guardian_phone' => LabEncrypted::class,
    ];

    public function testOrders()
    {
        return $this->hasMany(TestOrder::class);
    }

    public function walletTransactions()
    {
        return $this->hasMany(PatientWalletTransaction::class)->latest();
    }

    public function hospital()
    {
        return $this->belongsTo(Hospital::class);
    }

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }

    public function hmo()
    {
        return $this->belongsTo(Hmo::class);
    }

    public function classification()
    {
        return $this->belongsTo(PatientClassification::class , 'patient_classification_id');
    }
}