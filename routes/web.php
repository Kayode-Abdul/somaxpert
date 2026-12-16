<?php

use App\Http\Controllers\DesktopSyncStatusController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\StorageMediaController;
use App\Http\Controllers\SyncLoadTestController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicSiteController::class, 'welcome']);

// Public sitemap for marketing / download landing only (auth app is noindex).
Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');

// Serve storage files when the public/storage symlink is missing (common on
// shared hosting) or blocked (NativePHP). Decrypts desktop-encrypted media.
// Auth required so PHI media is not anonymously fetchable on the cloud.
// NOTE: filesystems local/public disks must keep serve=false so Laravel's
// built-in ServeFile does not steal this URI and 403 unsigned image requests.
Route::get('/storage/{path}', [StorageMediaController::class, 'show'])
    ->middleware('auth')
    ->where('path', '.*');

Route::get('/desktop-welcome', [PublicSiteController::class, 'desktopWelcome'])
    ->name('desktop-welcome');

// Public referrer share links for imaging/ECG reports (token + expiry gated).
Route::get('/shared/studies/{token}', [\App\Http\Controllers\DiagnosticStudyShareController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('diagnostic-studies.shared');
Route::get('/shared/studies/{token}/pdf', [\App\Http\Controllers\DiagnosticStudyShareController::class, 'pdf'])
    ->middleware('throttle:20,1')
    ->name('diagnostic-studies.shared.pdf');
Route::get('/shared/studies/{token}/files/{file}', [\App\Http\Controllers\DiagnosticStudyFileController::class, 'sharedView'])
    ->middleware('throttle:60,1')
    ->name('diagnostic-studies.shared.file');

// Public WhatsApp share downloads (no auth — link is the capability).
Route::get('/pdfs/{file}', [PublicSiteController::class, 'publicPdf'])
    ->middleware('throttle:60,1')
    ->where('file', '[A-Za-z0-9._-]+')
    ->name('public.pdfs');

Route::get('/purchase-key', [\App\Http\Controllers\Auth\RegisteredUserController::class, 'purchaseShow'])
    ->name('purchase-key.show');
Route::post('/purchase-key/checkout', [\App\Http\Controllers\Auth\RegisteredUserController::class, 'purchaseCheckout'])
    ->middleware('throttle:auth-sensitive')
    ->name('purchase-key.checkout');

Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard/test-patient-count', [\App\Http\Controllers\DashboardController::class, 'getTestPatientCount'])
    ->middleware(['auth', 'verified'])->name('dashboard.test-patient-count');

Route::middleware('auth')->group(function () {
    // Receipt Print/Download (auth required — order numbers are not secrets)
    Route::get('test-orders/batch/{orderNumber}/receipt', [\App\Http\Controllers\TestOrderController::class, 'generateReceipt'])
        ->middleware('throttle:30,1')
        ->name('test-orders.receipt')->where('orderNumber', '.*');
    Route::get('test-orders/batch/{orderNumber}/receipt/view', [\App\Http\Controllers\TestOrderController::class, 'viewReceipt'])
        ->middleware('throttle:30,1')
        ->name('test-orders.receipt-view')->where('orderNumber', '.*');

    // OTP Verification
    Route::post('/otp/send', [\App\Http\Controllers\Auth\OtpVerificationController::class, 'send'])
        ->middleware('throttle:otp')
        ->name('otp.send');
    Route::post('/otp/verify', [\App\Http\Controllers\Auth\OtpVerificationController::class, 'verify'])
        ->middleware('throttle:otp')
        ->name('otp.verify');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/lab-logo', [ProfileController::class, 'updateLabLogo'])->name('profile.lab-logo.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Lab Settings & Switcher
    // POST (not PATCH-only): multipart header/footer uploads with _method=PATCH are
    // frequently blocked as 403 by shared-host ModSecurity / WAF rules.
    Route::get('/lab-settings', [\App\Http\Controllers\Lab\LabSettingsController::class, 'edit'])->name('lab.settings.edit');
    Route::match(['post', 'patch'], '/lab-settings', [\App\Http\Controllers\Lab\LabSettingsController::class, 'update'])
        ->name('lab.settings.update');
    Route::post('/lab-switch/{lab}', [\App\Http\Controllers\Lab\LabSwitcherController::class, 'switch'])->name('lab.switch');

    // Manual Background Sync Trigger & Lightweight Status API (Desktop Only)
    Route::post('/sync/trigger', [DesktopSyncStatusController::class, 'trigger'])->name('sync.trigger');
    Route::get('/sync/status', [DesktopSyncStatusController::class, 'status'])->name('sync.status');

    // Super Admin Routes
    Route::middleware('can:access-super-admin')->prefix('super-admin')->name('super-admin.')->group(
        function () {
            Route::get('/dashboard', [\App\Http\Controllers\SuperAdmin\DashboardController::class, 'index'])->name('dashboard');
            Route::resource('labs', \App\Http\Controllers\SuperAdmin\LabController::class);
            Route::resource('access-keys', \App\Http\Controllers\SuperAdmin\AccessKeyController::class);
            Route::post('labs/{lab}/verify-payment', [\App\Http\Controllers\SuperAdmin\DashboardController::class, 'verifyPayment'])->name('labs.verify-payment');
            Route::get('settings', [\App\Http\Controllers\SuperAdmin\SettingController::class, 'index'])->name('settings.index');
            Route::post('settings', [\App\Http\Controllers\SuperAdmin\SettingController::class, 'update'])->name('settings.update');
        }
    );

    // Laboratory Routes (Subscription Protected)
    Route::middleware('lab.subscription')->group(
        function () {
            Route::get('patients/search', [\App\Http\Controllers\PatientController::class, 'search'])->name('patients.search');
            Route::resource('patients', \App\Http\Controllers\PatientController::class);
            Route::resource('appointments', \App\Http\Controllers\AppointmentController::class);
            Route::post('appointments/{appointment}/check-in', [\App\Http\Controllers\AppointmentController::class, 'checkIn'])
                ->name('appointments.check-in');
            Route::get('diagnostic-studies', [\App\Http\Controllers\DiagnosticStudyController::class, 'index'])
                ->name('diagnostic-studies.index');
            Route::get('diagnostic-studies-worklist', [\App\Http\Controllers\DiagnosticStudyController::class, 'worklist'])
                ->name('diagnostic-studies.worklist');
            Route::get('diagnostic-studies/{diagnosticStudy}', [\App\Http\Controllers\DiagnosticStudyController::class, 'show'])
                ->name('diagnostic-studies.show');
            Route::put('diagnostic-studies/{diagnosticStudy}', [\App\Http\Controllers\DiagnosticStudyController::class, 'update'])
                ->name('diagnostic-studies.update');
            Route::post('diagnostic-studies/{diagnosticStudy}/acquire', [\App\Http\Controllers\DiagnosticStudyController::class, 'acquire'])
                ->name('diagnostic-studies.acquire');
            Route::post('diagnostic-studies/{diagnosticStudy}/start-reporting', [\App\Http\Controllers\DiagnosticStudyController::class, 'startReporting'])
                ->name('diagnostic-studies.start-reporting');
            Route::post('diagnostic-studies/{diagnosticStudy}/finalize', [\App\Http\Controllers\DiagnosticStudyController::class, 'finalize'])
                ->name('diagnostic-studies.finalize');
            Route::get('diagnostic-studies/{diagnosticStudy}/print', [\App\Http\Controllers\DiagnosticStudyController::class, 'print'])
                ->name('diagnostic-studies.print');
            Route::get('diagnostic-studies/{diagnosticStudy}/pdf', [\App\Http\Controllers\DiagnosticStudyController::class, 'pdf'])
                ->name('diagnostic-studies.pdf');
            Route::post('diagnostic-studies/{diagnosticStudy}/files', [\App\Http\Controllers\DiagnosticStudyFileController::class, 'store'])
                ->name('diagnostic-studies.files.store');
            Route::get('diagnostic-studies/{diagnosticStudy}/files/{file}', [\App\Http\Controllers\DiagnosticStudyFileController::class, 'view'])
                ->name('diagnostic-studies.files.view');
            Route::get('diagnostic-studies/{diagnosticStudy}/files/{file}/download', [\App\Http\Controllers\DiagnosticStudyFileController::class, 'download'])
                ->name('diagnostic-studies.files.download');
            Route::delete('diagnostic-studies/{diagnosticStudy}/files/{file}', [\App\Http\Controllers\DiagnosticStudyFileController::class, 'destroy'])
                ->name('diagnostic-studies.files.destroy');
            Route::post('diagnostic-studies/{diagnosticStudy}/share', [\App\Http\Controllers\DiagnosticStudyShareController::class, 'create'])
                ->name('diagnostic-studies.share');
            Route::delete('diagnostic-studies/{diagnosticStudy}/share', [\App\Http\Controllers\DiagnosticStudyShareController::class, 'revoke'])
                ->name('diagnostic-studies.share.revoke');
            Route::resource('diagnostic-resources', \App\Http\Controllers\DiagnosticResourceController::class)
                ->except(['create', 'edit', 'show']);
            Route::resource('test-orders', \App\Http\Controllers\TestOrderController::class);
            Route::post('test-results/{test_result}/verify', [\App\Http\Controllers\TestResultController::class, 'verify'])->name('test-results.verify');
            Route::post('critical-alerts/{criticalAlert}/acknowledge', [\App\Http\Controllers\TestResultController::class, 'acknowledgeCritical'])
                ->name('critical-alerts.acknowledge');
            Route::get('test-results/pdf/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'downloadPdf'])->name('test-results.pdf')->where('orderNumber', '.*');
            Route::get('test-results/zip/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'generateZip'])->name('test-results.zip')->where('orderNumber', '.*');
            Route::post('test-results/{orderNumber}/email', [\App\Http\Controllers\TestResultController::class, 'email'])->name('test-results.email')->where('orderNumber', '.*');
            Route::post('test-results/log-print', [\App\Http\Controllers\TestResultController::class, 'logPrint'])->name('test-results.log-print');
            Route::post('test-results/upload-image', [\App\Http\Controllers\TestResultController::class, 'uploadImage'])->name('test-results.upload-image');
            Route::get('test-results/images-list', [\App\Http\Controllers\TestResultController::class, 'getImagesList'])->name('test-results.images-list');

            Route::get('test-results/standard/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'standardReport'])
                ->name('test-results.standard')->where('orderNumber', '.*');
            Route::get('test-results/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'show'])
                ->name('test-results.show')->where('orderNumber', '.*');
            Route::resource('test-results', \App\Http\Controllers\TestResultController::class)->except(['show']);
            Route::resource('samples', \App\Http\Controllers\SpecimenController::class);
            Route::get('qc', [\App\Http\Controllers\QcController::class, 'index'])->name('qc.index');
            Route::post('qc/instruments', [\App\Http\Controllers\QcController::class, 'storeInstrument'])->name('qc.instruments.store');
            Route::post('qc/materials', [\App\Http\Controllers\QcController::class, 'storeMaterial'])->name('qc.materials.store');
            Route::post('qc/lots', [\App\Http\Controllers\QcController::class, 'storeLot'])->name('qc.lots.store');
            Route::post('qc/runs', [\App\Http\Controllers\QcController::class, 'storeRun'])->name('qc.runs.store');

            Route::get('instruments/inbox', [\App\Http\Controllers\InstrumentInboxController::class, 'index'])->name('instruments.inbox');
            Route::put('instruments/{instrument}', [\App\Http\Controllers\InstrumentInboxController::class, 'updateInstrument'])->name('instruments.update');
            Route::post('instruments/maps', [\App\Http\Controllers\InstrumentInboxController::class, 'storeMap'])->name('instruments.maps.store');
            Route::delete('instruments/maps/{map}', [\App\Http\Controllers\InstrumentInboxController::class, 'destroyMap'])->name('instruments.maps.destroy');
            Route::post('instruments/upload', [\App\Http\Controllers\InstrumentInboxController::class, 'upload'])->name('instruments.upload');
            Route::post('instruments/scan', [\App\Http\Controllers\InstrumentInboxController::class, 'scanFolders'])->name('instruments.scan');
            Route::post('instruments/staging/{staging}/promote', [\App\Http\Controllers\InstrumentInboxController::class, 'promote'])->name('instruments.staging.promote');
            Route::post('instruments/staging/{staging}/reject', [\App\Http\Controllers\InstrumentInboxController::class, 'reject'])->name('instruments.staging.reject');
            Route::resource('payments', \App\Http\Controllers\PaymentController::class);
            Route::post('payments/batch', [\App\Http\Controllers\PaymentController::class, 'storeBatch'])->name('payments.store-batch');

            // Staff Signature Upload (accessible by pathologists & admins)
            Route::post('staff/{staff}/signature', [\App\Http\Controllers\StaffController::class, 'updateSignature'])->name('staff.update-signature');

            // Test Order Status Updates
            Route::patch('test-orders/{testOrder}/status', [\App\Http\Controllers\TestOrderController::class, 'updateStatus'])->name('test-orders.update-status');
            Route::patch('test-orders/batch/{orderNumber}/status', [\App\Http\Controllers\TestOrderController::class, 'updateBatchStatus'])
                ->name('test-orders.update-batch-status')->where('orderNumber', '.*');
            Route::get('test-orders/batch/{orderNumber}/invoice', [\App\Http\Controllers\TestOrderController::class, 'generateInvoice'])
                ->name('test-orders.invoice')->where('orderNumber', '.*');
            Route::get('test-orders/batch/{orderNumber}/invoice/view', [\App\Http\Controllers\TestOrderController::class, 'viewInvoice'])
                ->name('test-orders.invoice-view')->where('orderNumber', '.*');
            Route::get('test-orders/batch/{orderNumber}/edit', [\App\Http\Controllers\TestOrderController::class, 'edit'])
                ->name('test-orders.edit-batch')->where('orderNumber', '.*');
            Route::put('test-orders/batch/{orderNumber}', [\App\Http\Controllers\TestOrderController::class, 'updateBatch'])
                ->name('test-orders.update-batch')->where('orderNumber', '.*');
            Route::delete('test-orders/batch/{orderNumber}', [\App\Http\Controllers\TestOrderController::class, 'destroyBatch'])
                ->name('test-orders.destroy-batch')->where('orderNumber', '.*');
            Route::get('test-orders/batch/{orderNumber}', [\App\Http\Controllers\TestOrderController::class, 'show'])
                ->name('test-orders.show-batch')->where('orderNumber', '.*');

            Route::group(
                [],
                function () {
                    Route::get('staff/check-email', [\App\Http\Controllers\StaffController::class, 'checkEmail'])->name('staff.check-email');
                    Route::resource('staff', \App\Http\Controllers\StaffController::class);
                    Route::resource('test-categories', \App\Http\Controllers\TestCategoryController::class)->except(['create', 'edit', 'show']);
                    Route::get('tests/search', [\App\Http\Controllers\TestController::class, 'search'])->name('tests.search');
                    Route::resource('tests', \App\Http\Controllers\TestController::class)->except(['create', 'edit', 'show']);
                    Route::post('tests/{test}/toggle-group', [\App\Http\Controllers\TestController::class, 'toggleGroup'])->name('tests.toggle-group');
                    Route::resource('lab-packages', \App\Http\Controllers\LabPackageController::class)->except(['create', 'edit', 'show']);
                    Route::get('audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');

                    // Departments
                    Route::get('departments', [\App\Http\Controllers\DepartmentController::class, 'index'])->name('departments.index');
                    Route::post('departments', [\App\Http\Controllers\DepartmentController::class, 'store'])->name('departments.store');
                    Route::delete('departments/{department}', [\App\Http\Controllers\DepartmentController::class, 'destroy'])->name('departments.destroy');

                    // Roles
                    Route::resource('roles', \App\Http\Controllers\RoleController::class);

                    // Hospitals & Doctors
                    Route::get('hospitals/{hospital}/account', [\App\Http\Controllers\HospitalController::class, 'account'])->name('hospitals.account');
                    Route::get('hospitals/{hospital}/details', [\App\Http\Controllers\HospitalController::class, 'getDetails'])->name('hospitals.details');
                    Route::post('hospitals/{hospital}/toggle-receipt-block', [\App\Http\Controllers\HospitalController::class, 'toggleReceiptBlock'])->name('hospitals.toggle-receipt-block');
                    Route::resource('hospitals', \App\Http\Controllers\HospitalController::class);
                    Route::resource('doctors', \App\Http\Controllers\DoctorController::class);
                    Route::resource('patient-classifications', \App\Http\Controllers\PatientClassificationController::class);
                    Route::get('hmos/{hmo}/details', [\App\Http\Controllers\HmoController::class, 'getDetails'])->name('hmos.details');
                    Route::resource('hmos', \App\Http\Controllers\HmoController::class);
                    Route::resource('test-hmo-prices', \App\Http\Controllers\TestHmoPriceController::class);
                    Route::resource('sensitivities', \App\Http\Controllers\SensitivityController::class)->except(['create', 'edit', 'show']);
                    Route::resource('culture-isolates', \App\Http\Controllers\CultureIsolateController::class)->except(['create', 'edit', 'show']);

                    // Accounting
                    Route::get('accounting', [\App\Http\Controllers\AccountingController::class, 'index'])->name('accounting.index');
                    Route::get('accounting/source-patients', [\App\Http\Controllers\AccountingController::class, 'getSourcePatients'])->name('accounting.source-patients');
                    Route::get('accounting/export-pdf', [\App\Http\Controllers\AccountingController::class, 'exportSourcePdf'])->name('accounting.export-pdf');
                    Route::get('accounting/share-zip', [\App\Http\Controllers\AccountingController::class, 'shareSourceZip'])->name('accounting.share-zip');
                    Route::post('accounting/batch-pay', [\App\Http\Controllers\AccountingController::class, 'batchPaySource'])->name('accounting.batch-pay');
                    Route::post('accounting/batch-discount', [\App\Http\Controllers\AccountingController::class, 'batchDiscountSource'])->name('accounting.batch-discount');
                    // Expenses (standalone — for staff with expenses.manage even without accounting.view)
                    Route::get('expenses', [\App\Http\Controllers\ExpenseController::class, 'index'])->name('expenses.index');
                    Route::post('expenses/rename-category', [\App\Http\Controllers\ExpenseController::class, 'renameCategory'])->name('expenses.rename-category');
                    Route::post('expenses', [\App\Http\Controllers\ExpenseController::class, 'store'])->name('expenses.store');
                    Route::put('expenses/{expense}', [\App\Http\Controllers\ExpenseController::class, 'update'])->name('expenses.update');
                    Route::delete('expenses/{expense}', [\App\Http\Controllers\ExpenseController::class, 'destroy'])->name('expenses.destroy');
                }
            );
        }
    );

    // Subscription Activation (Accessible even if expired)
    Route::get('/subscription', [\App\Http\Controllers\Lab\SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('/subscription/activate', [\App\Http\Controllers\Lab\SubscriptionController::class, 'activate'])
        ->middleware('throttle:auth-sensitive')
        ->name('subscription.activate');

});

require __DIR__ . '/auth.php';

// Shared-host maintenance routes (strictly gated by MAINTENANCE_TOKEN via hash_equals; 404 when unset/invalid)
Route::match(['get', 'post'], '/__migrate', [MaintenanceController::class, 'migrate'])
    ->middleware('throttle:5,1')
    ->name('maintenance.migrate');
Route::match(['get', 'post'], '/__clear-cache', [MaintenanceController::class, 'clearCache'])
    ->middleware('throttle:5,1')
    ->name('maintenance.clear-cache');

// Sync load-test helpers (HTTP). Controller enforces SYNC_TEST_ENABLED=true + strong SYNC_TEST_KEY + super admin.
Route::get('/seed-sync-test', [SyncLoadTestController::class, 'seed'])
    ->middleware(['web', 'auth', 'throttle:3,1']);
Route::get('/flush-sync-test', [SyncLoadTestController::class, 'flush'])
    ->middleware(['web', 'auth', 'throttle:3,1']);
Route::get('/status-sync-test', [SyncLoadTestController::class, 'status'])
    ->middleware(['web', 'auth', 'throttle:10,1']);

