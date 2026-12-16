<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('labs', function (Blueprint $table) {
            if (!Schema::hasColumn('labs', 'qc_block_verify_on_fail')) {
                $table->boolean('qc_block_verify_on_fail')->default(false)->after('signatory_rules');
            }
        });

        if (!Schema::hasTable('instruments')) {
            Schema::create('instruments', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->string('name');
                $table->string('code')->nullable();
                $table->string('department')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('qc_materials')) {
            Schema::create('qc_materials', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('test_id')->constrained('tests')->cascadeOnDelete();
                $table->string('name');
                $table->string('level', 10)->default('L1'); // L1|L2|L3
                $table->string('analyte_name')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'test_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('qc_lots')) {
            Schema::create('qc_lots', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('qc_material_id')->constrained('qc_materials')->cascadeOnDelete();
                $table->string('lot_number');
                $table->date('expires_at')->nullable();
                $table->decimal('mean', 14, 4)->nullable();
                $table->decimal('sd', 14, 4)->nullable();
                $table->decimal('min_value', 14, 4)->nullable();
                $table->decimal('max_value', 14, 4)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'qc_material_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('qc_runs')) {
            Schema::create('qc_runs', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('instrument_id')->nullable()->constrained('instruments')->nullOnDelete();
                $table->timestamp('run_at')->useCurrent();
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('accepted'); // accepted|warning|rejected
                $table->json('westgard_summary')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'run_at']);
                $table->index(['lab_id', 'status']);
            });
        }

        if (!Schema::hasTable('qc_results')) {
            Schema::create('qc_results', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('qc_run_id')->constrained('qc_runs')->cascadeOnDelete();
                $table->foreignId('qc_lot_id')->constrained('qc_lots')->cascadeOnDelete();
                $table->decimal('measured_value', 14, 4);
                $table->decimal('z_score', 14, 4)->nullable();
                $table->json('flags')->nullable();
                $table->string('rule_status', 20)->default('pass'); // pass|warn|fail
                $table->string('comment')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'qc_lot_id']);
                $table->index(['qc_run_id', 'rule_status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_results');
        Schema::dropIfExists('qc_runs');
        Schema::dropIfExists('qc_lots');
        Schema::dropIfExists('qc_materials');
        Schema::dropIfExists('instruments');

        Schema::table('labs', function (Blueprint $table) {
            if (Schema::hasColumn('labs', 'qc_block_verify_on_fail')) {
                $table->dropColumn('qc_block_verify_on_fail');
            }
        });
    }
};
