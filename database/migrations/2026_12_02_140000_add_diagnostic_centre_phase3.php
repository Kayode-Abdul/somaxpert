<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('diagnostic_studies', function (Blueprint $table) {
            if (!Schema::hasColumn('diagnostic_studies', 'contrast_used')) {
                $table->boolean('contrast_used')->default(false)->after('clinical_history');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'contrast_agent')) {
                $table->string('contrast_agent')->nullable()->after('contrast_used');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'contrast_volume_ml')) {
                $table->decimal('contrast_volume_ml', 8, 2)->nullable()->after('contrast_agent');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'radiation_dose_mgy')) {
                $table->decimal('radiation_dose_mgy', 10, 3)->nullable()->after('contrast_volume_ml');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'resource_id')) {
                $table->unsignedBigInteger('resource_id')->nullable()->after('appointment_id');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'share_token')) {
                $table->string('share_token', 64)->nullable()->unique()->after('finalized_by');
            }
            if (!Schema::hasColumn('diagnostic_studies', 'share_expires_at')) {
                $table->timestamp('share_expires_at')->nullable()->after('share_token');
            }
        });

        if (!Schema::hasTable('diagnostic_resources')) {
            Schema::create('diagnostic_resources', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->string('name');
                $table->string('resource_type', 30)->default('room'); // room|machine|device
                $table->string('modality', 20)->nullable(); // XR, US, CT, MRI, ECG
                $table->string('location')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'resource_type', 'is_active']);
            });
        }

        if (!Schema::hasTable('diagnostic_study_files')) {
            Schema::create('diagnostic_study_files', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('diagnostic_study_id')->constrained('diagnostic_studies')->cascadeOnDelete();
                $table->string('file_type', 30)->default('image'); // image|ecg|dicom|pdf|other
                $table->string('original_name');
                $table->string('disk_path');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('size_bytes')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['diagnostic_study_id', 'file_type']);
            });
        }

        if (Schema::hasTable('diagnostic_studies') && Schema::hasTable('diagnostic_resources')) {
            Schema::table('diagnostic_studies', function (Blueprint $table) {
                // Add FK only if not already constrained
                try {
                    $table->foreign('resource_id')->references('id')->on('diagnostic_resources')->nullOnDelete();
                } catch (\Throwable $e) {
                    // ignore if already exists
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnostic_study_files');
        Schema::dropIfExists('diagnostic_resources');

        Schema::table('diagnostic_studies', function (Blueprint $table) {
            foreach ([
                'contrast_used',
                'contrast_agent',
                'contrast_volume_ml',
                'radiation_dose_mgy',
                'resource_id',
                'share_token',
                'share_expires_at',
            ] as $col) {
                if (Schema::hasColumn('diagnostic_studies', $col)) {
                    if ($col === 'resource_id') {
                        try {
                            $table->dropForeign(['resource_id']);
                        } catch (\Throwable $e) {
                        }
                    }
                    $table->dropColumn($col);
                }
            }
        });
    }
};
