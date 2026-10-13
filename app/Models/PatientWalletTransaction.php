<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasLab;

class PatientWalletTransaction extends Model
{
    use HasLab, \App\Traits\Syncable;

    protected $fillable = [
        'patient_id',
        'amount',
        'type',
        'order_number',
        'notes',
        'processed_by',
        'lab_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function processedByUser()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
