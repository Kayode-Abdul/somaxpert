<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes that keep desktop SQLite (70k+ rows) responsive for order create
 * search, patient history, and grouped result lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->index(['lab_id', 'is_active', 'first_name'], 'patients_lab_active_name_idx');
            $table->index(['lab_id', 'patient_id'], 'patients_lab_patient_id_idx');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->index(['lab_id', 'is_active', 'is_group', 'test_name'], 'tests_lab_active_group_name_idx');
            $table->index(['lab_id', 'test_code'], 'tests_lab_code_idx');
        });

        Schema::table('test_orders', function (Blueprint $table) {
            $table->index(['lab_id', 'order_number'], 'test_orders_lab_order_number_idx');
            $table->index(['lab_id', 'patient_id', 'ordered_at'], 'test_orders_lab_patient_ordered_idx');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex('patients_lab_active_name_idx');
            $table->dropIndex('patients_lab_patient_id_idx');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropIndex('tests_lab_active_group_name_idx');
            $table->dropIndex('tests_lab_code_idx');
        });

        Schema::table('test_orders', function (Blueprint $table) {
            $table->dropIndex('test_orders_lab_order_number_idx');
            $table->dropIndex('test_orders_lab_patient_ordered_idx');
        });
    }
};
