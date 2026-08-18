<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Traits\Auditable;

class AccessKey extends Model
{
    use Auditable;

    protected $fillable = [
        'key',
        'lab_id',
        'duration_days',
        'is_activated',
        'activated_at',
        'expires_at',
        'created_by',
        'is_for_sale',
        'price',
        'plan_name',
    ];

    protected $casts = [
        'is_activated' => 'boolean',
        'is_for_sale' => 'boolean',
        'price' => 'decimal:2',
        'activated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function lab()
    {
        return $this->belongsTo(Lab::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
