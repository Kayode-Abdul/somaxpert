<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiagnosticStudy extends Model
{
    use HasFactory, SoftDeletes, Syncable, HasLab, Auditable;

    public const SERVICE_IMAGING = 'imaging';
    public const SERVICE_ECG = 'ecg';

    public const STATUSES = [
        'scheduled',
        'arrived',
        'acquired',
        'reporting',
        'preliminary',
        'final',
        'cancelled',
    ];

    protected $fillable = [
        'lab_id',
        'patient_id',
        'test_order_id',
        'appointment_id',
        'accession_number',
        'service_type',
        'modality',
        'body_part',
        'priority',
        'status',
        'technique',
        'findings',
        'impression',
        'clinical_history',
        'contrast_used',
        'contrast_agent',
        'contrast_volume_ml',
        'radiation_dose_mgy',
        'resource_id',
        'ordered_at',
        'acquired_at',
        'reported_at',
        'finalized_at',
        'reported_by',
        'finalized_by',
        'share_token',
        'share_expires_at',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'is_synced' => 'boolean',
        'contrast_used' => 'boolean',
        'contrast_volume_ml' => 'decimal:2',
        'radiation_dose_mgy' => 'decimal:3',
        'ordered_at' => 'datetime',
        'acquired_at' => 'datetime',
        'reported_at' => 'datetime',
        'finalized_at' => 'datetime',
        'share_expires_at' => 'datetime',
        'last_modified_at' => 'datetime',
    ];

    protected $hidden = [
        'share_token',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function testOrder()
    {
        return $this->belongsTo(TestOrder::class);
    }

    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    public function reportedBy()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function finalizedBy()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function files()
    {
        return $this->hasMany(DiagnosticStudyFile::class);
    }

    public function resource()
    {
        return $this->belongsTo(DiagnosticResource::class, 'resource_id');
    }

    public function isLabAdjacent(): bool
    {
        return false;
    }

    public function isFinal(): bool
    {
        return $this->status === 'final';
    }

    public function hasValidShareLink(): bool
    {
        return $this->share_token
            && $this->share_expires_at
            && $this->share_expires_at->isFuture();
    }
}
