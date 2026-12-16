<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * All tables participating in cloud-offline sync
     */
    protected $tables = [
        'users',
        'patients',
        'test_categories',
        'tests',
        'test_orders',
        'test_results',
        'audit_logs',
        'appointments',
        'specimens',
        'payments',
        'labs',
        'departments',
        'hospitals',
        'doctors',
        'patient_classifications',
        'hmos',
        'test_hmo_prices',
        'test_hospital_prices',
        'expenses',
        'patient_wallet_transactions',
        'culture_isolates',
        'sensitivities',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            try {
                $indexes = Schema::getIndexes($tableName);
                $existingIndexNames = array_column($indexes, 'name');
            } catch (\Throwable $e) {
                $existingIndexNames = [];
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $existingIndexNames) {
                // 1. Index sync_id for O(1) UUID lookups during push/pull resolution
                $syncIdIndexName = "{$tableName}_sync_id_index";
                if (Schema::hasColumn($tableName, 'sync_id') && !in_array($syncIdIndexName, $existingIndexNames)) {
                    $table->index('sync_id', $syncIdIndexName);
                }

                // 2. Index is_synced for rapid retrieval of unsynced records
                $isSyncedIndexName = "{$tableName}_is_synced_index";
                if (Schema::hasColumn($tableName, 'is_synced') && !in_array($isSyncedIndexName, $existingIndexNames)) {
                    $table->index('is_synced', $isSyncedIndexName);
                }

                // 3. Index last_modified_at for incremental pull horizon queries
                $lastModifiedIndexName = "{$tableName}_last_modified_at_index";
                if (Schema::hasColumn($tableName, 'last_modified_at') && !in_array($lastModifiedIndexName, $existingIndexNames)) {
                    $table->index('last_modified_at', $lastModifiedIndexName);
                }

                // 4. Composite index on (lab_id, last_modified_at) for tenant-scoped pull queries
                $compositeIndexName = "{$tableName}_lab_id_last_modified_at_index";
                if (
                    Schema::hasColumn($tableName, 'lab_id') &&
                    Schema::hasColumn($tableName, 'last_modified_at') &&
                    !in_array($compositeIndexName, $existingIndexNames)
                ) {
                    $table->index(['lab_id', 'last_modified_at'], $compositeIndexName);
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            try {
                $indexes = Schema::getIndexes($tableName);
                $existingIndexNames = array_column($indexes, 'name');
            } catch (\Throwable $e) {
                $existingIndexNames = [];
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $existingIndexNames) {
                $syncIdIndexName = "{$tableName}_sync_id_index";
                if (in_array($syncIdIndexName, $existingIndexNames)) {
                    $table->dropIndex($syncIdIndexName);
                }

                $isSyncedIndexName = "{$tableName}_is_synced_index";
                if (in_array($isSyncedIndexName, $existingIndexNames)) {
                    $table->dropIndex($isSyncedIndexName);
                }

                $lastModifiedIndexName = "{$tableName}_last_modified_at_index";
                if (in_array($lastModifiedIndexName, $existingIndexNames)) {
                    $table->dropIndex($lastModifiedIndexName);
                }

                $compositeIndexName = "{$tableName}_lab_id_last_modified_at_index";
                if (in_array($compositeIndexName, $existingIndexNames)) {
                    $table->dropIndex($compositeIndexName);
                }
            });
        }
    }
};
