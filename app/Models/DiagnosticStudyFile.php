<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasLab;
use App\Traits\Syncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class DiagnosticStudyFile extends Model
{
    use HasFactory, SoftDeletes, Syncable, HasLab, Auditable;

    protected $fillable = [
        'lab_id',
        'diagnostic_study_id',
        'file_type',
        'original_name',
        'disk_path',
        'mime_type',
        'size_bytes',
        'uploaded_by',
        'sync_id',
        'is_synced',
        'last_modified_at',
    ];

    protected $casts = [
        'is_synced' => 'boolean',
        'size_bytes' => 'integer',
        'last_modified_at' => 'datetime',
    ];

    protected $appends = ['url', 'is_viewable'];

    public function study()
    {
        return $this->belongsTo(DiagnosticStudy::class, 'diagnostic_study_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Prefer authenticated stream route (handles encryption); fall back to public disk URL.
     */
    public function getUrlAttribute(): ?string
    {
        if (!$this->disk_path || !$this->diagnostic_study_id || !$this->id) {
            return null;
        }

        try {
            return route('diagnostic-studies.files.view', [
                'diagnosticStudy' => $this->diagnostic_study_id,
                'file' => $this->id,
            ]);
        } catch (\Throwable $e) {
            return Storage::disk('public')->url($this->disk_path);
        }
    }

    public function getIsViewableAttribute(): bool
    {
        $type = strtolower((string) $this->file_type);
        if (in_array($type, ['image', 'pdf'], true)) {
            return true;
        }

        $mime = strtolower((string) $this->mime_type);
        return str_starts_with($mime, 'image/') || $mime === 'application/pdf';
    }
}
