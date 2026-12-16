<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            if (!Schema::hasColumn('tests', 'critical_low')) {
                $table->decimal('critical_low', 14, 4)->nullable()->after('units');
            }
            if (!Schema::hasColumn('tests', 'critical_high')) {
                $table->decimal('critical_high', 14, 4)->nullable()->after('critical_low');
            }
            if (!Schema::hasColumn('tests', 'critical_note')) {
                $table->string('critical_note', 500)->nullable()->after('critical_high');
            }
        });

        Schema::table('test_results', function (Blueprint $table) {
            if (!Schema::hasColumn('test_results', 'is_critical')) {
                $table->boolean('is_critical')->default(false)->after('is_abnormal');
            }
        });

        if (!Schema::hasTable('critical_alerts')) {
            Schema::create('critical_alerts', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('test_result_id')->constrained('test_results')->cascadeOnDelete();
                $table->string('test_name')->nullable();
                $table->string('analyte')->nullable();
                $table->string('result_value');
                $table->string('flag', 1); // L | H
                $table->decimal('critical_low', 14, 4)->nullable();
                $table->decimal('critical_high', 14, 4)->nullable();
                $table->timestamp('detected_at')->useCurrent();
                $table->foreignId('detected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notified_to')->nullable();
                $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('ack_note')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['lab_id', 'acknowledged_at']);
                $table->index(['test_result_id', 'acknowledged_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('critical_alerts');

        Schema::table('test_results', function (Blueprint $table) {
            if (Schema::hasColumn('test_results', 'is_critical')) {
                $table->dropColumn('is_critical');
            }
        });

        Schema::table('tests', function (Blueprint $table) {
            foreach (['critical_note', 'critical_high', 'critical_low'] as $col) {
                if (Schema::hasColumn('tests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
