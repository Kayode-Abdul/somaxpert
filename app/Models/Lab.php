<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Syncable;

use Illuminate\Database\Eloquent\Model;

use App\Traits\Auditable;

class Lab extends Model
{
    use Syncable, SoftDeletes, Auditable, \App\Traits\HandlesImages;

    protected $fillable = [
        'name',
        'slug',
        'order_prefix',
        'sample_prefix',
        'email',
        'phone',
        'address',
        'logo_path',
        'header_image_path',
        'footer_image_path',
        'pdf_margin_top',
        'pdf_margin_bottom',
        'web_margin_top',
        'web_margin_bottom',
        'is_active',
        'subscription_status',
        'payment_method',
        'expires_at',
        'sync_url',
        'currency',
        'hidden_signature_departments',
        'license_signature',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
        'pdf_margin_top' => 'decimal:2',
        'pdf_margin_bottom' => 'decimal:2',
        'web_margin_top' => 'decimal:2',
        'web_margin_bottom' => 'decimal:2',
        'hidden_signature_departments' => 'array',
    ];

    protected $appends = ['logo_url', 'header_url', 'footer_url'];
    
    public function getHeaderBase64Attribute()
    {
        return $this->imageToBase64($this->header_image_path);
    }

    public function getFooterBase64Attribute()
    {
        return $this->imageToBase64($this->footer_image_path);
    }

    public function getLogoUrlAttribute()
    {
        return $this->logo_path ? asset('storage/' . $this->logo_path) : null;
    }

    public function getHeaderUrlAttribute()
    {
        return $this->header_image_path ? asset('storage/' . $this->header_image_path) : null;
    }

    public function getFooterUrlAttribute()
    {
        return $this->footer_image_path ? asset('storage/' . $this->footer_image_path) : null;
    }

    /**
     * Generate a cryptographic signature for the laboratory's expiration date.
     */
    public function generateLicenseSignature()
    {
        $expiresStr = $this->expires_at ? $this->expires_at->format('Y-m-d H:i:s') : 'null';
        $payload = $this->id . '|' . $expiresStr;
        return hash_hmac('sha256', $payload, config('app.key'));
    }

    /**
     * Verify if the local SQLite database has been tampered with.
     */
    public function isSignatureValid()
    {
        // If there's no signature yet, auto-sign valid active unexpired subscription
        if (empty($this->license_signature)) {
            if ($this->is_active && (!$this->expires_at || !$this->expires_at->isPast())) {
                $sig = $this->generateLicenseSignature();
                $this->license_signature = $sig;
                try {
                    \Illuminate\Support\Facades\DB::table('labs')
                        ->where('id', $this->id)
                        ->update(['license_signature' => $sig]);
                } catch (\Throwable $e) {}
                return true;
            }
            return false;
        }
        
        return hash_equals($this->license_signature, $this->generateLicenseSignature());
    }

    public function isExpired()
    {
        // If running in the Desktop App (NativePHP), aggressively verify the signature to prevent SQLite tampering
        if (env('NATIVEPHP_RUNNING', false)) {
            if (!$this->isSignatureValid()) {
                return true; // Treat as expired if tampered
            }
        }

        return $this->expires_at && $this->expires_at->isPast();
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('is_active')->withTimestamps();
    }

    public function accessKeys()
    {
        return $this->hasMany(AccessKey::class);
    }
}