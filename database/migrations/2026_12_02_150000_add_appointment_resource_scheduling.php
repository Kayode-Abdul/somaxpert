<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('appointments')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'resource_id')) {
                $table->unsignedBigInteger('resource_id')->nullable()->after('test_id');
                $table->index(['resource_id', 'scheduled_at']);
            }
        });

        if (Schema::hasTable('diagnostic_resources') && Schema::hasColumn('appointments', 'resource_id')) {
            Schema::table('appointments', function (Blueprint $table) {
                try {
                    $table->foreign('resource_id')
                        ->references('id')
                        ->on('diagnostic_resources')
                        ->nullOnDelete();
                } catch (\Throwable $e) {
                    // already constrained
                }
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('appointments') || !Schema::hasColumn('appointments', 'resource_id')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table) {
            try {
                $table->dropForeign(['resource_id']);
            } catch (\Throwable $e) {
                // ignore
            }
            $table->dropIndex(['resource_id', 'scheduled_at']);
            $table->dropColumn('resource_id');
        });
    }
};
