<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign-key and list-page indexes required for desktop SQLite at scale.
 *
 * Unlike MySQL, SQLite does not auto-index foreignId()->constrained() columns.
 * Without these indexes, correlated EXISTS/JOIN queries on synced labs
 * (15k+ test_orders, 12k+ test_results, 130k+ audit_logs) degrade into O(N*M)
 * scans and stall the single-threaded Windows PHP server.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('test_results')) {
            Schema::table('test_results', function (Blueprint $table) {
                $table->index(['test_order_id', 'deleted_at'], 'test_results_order_deleted_idx');
                $table->index(['lab_id', 'created_at'], 'test_results_lab_created_idx');
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->index(['test_order_id', 'deleted_at'], 'payments_order_deleted_idx');
                $table->index(['lab_id', 'created_at'], 'payments_lab_created_idx');
                $table->index(['lab_id', 'payment_date'], 'payments_lab_date_idx');
            });
        }

        if (Schema::hasTable('specimens')) {
            Schema::table('specimens', function (Blueprint $table) {
                $table->index(['test_order_id', 'deleted_at'], 'specimens_order_deleted_idx');
                $table->index(['lab_id', 'created_at'], 'specimens_lab_created_idx');
            });
        }

        if (Schema::hasTable('test_orders')) {
            Schema::table('test_orders', function (Blueprint $table) {
                $table->index(['lab_id', 'ordered_at'], 'test_orders_lab_ordered_idx');
                $table->index(['lab_id', 'created_at'], 'test_orders_lab_created_idx');
                $table->index(['lab_id', 'status', 'ordered_at'], 'test_orders_lab_status_ordered_idx');
                $table->index(['test_id'], 'test_orders_test_id_idx');
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index(['lab_id', 'created_at'], 'audit_logs_lab_created_idx');
                $table->index(['created_at'], 'audit_logs_created_idx');
            });
        }

        if (Schema::hasTable('patients')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->index(['lab_id', 'created_at'], 'patients_lab_created_idx');
            });
        }

        if (Schema::hasTable('diagnostic_studies')) {
            Schema::table('diagnostic_studies', function (Blueprint $table) {
                $table->index(['test_order_id'], 'diag_studies_order_idx');
                $table->index(['lab_id', 'ordered_at'], 'diag_studies_lab_ordered_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('test_results')) {
            Schema::table('test_results', function (Blueprint $table) {
                $table->dropIndex('test_results_order_deleted_idx');
                $table->dropIndex('test_results_lab_created_idx');
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropIndex('payments_order_deleted_idx');
                $table->dropIndex('payments_lab_created_idx');
                $table->dropIndex('payments_lab_date_idx');
            });
        }

        if (Schema::hasTable('specimens')) {
            Schema::table('specimens', function (Blueprint $table) {
                $table->dropIndex('specimens_order_deleted_idx');
                $table->dropIndex('specimens_lab_created_idx');
            });
        }

        if (Schema::hasTable('test_orders')) {
            Schema::table('test_orders', function (Blueprint $table) {
                $table->dropIndex('test_orders_lab_ordered_idx');
                $table->dropIndex('test_orders_lab_created_idx');
                $table->dropIndex('test_orders_lab_status_ordered_idx');
                $table->dropIndex('test_orders_test_id_idx');
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex('audit_logs_lab_created_idx');
                $table->dropIndex('audit_logs_created_idx');
            });
        }

        if (Schema::hasTable('patients')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->dropIndex('patients_lab_created_idx');
            });
        }

        if (Schema::hasTable('diagnostic_studies')) {
            Schema::table('diagnostic_studies', function (Blueprint $table) {
                $table->dropIndex('diag_studies_order_idx');
                $table->dropIndex('diag_studies_lab_ordered_idx');
            });
        }
    }
};

