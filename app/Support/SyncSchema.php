<?php

namespace App\Support;

/**
 * Single source of truth for desktop <-> cloud synchronization order and FK mappings.
 * Used by both App\Http\Controllers\Api\SyncController (cloud) and App\Console\Commands\RunSyncEngine (desktop).
 */
class SyncSchema
{
    /**
     * Tables synchronized in topological dependency order (parents before children).
     * Core LIMS tables run first so desktop installs remain backward-compatible with
     * older cloud servers; newer optional module tables run after core sync.
     *
     * @var list<string>
     */
    public const TABLES = [
        // 1. Core / Independent Tables
        'labs',
        'departments',
        'test_categories',
        'patient_classifications',
        'hmos',
        'hospitals',
        'doctors',
        'users',
        'tests',
        'lab_packages',

        // 2. Depends on 1
        'patients',
        'test_hmo_prices',
        'test_hospital_prices',
        'lab_package_items',
        'expenses',

        // 3. Depends on 2 (Orders & Transactions)
        'diagnostic_resources',
        'package_sales',
        'appointments',
        'test_orders',
        'patient_wallet_transactions',
        'diagnostic_studies',
        'diagnostic_study_files',

        // 4. Depends on 3 (Results, Specimens, Payments)
        'specimens',
        'test_results',
        'payments',

        // 5. Microbiology / Culture (Depends on test_results)
        'culture_isolates',
        'sensitivities',

        // 6. Audit Logs
        'audit_logs',

        // 7. Extended / Newer Module Tables (skipped gracefully if cloud server is on an older release)
        'roles',
        'instruments',
        'qc_materials',
        'instrument_test_maps',
        'qc_lots',
        'qc_runs',
        'qc_results',
        'critical_alerts',
        'test_result_revisions',
    ];

    /**
     * Newer module tables that an older cloud server may not recognize yet.
     * RunSyncEngine skips these gracefully instead of aborting the whole sync cycle.
     *
     * @var list<string>
     */
    public const OPTIONAL_TABLES = [
        'roles',
        'instruments',
        'qc_materials',
        'instrument_test_maps',
        'qc_lots',
        'qc_runs',
        'qc_results',
        'critical_alerts',
        'test_result_revisions',
    ];

    /**
     * Foreign key definitions for cross-database sync_id translation.
     *
     * @var array<string, array<string, string>>
     */
    public const FOREIGN_KEY_MAP = [
        'doctors' => [
            'hospital_id' => 'hospitals',
        ],
        'tests' => [
            'category_id' => 'test_categories',
            'parent_id' => 'tests',
        ],
        'patients' => [
            'hospital_id' => 'hospitals',
            'doctor_id' => 'doctors',
            'hmo_id' => 'hmos',
            'patient_classification_id' => 'patient_classifications',
        ],
        'test_hmo_prices' => [
            'test_id' => 'tests',
            'hmo_id' => 'hmos',
        ],
        'test_hospital_prices' => [
            'test_id' => 'tests',
            'hospital_id' => 'hospitals',
        ],
        'lab_package_items' => [
            'lab_package_id' => 'lab_packages',
            'test_id' => 'tests',
        ],
        'package_sales' => [
            'lab_package_id' => 'lab_packages',
            'patient_id' => 'patients',
        ],
        'appointments' => [
            'patient_id' => 'patients',
            'test_id' => 'tests',
            'resource_id' => 'diagnostic_resources',
        ],
        'test_orders' => [
            'patient_id' => 'patients',
            'test_id' => 'tests',
            'package_id' => 'lab_packages',
            'package_sale_id' => 'package_sales',
            'ordered_by' => 'users',
            'hospital_id' => 'hospitals',
            'doctor_id' => 'doctors',
            'hmo_id' => 'hmos',
            'appointment_id' => 'appointments',
        ],
        'diagnostic_studies' => [
            'patient_id' => 'patients',
            'test_order_id' => 'test_orders',
            'appointment_id' => 'appointments',
            'resource_id' => 'diagnostic_resources',
            'reported_by' => 'users',
            'finalized_by' => 'users',
        ],
        'diagnostic_study_files' => [
            'diagnostic_study_id' => 'diagnostic_studies',
            'uploaded_by' => 'users',
        ],
        'test_results' => [
            'test_order_id' => 'test_orders',
            'verified_by' => 'users',
            'entered_by' => 'users',
            'amended_by' => 'users',
        ],
        'critical_alerts' => [
            'test_result_id' => 'test_results',
            'detected_by' => 'users',
            'acknowledged_by' => 'users',
        ],
        'test_result_revisions' => [
            'test_result_id' => 'test_results',
            'verified_by' => 'users',
            'entered_by' => 'users',
            'amended_by' => 'users',
        ],
        'specimens' => [
            'test_order_id' => 'test_orders',
            'collected_by' => 'users',
        ],
        'payments' => [
            'test_order_id' => 'test_orders',
            'processed_by' => 'users',
        ],
        'patient_wallet_transactions' => [
            'patient_id' => 'patients',
            'processed_by' => 'users',
        ],
        'qc_materials' => [
            'test_id' => 'tests',
        ],
        'qc_lots' => [
            'qc_material_id' => 'qc_materials',
        ],
        'qc_runs' => [
            'instrument_id' => 'instruments',
            'performed_by' => 'users',
        ],
        'qc_results' => [
            'qc_run_id' => 'qc_runs',
            'qc_lot_id' => 'qc_lots',
        ],
        'instrument_test_maps' => [
            'instrument_id' => 'instruments',
            'test_id' => 'tests',
        ],
        'audit_logs' => [
            'user_id' => 'users',
        ],
    ];
}
