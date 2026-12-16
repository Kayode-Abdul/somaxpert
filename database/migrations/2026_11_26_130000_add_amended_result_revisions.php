<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('test_results', function (Blueprint $table) {
            if (!Schema::hasColumn('test_results', 'revision')) {
                $table->unsignedInteger('revision')->default(1)->after('printed_at');
            }
            if (!Schema::hasColumn('test_results', 'is_amended')) {
                $table->boolean('is_amended')->default(false)->after('revision');
            }
            if (!Schema::hasColumn('test_results', 'amendment_reason')) {
                $table->text('amendment_reason')->nullable()->after('is_amended');
            }
            if (!Schema::hasColumn('test_results', 'amended_at')) {
                $table->timestamp('amended_at')->nullable()->after('amendment_reason');
            }
            if (!Schema::hasColumn('test_results', 'amended_by')) {
                $table->foreignId('amended_by')->nullable()->after('amended_at')->constrained('users')->nullOnDelete();
            }
        });

        if (!Schema::hasTable('test_result_revisions')) {
            Schema::create('test_result_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('test_result_id')->constrained('test_results')->cascadeOnDelete();
                $table->unsignedInteger('revision');
                $table->longText('result_value')->nullable();
                $table->json('subtest_results')->nullable();
                $table->json('sensitivities')->nullable();
                $table->json('culture_isolates')->nullable();
                $table->string('reference_range')->nullable();
                $table->string('units')->nullable();
                $table->boolean('is_abnormal')->default(false);
                $table->boolean('is_critical')->default(false);
                $table->longText('notes')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('printed_at')->nullable();
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('reason');
                $table->foreignId('amended_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('amended_at')->useCurrent();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['test_result_id', 'revision']);
                $table->index(['lab_id', 'test_result_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_result_revisions');

        Schema::table('test_results', function (Blueprint $table) {
            foreach (['amended_by', 'amended_at', 'amendment_reason', 'is_amended', 'revision'] as $col) {
                if (Schema::hasColumn('test_results', $col)) {
                    if ($col === 'amended_by') {
                        $table->dropConstrainedForeignId('amended_by');
                    } else {
                        $table->dropColumn($col);
                    }
                }
            }
        });
    }
};
