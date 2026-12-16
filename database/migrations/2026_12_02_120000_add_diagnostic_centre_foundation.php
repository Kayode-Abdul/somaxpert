<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            if (!Schema::hasColumn('tests', 'service_type')) {
                $table->string('service_type', 20)->default('lab')->after('department');
                $table->index('service_type');
            }
        });

        Schema::table('test_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('test_orders', 'service_type')) {
                $table->string('service_type', 20)->default('lab')->after('test_id');
                $table->index('service_type');
            }
            if (!Schema::hasColumn('test_orders', 'appointment_id')) {
                $table->foreignId('appointment_id')->nullable()->after('lab_id')
                    ->constrained('appointments')->nullOnDelete();
            }
        });

        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'order_number')) {
                $table->string('order_number')->nullable()->after('notes');
                $table->index('order_number');
            }
            if (!Schema::hasColumn('appointments', 'checked_in_at')) {
                $table->timestamp('checked_in_at')->nullable()->after('order_number');
            }
        });

        if (!Schema::hasTable('diagnostic_studies')) {
            Schema::create('diagnostic_studies', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();

                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->foreignId('test_order_id')->constrained('test_orders')->cascadeOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();

                $table->string('accession_number')->index();
                $table->string('service_type', 20); // imaging | ecg
                $table->string('modality', 20)->nullable(); // XR, US, CT, MRI, ECG, ...
                $table->string('body_part')->nullable();
                $table->string('priority', 20)->default('routine'); // routine|urgent|stat
                $table->string('status', 30)->default('scheduled');
                // scheduled|arrived|acquired|reporting|preliminary|final|cancelled

                $table->text('technique')->nullable();
                $table->longText('findings')->nullable();
                $table->longText('impression')->nullable();
                $table->text('clinical_history')->nullable();

                $table->timestamp('ordered_at')->nullable();
                $table->timestamp('acquired_at')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->timestamp('finalized_at')->nullable();
                $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();

                $table->timestamps();
                $table->softDeletes();

                $table->unique(['lab_id', 'accession_number']);
                $table->index(['lab_id', 'status']);
                $table->index(['lab_id', 'service_type', 'status']);
            });
        }

        // Backfill service_type from department / appointment-style names (additive; lab remains default).
        $this->backfillServiceTypes();
    }

    protected function backfillServiceTypes(): void
    {
        if (!Schema::hasColumn('tests', 'service_type')) {
            return;
        }

        $imagingLike = ['%x-ray%', '%xray%', '%radiolog%', '%ultrasound%', '%scan%', '%ct %', '%mri%', '%imaging%'];
        $ecgLike = ['%ecg%', '%ekg%', '%cardio%'];

        foreach ($imagingLike as $pattern) {
            DB::table('tests')
                ->where(function ($q) use ($pattern) {
                    $q->where('department', 'like', $pattern)
                        ->orWhere('test_name', 'like', $pattern);
                })
                ->update(['service_type' => 'imaging']);
        }

        foreach ($ecgLike as $pattern) {
            DB::table('tests')
                ->where(function ($q) use ($pattern) {
                    $q->where('department', 'like', $pattern)
                        ->orWhere('test_name', 'like', $pattern);
                })
                ->update(['service_type' => 'ecg']);
        }

        if (Schema::hasColumn('test_orders', 'service_type')) {
            $rows = DB::table('tests')->select('id', 'service_type')->get();
            foreach ($rows as $row) {
                DB::table('test_orders')
                    ->where('test_id', $row->id)
                    ->where(function ($q) {
                        $q->where('service_type', 'lab')->orWhereNull('service_type');
                    })
                    ->update(['service_type' => $row->service_type ?: 'lab']);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnostic_studies');

        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'checked_in_at')) {
                $table->dropColumn('checked_in_at');
            }
            if (Schema::hasColumn('appointments', 'order_number')) {
                $table->dropColumn('order_number');
            }
        });

        Schema::table('test_orders', function (Blueprint $table) {
            if (Schema::hasColumn('test_orders', 'appointment_id')) {
                $table->dropConstrainedForeignId('appointment_id');
            }
            if (Schema::hasColumn('test_orders', 'service_type')) {
                $table->dropColumn('service_type');
            }
        });

        Schema::table('tests', function (Blueprint $table) {
            if (Schema::hasColumn('tests', 'service_type')) {
                $table->dropColumn('service_type');
            }
        });
    }
};
