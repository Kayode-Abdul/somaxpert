<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('instruments', function (Blueprint $table) {
            if (!Schema::hasColumn('instruments', 'protocol')) {
                $table->string('protocol', 20)->default('file')->after('department'); // file|csv|astm|hl7
            }
            if (!Schema::hasColumn('instruments', 'watch_folder')) {
                $table->string('watch_folder')->nullable()->after('protocol');
            }
            if (!Schema::hasColumn('instruments', 'processed_folder')) {
                $table->string('processed_folder')->nullable()->after('watch_folder');
            }
            if (!Schema::hasColumn('instruments', 'connection_meta')) {
                $table->json('connection_meta')->nullable()->after('processed_folder');
            }
            if (!Schema::hasColumn('instruments', 'auto_promote')) {
                $table->boolean('auto_promote')->default(false)->after('connection_meta');
            }
        });

        if (!Schema::hasTable('instrument_test_maps')) {
            Schema::create('instrument_test_maps', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('instrument_id')->constrained('instruments')->cascadeOnDelete();
                $table->string('assay_code');
                $table->foreignId('test_id')->constrained('tests')->cascadeOnDelete();
                $table->string('subtest_key')->nullable();
                $table->string('units_override')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['instrument_id', 'assay_code', 'subtest_key']);
            });
        }

        if (!Schema::hasTable('instrument_messages')) {
            Schema::create('instrument_messages', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('instrument_id')->nullable()->constrained('instruments')->nullOnDelete();
                $table->string('filename')->nullable();
                $table->string('source', 40)->default('upload'); // upload|watch|desktop
                $table->longText('raw_payload');
                $table->string('status', 20)->default('pending'); // pending|parsed|error|partial|done
                $table->text('error_message')->nullable();
                $table->unsignedInteger('parsed_count')->default(0);
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'status']);
            });
        }

        if (!Schema::hasTable('instrument_staging_results')) {
            Schema::create('instrument_staging_results', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('instrument_message_id')->constrained('instrument_messages')->cascadeOnDelete();
                $table->foreignId('instrument_id')->nullable()->constrained('instruments')->nullOnDelete();
                $table->string('sample_id')->nullable()->index();
                $table->string('order_number')->nullable()->index();
                $table->string('assay_code')->nullable();
                $table->foreignId('test_id')->nullable()->constrained('tests')->nullOnDelete();
                $table->string('subtest_key')->nullable();
                $table->string('result_value');
                $table->string('units')->nullable();
                $table->foreignId('test_order_id')->nullable()->constrained('test_orders')->nullOnDelete();
                $table->foreignId('specimen_id')->nullable()->constrained('specimens')->nullOnDelete();
                $table->string('match_status', 30)->default('unmatched'); // unmatched|matched|ambiguous
                $table->string('status', 20)->default('pending'); // pending|promoted|rejected|ignored
                $table->text('reject_reason')->nullable();
                $table->foreignId('promoted_result_id')->nullable()->constrained('test_results')->nullOnDelete();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instrument_staging_results');
        Schema::dropIfExists('instrument_messages');
        Schema::dropIfExists('instrument_test_maps');

        Schema::table('instruments', function (Blueprint $table) {
            foreach (['auto_promote', 'connection_meta', 'processed_folder', 'watch_folder', 'protocol'] as $col) {
                if (Schema::hasColumn('instruments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
