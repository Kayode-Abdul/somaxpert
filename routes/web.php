<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
//******* This is the old gate code I commented out when trying to fix the caching */
// uncomment in production
// use Illuminate\Support\Facades\Gate;

// // Force Super Admin bypass regardless of caching
// Gate::before(function ($user, $ability) {
//     if ($user->is_super_admin) {
//         return true;
//     }
//     if (method_exists($user, 'hasPermission') && $user->hasPermission($ability)) {
//         return true;
//     }
// });

// Gate::define('access-super-admin', function ($user) {
//     return (bool) $user->is_super_admin;
// });
//run migration
// use Illuminate\Support\Facades\Artisan;

// Route::get('/__migrate', function () {
//     Artisan::call('migrate', ['--force' => true]);
//     return Artisan::output();
// });
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
});

Route::get('/desktop-welcome', function () {
    return Inertia::render('DesktopWelcome');
});

Route::get('/purchase-key', [\App\Http\Controllers\Auth\RegisteredUserController::class, 'purchaseShow'])
    ->name('purchase-key.show');
Route::post('/purchase-key/checkout', [\App\Http\Controllers\Auth\RegisteredUserController::class, 'purchaseCheckout'])
    ->name('purchase-key.checkout');

// Temporary route to clear Laravel Caches
Route::get('/clear-cache', function () {
    \Illuminate\Support\Facades\Artisan::call('cache:clear');
    \Illuminate\Support\Facades\Artisan::call('config:clear');
    \Illuminate\Support\Facades\Artisan::call('route:clear');
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    
    return 'Laravel caches have been successfully cleared!';
});

// Temporary route to debug Trait Error
Route::get('/debug-trait', function () {
    if (trait_exists('App\Traits\HandlesImages')) {
        $reflector = new ReflectionClass('App\Traits\HandlesImages');
        return "The trait is currently being loaded from: " . $reflector->getFileName();
    }
    return 'Trait is not automatically loaded on this route, meaning the conflict is likely inside TestResultController itself.';
});

// Public Receipt Print/Download Routes
Route::get('test-orders/batch/{orderNumber}/receipt', [\App\Http\Controllers\TestOrderController::class, 'generateReceipt'])
    ->name('test-orders.receipt')->where('orderNumber', '.*');
Route::get('test-orders/batch/{orderNumber}/receipt/view', [\App\Http\Controllers\TestOrderController::class, 'viewReceipt'])
    ->name('test-orders.receipt-view')->where('orderNumber', '.*');

Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard/test-patient-count', [\App\Http\Controllers\DashboardController::class, 'getTestPatientCount'])
    ->middleware(['auth', 'verified'])->name('dashboard.test-patient-count');

Route::middleware('auth')->group(function () {
    // OTP Verification
    Route::post('/otp/send', [\App\Http\Controllers\Auth\OtpVerificationController::class, 'send'])->name('otp.send');
    Route::post('/otp/verify', [\App\Http\Controllers\Auth\OtpVerificationController::class, 'verify'])->name('otp.verify');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/lab-logo', [ProfileController::class, 'updateLabLogo'])->name('profile.lab-logo.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Lab Settings & Switcher
    Route::get('/lab-settings', [\App\Http\Controllers\Lab\LabSettingsController::class, 'edit'])->name('lab.settings.edit');
    Route::patch('/lab-settings', [\App\Http\Controllers\Lab\LabSettingsController::class, 'update'])->name('lab.settings.update');
    Route::post('/lab-switch/{lab}', [\App\Http\Controllers\Lab\LabSwitcherController::class, 'switch'])->name('lab.switch');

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
            Route::resource('patients', \App\Http\Controllers\PatientController::class);
            Route::resource('appointments', \App\Http\Controllers\AppointmentController::class);
            Route::resource('test-orders', \App\Http\Controllers\TestOrderController::class);
            Route::post('test-results/{test_result}/verify', [\App\Http\Controllers\TestResultController::class, 'verify'])->name('test-results.verify');
            Route::get('test-results/pdf/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'downloadPdf'])->name('test-results.pdf')->where('orderNumber', '.*');
            Route::get('test-results/zip/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'generateZip'])->name('test-results.zip')->where('orderNumber', '.*');
            Route::post('test-results/{test_result}/email', [\App\Http\Controllers\TestResultController::class, 'email'])->name('test-results.email');
            Route::post('test-results/log-print', [\App\Http\Controllers\TestResultController::class, 'logPrint'])->name('test-results.log-print');
            Route::post('test-results/upload-image', [\App\Http\Controllers\TestResultController::class, 'uploadImage'])->name('test-results.upload-image');
            Route::get('test-results/images-list', [\App\Http\Controllers\TestResultController::class, 'getImagesList'])->name('test-results.images-list');

            Route::resource('test-results', \App\Http\Controllers\TestResultController::class);
            Route::resource('samples', \App\Http\Controllers\SpecimenController::class);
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
                    Route::resource('tests', \App\Http\Controllers\TestController::class)->except(['create', 'edit', 'show']);
                    Route::post('tests/{test}/toggle-group', [\App\Http\Controllers\TestController::class, 'toggleGroup'])->name('tests.toggle-group');
                    Route::get('audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');

                    // Departments
                    Route::get('departments', [\App\Http\Controllers\DepartmentController::class, 'index'])->name('departments.index');
                    Route::post('departments', [\App\Http\Controllers\DepartmentController::class, 'store'])->name('departments.store');
                    Route::delete('departments/{department}', [\App\Http\Controllers\DepartmentController::class, 'destroy'])->name('departments.destroy');

                    // Roles
                    Route::resource('roles', \App\Http\Controllers\RoleController::class);

                    // Hospitals & Doctors
                    Route::get('hospitals/{hospital}/account', [\App\Http\Controllers\HospitalController::class, 'account'])->name('hospitals.account');
                    Route::post('hospitals/{hospital}/toggle-receipt-block', [\App\Http\Controllers\HospitalController::class, 'toggleReceiptBlock'])->name('hospitals.toggle-receipt-block');
                    Route::resource('hospitals', \App\Http\Controllers\HospitalController::class);
                    Route::resource('doctors', \App\Http\Controllers\DoctorController::class);
                    Route::resource('patient-classifications', \App\Http\Controllers\PatientClassificationController::class);
                    Route::resource('hmos', \App\Http\Controllers\HmoController::class);
                    Route::resource('test-hmo-prices', \App\Http\Controllers\TestHmoPriceController::class);
                    Route::resource('sensitivities', \App\Http\Controllers\SensitivityController::class)->except(['create', 'edit', 'show']);
                    Route::resource('culture-isolates', \App\Http\Controllers\CultureIsolateController::class)->except(['create', 'edit', 'show']);

                    // Accounting
                    Route::get('accounting', [\App\Http\Controllers\AccountingController::class, 'index'])->name('accounting.index');
                    Route::get('accounting/source-patients', [\App\Http\Controllers\AccountingController::class, 'getSourcePatients'])->name('accounting.source-patients');
                    Route::get('accounting/export-pdf', [\App\Http\Controllers\AccountingController::class, 'exportSourcePdf'])->name('accounting.export-pdf');
                    Route::post('accounting/batch-pay', [\App\Http\Controllers\AccountingController::class, 'batchPaySource'])->name('accounting.batch-pay');
                    Route::post('accounting/batch-discount', [\App\Http\Controllers\AccountingController::class, 'batchDiscountSource'])->name('accounting.batch-discount');
                    Route::post('expenses', [\App\Http\Controllers\AccountingController::class, 'storeExpense'])->name('expenses.store');
                    Route::delete('expenses/{expense}', [\App\Http\Controllers\AccountingController::class, 'destroyExpense'])->name('expenses.destroy');
                }
            );
        }
    );

    // Subscription Activation (Accessible even if expired)
    Route::get('/subscription', [\App\Http\Controllers\Lab\SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('/subscription/activate', [\App\Http\Controllers\Lab\SubscriptionController::class, 'activate'])->name('subscription.activate');
});

require __DIR__ . '/auth.php';
