<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('specimens', function (Blueprint $table) {
            $table->dropUnique(['sample_id']);
            $table->index('sample_id');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['patient_id']);
            $table->index('patient_id');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropUnique(['test_code']);
            $table->index('test_code');
        });

        Schema::table('test_categories', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->index('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('test_categories', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->unique('name');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropIndex(['test_code']);
            $table->unique('test_code');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['patient_id']);
            $table->unique('patient_id');
        });

        Schema::table('specimens', function (Blueprint $table) {
            $table->dropIndex(['sample_id']);
            $table->unique('sample_id');
        });
    }
};
