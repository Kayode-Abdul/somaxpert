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
        'signature_pad_path',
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
        'signatory_rules',
        'qc_block_verify_on_fail',
        'show_amended_indicator',
        'license_signature',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'qc_block_verify_on_fail' => 'boolean',
        'show_amended_indicator' => 'boolean',
        'expires_at' => 'datetime',
        'pdf_margin_top' => 'decimal:2',
        'pdf_margin_bottom' => 'decimal:2',
        'web_margin_top' => 'decimal:2',
        'web_margin_bottom' => 'decimal:2',
        'hidden_signature_departments' => 'array',
        'signatory_rules' => 'array',
    ];

    /**
     * Whether patient-facing / printed reports should show the Amended banner.
     * Amendment history is always retained regardless of this display flag.
     */
    public function showsAmendedIndicator(): bool
    {
        // Null-safe for pre-migration rows / partial sync payloads.
        return $this->show_amended_indicator !== false;
    }

    /**
     * Resolve single vs dual report signatory mode for a department name.
     * signatory_rules shape:
     * { "default_mode": "single"|"dual", "departments": [{ "name": "Microbiology", "mode": "dual" }] }
     */
    public function signatoryModeForDepartment(?string $departmentName): string
    {
        $rules = is_array($this->signatory_rules) ? $this->signatory_rules : [];
        $default = strtolower((string) ($rules['default_mode'] ?? 'single'));
        if (!in_array($default, ['single', 'dual'], true)) {
            $default = 'single';
        }

        if (!$departmentName || empty($rules['departments']) || !is_array($rules['departments'])) {
            return $default;
        }

        foreach ($rules['departments'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (strcasecmp((string) ($row['name'] ?? ''), $departmentName) === 0) {
                $mode = strtolower((string) ($row['mode'] ?? $default));
                return in_array($mode, ['single', 'dual'], true) ? $mode : $default;
            }
        }

        return $default;
    }

    protected $appends = ['logo_url', 'header_url', 'footer_url', 'signature_pad_url'];

    protected static function booted()
    {
        static::saved(function () {
            \App\Casts\LabEncrypted::flushCache();
        });

        static::deleted(function () {
            \App\Casts\LabEncrypted::flushCache();
        });

        // Every new laboratory gets a default Admin role with all permissions.
        static::created(function (Lab $lab) {
            try {
                \App\Support\LabPermissions::ensureAdminRoleTemplate($lab);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to seed Admin role for lab '.$lab->id.': '.$e->getMessage());
            }
        });
    }

    public function getHeaderBase64Attribute()
    {
        return $this->imageToBase64($this->header_image_path);
    }

    public function getFooterBase64Attribute()
    {
        return $this->imageToBase64($this->footer_image_path);
    }

    public function getSignaturePadUrlAttribute()
    {
        return $this->storagePublicUrl($this->signature_pad_path);
    }

    /**
     * Prefer root-relative URLs so local/desktop previews work even when APP_URL
     * points at production. Cache-bust after re-upload so Settings/report previews refresh.
     */
    protected function storagePublicUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $url = '/storage/' . ltrim(str_replace('\\', '/', $path), '/');
        $version = $this->updated_at?->timestamp ?? null;

        return $version ? ($url . '?v=' . $version) : $url;
    }

    public function getLogoUrlAttribute()
    {
        return $this->storagePublicUrl($this->logo_path);
    }

    public function getHeaderUrlAttribute()
    {
        return $this->storagePublicUrl($this->header_image_path);
    }

    public function getFooterUrlAttribute()
    {
        return $this->storagePublicUrl($this->footer_image_path);
    }

    /**
     * Generate a cryptographic signature for the laboratory's license state.
     * Uses Ed25519 on the cloud when configured; otherwise local DPAPI-protected HMAC.
     */
    public function generateLicenseSignature(): string
    {
        return \App\Support\LicenseSigner::signCloudEd25519($this)
            ?? \App\Support\LicenseSigner::signLocalHmac($this);
    }

    /**
     * Strictly verify if the local SQLite lab license has been tampered with.
     * Never auto-re-signs missing or invalid signatures.
     */
    public function isSignatureValid(): bool
    {
        return \App\Support\LicenseSigner::verify($this);
    }

    public function isExpired(): bool
    {
        // On desktop, strictly enforce cryptographic license signature to block SQLite tampering.
        if (\App\Support\DesktopRuntime::isDesktop()) {
            if (!$this->isSignatureValid()) {
                return true; // Treat as expired if tampered or unsigned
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