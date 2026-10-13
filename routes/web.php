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
    $isNative = env('NATIVEPHP_RUNNING', false) 
        || isset($_SERVER['NATIVEPHP_RUNNING']) 
        || getenv('NATIVEPHP_RUNNING') 
        || (defined('PHP_SAPI') && PHP_SAPI === 'cli-server')
        || (function_exists('config') && config('nativephp-internal.running'));

    if ($isNative) {
        return redirect()->route('desktop-welcome');
    }
    \Illuminate\Support\Facades\Log::info("Welcome hit"); return Inertia::render("Welcome");
});

// Fallback to securely serve local storage files in NativePHP (which blocks symlinks)
Route::get('/storage/{path}', function ($path) {
    if (env('NATIVEPHP_RUNNING', false)) {
        // Prevent directory traversal attacks
        $path = str_replace(['../', '..\\'], '', $path);
        
        $dbPath = config('database.connections.sqlite.database');
        if (str_contains($dbPath, 'Application Support') || str_contains($dbPath, 'AppData') || str_contains($dbPath, 'Roaming')) {
            $basePath = dirname(dirname($dbPath));
            $storageDir = rtrim($basePath . '/storage/app/public', '/');
        } else {
            $storageDir = storage_path('app/public');
        }
        
        $fullPath = $storageDir . '/' . ltrim($path, '/');
        
        // Sometimes the path might accidentally duplicate 'public'
        if (!file_exists($fullPath)) {
            $fullPath = str_replace('app/public/public/', 'app/public/', $fullPath);
            
            // Fallback to standard storage directory if still not found
            if (!file_exists($fullPath)) {
                $fullPath = storage_path('app/' . $path);
            }
        }
        if (file_exists($fullPath)) {
            $contents = \App\Services\FileEncryptionService::getDecryptedContents($fullPath);
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($contents);
            return response($contents, 200)->header('Content-Type', $mime);
        }
    }
    abort(404);
})->where('path', '.*');

Route::get('/desktop-welcome', function () {
    return Inertia::render('DesktopWelcome');
})->name('desktop-welcome');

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

    // Manual Background Sync Trigger (Desktop Only)
    Route::post('/sync/trigger', function () {
        $isNative = env('NATIVEPHP_RUNNING', false) 
            || (isset($_SERVER['HTTP_USER_AGENT']) && (strpos($_SERVER['HTTP_USER_AGENT'], 'Electron') !== false || strpos($_SERVER['HTTP_USER_AGENT'], 'somaXpert') !== false));

        if (!$isNative) {
            return back()->with('info', 'Cloud sync is only required on the desktop application.');
        }

        try {
            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 300);
            $phpBin = env('PHP_BINARY') ?: (getenv('PHP_BINARY') ?: PHP_BINARY);
            if (!$phpBin || $phpBin === 'php' || !file_exists($phpBin)) {
                if (PHP_OS_FAMILY === 'Windows') {
                    $bundledPhp = base_path('vendor/nativephp/php-bin/bin/win/x64/php.exe');
                } elseif (PHP_OS_FAMILY === 'Darwin') {
                    $arch = (php_uname('m') === 'arm64') ? 'arm64' : 'x64';
                    $bundledPhp = base_path("vendor/nativephp/php-bin/bin/mac/{$arch}/php");
                } else {
                    $arch = (php_uname('m') === 'aarch64' || php_uname('m') === 'arm64') ? 'arm64' : 'x64';
                    $bundledPhp = base_path("vendor/nativephp/php-bin/bin/linux/{$arch}/php");
                }

                if (isset($bundledPhp) && file_exists($bundledPhp)) {
                    $phpBin = $bundledPhp;
                } else {
                    $phpBin = 'php';
                }
            }
            $artisan = base_path('artisan');
            $dbPath = config('database.connections.sqlite.database') ?: (getenv('APPDATA') . '/somaxpert/database.sqlite');
            $storagePath = storage_path();

            if (PHP_OS_FAMILY === 'Windows') {
                $envPrefix = "set NATIVEPHP_RUNNING=true& set DB_CONNECTION=sqlite& set \"DB_DATABASE={$dbPath}\"& set \"NATIVEPHP_STORAGE_PATH={$storagePath}\"& set \"LARAVEL_STORAGE_PATH={$storagePath}\"& ";
                pclose(popen("start /B \"\" cmd.exe /c \"{$envPrefix}" . escapeshellarg($phpBin) . " " . escapeshellarg($artisan) . " sync:run > NUL 2>&1\"", "r"));
            } else {
                exec("NATIVEPHP_RUNNING=true DB_CONNECTION=sqlite DB_DATABASE=" . escapeshellarg($dbPath) . " NATIVEPHP_STORAGE_PATH=" . escapeshellarg($storagePath) . " LARAVEL_STORAGE_PATH=" . escapeshellarg($storagePath) . " " . escapeshellarg($phpBin) . " " . escapeshellarg($artisan) . " sync:run > /dev/null 2>&1 &");
            }
            return back()->with('success', 'Synchronization cycle started in background.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Cache::forget('is_syncing');
            return back()->with('error', 'Failed to trigger sync: ' . $e->getMessage());
        }
    })->name('sync.trigger');

    // Lightweight Sync Status API (prevents expensive full page reload loops)
    Route::get('/sync/status', function () {
        $file = storage_path('last_sync_time.txt');
        $lastSync = (file_exists($file)) ? trim((string)@file_get_contents($file)) : null;
        return response()->json([
            'is_syncing' => (bool) \Illuminate\Support\Facades\Cache::get('is_syncing', false),
            'last_sync_time' => $lastSync,
        ]);
    })->name('sync.status');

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
            Route::post('test-results/{orderNumber}/email', [\App\Http\Controllers\TestResultController::class, 'email'])->name('test-results.email')->where('orderNumber', '.*');
            Route::post('test-results/log-print', [\App\Http\Controllers\TestResultController::class, 'logPrint'])->name('test-results.log-print');
            Route::post('test-results/upload-image', [\App\Http\Controllers\TestResultController::class, 'uploadImage'])->name('test-results.upload-image');
            Route::get('test-results/images-list', [\App\Http\Controllers\TestResultController::class, 'getImagesList'])->name('test-results.images-list');

            Route::get('test-results/{orderNumber}', [\App\Http\Controllers\TestResultController::class, 'show'])
                ->name('test-results.show')->where('orderNumber', '.*');
            Route::resource('test-results', \App\Http\Controllers\TestResultController::class)->except(['show']);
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
                    Route::post('accounting/batch-pay', [\App\Http\Controllers\AccountingController::class, 'batchPaySource'])->name('accounting.batch-pay');
                    Route::post('accounting/batch-discount', [\App\Http\Controllers\AccountingController::class, 'batchDiscountSource'])->name('accounting.batch-discount');
                    Route::post('expenses/rename-category', [\App\Http\Controllers\AccountingController::class, 'renameExpenseCategory'])->name('expenses.rename-category');
                    Route::post('expenses', [\App\Http\Controllers\AccountingController::class, 'storeExpense'])->name('expenses.store');
                    Route::put('expenses/{expense}', [\App\Http\Controllers\AccountingController::class, 'updateExpense'])->name('expenses.update');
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
Route::get('/test-server', function () {
    return response()->json([
        'NATIVEPHP_RUNNING' => $_SERVER['NATIVEPHP_RUNNING'] ?? null,
        'getenv' => getenv('NATIVEPHP_RUNNING'),
        'env' => env('NATIVEPHP_RUNNING'),
        'DB_CONNECTION' => config('database.default'),
        'sqlite_db' => config('database.connections.sqlite.database')
    ]);
});

// Sync Testing & Cleanup Routes (Accessible via browser on live server)
Route::get('/seed-sync-test', function (\Illuminate\Http\Request $request) {
    $secretKey = env('SYNC_TEST_KEY', 'somaxpert2026');
    $isAuthorized = ($request->query('key') === $secretKey) 
        || (auth()->check() && (auth()->user()->is_super_admin || auth()->user()->is_admin || (auth()->user()->role ?? null) === 'admin'));

    if (!$isAuthorized) {
        return response()->json([
            'status' => 'error',
            'message' => 'Unauthorized. Please append ?key=somaxpert2026 or log in as an administrator.'
        ], 403);
    }

    set_time_limit(300);
    ini_set('memory_limit', '512M');

    $count = min(intval($request->query('count', 20000)), 50000);
    $lab = \Illuminate\Support\Facades\DB::table('labs')->first();
    if (!$lab) {
        return response()->json(['status' => 'error', 'message' => 'No lab found in database.'], 404);
    }

    $now = now();
    $batch = [];
    $totalInserted = 0;

    for ($i = 1; $i <= $count; $i++) {
        $batch[] = [
            'sync_id' => \Illuminate\Support\Str::uuid()->toString(),
            'lab_id' => $lab->id,
            'first_name' => "FakeUser",
            'last_name' => "Test_{$i}",
            'phone' => '0800000' . str_pad($i, 4, '0', STR_PAD_LEFT),
            'sex' => 'Male',
            'date_of_birth' => '1990-01-01',
            'is_synced' => false,
            'last_modified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (count($batch) === 1000) {
            \Illuminate\Support\Facades\DB::table('patients')->insert($batch);
            $totalInserted += count($batch);
            $batch = [];
        }
    }

    if (!empty($batch)) {
        \Illuminate\Support\Facades\DB::table('patients')->insert($batch);
        $totalInserted += count($batch);
    }

    return response()->json([
        'status' => 'success',
        'message' => "Successfully seeded {$totalInserted} dummy patients into the database.",
        'total_inserted' => $totalInserted,
        'lab_id' => $lab->id,
    ]);
});

Route::get('/flush-sync-test', function (\Illuminate\Http\Request $request) {
    $secretKey = env('SYNC_TEST_KEY', 'somaxpert2026');
    $isAuthorized = ($request->query('key') === $secretKey) 
        || (auth()->check() && (auth()->user()->is_super_admin || auth()->user()->is_admin || (auth()->user()->role ?? null) === 'admin'));

    if (!$isAuthorized) {
        return response()->json([
            'status' => 'error',
            'message' => 'Unauthorized. Please append ?key=somaxpert2026 or log in as an administrator.'
        ], 403);
    }

    set_time_limit(300);

    $mode = $request->query('mode', 'hard'); // 'hard' (permanent delete) or 'soft' (marks deleted_at so sync client automatically hides them)

    if ($mode === 'soft') {
        $updated = \Illuminate\Support\Facades\DB::table('patients')
            ->where('first_name', 'FakeUser')
            ->whereNull('deleted_at')
            ->update([
                'deleted_at' => now(),
                'last_modified_at' => now(),
                'is_synced' => false
            ]);

        return response()->json([
            'status' => 'success',
            'mode' => 'soft',
            'message' => "Soft-deleted {$updated} dummy records. The desktop sync engine will pull this update and automatically hide them on connected desktop devices.",
            'affected_rows' => $updated
        ]);
    }

    // Default: Hard delete in chunks of 5000
    $totalCount = \Illuminate\Support\Facades\DB::table('patients')->where('first_name', 'FakeUser')->count();
    if ($totalCount === 0) {
        return response()->json([
            'status' => 'success',
            'message' => 'No dummy records found to flush.',
            'deleted_count' => 0
        ]);
    }

    $deleted = 0;
    do {
        $batch = \Illuminate\Support\Facades\DB::table('patients')
            ->where('first_name', 'FakeUser')
            ->limit(5000)
            ->pluck('id');

        if ($batch->isEmpty()) {
            break;
        }

        \Illuminate\Support\Facades\DB::table('patients')->whereIn('id', $batch)->delete();
        $deleted += $batch->count();
    } while ($batch->count() > 0);

    return response()->json([
        'status' => 'success',
        'mode' => 'hard',
        'message' => "Successfully purged {$deleted} dummy patient records from the database.",
        'deleted_count' => $deleted,
        'remaining_dummies' => \Illuminate\Support\Facades\DB::table('patients')->where('first_name', 'FakeUser')->count()
    ]);
});

Route::get('/status-sync-test', function () {
    $dummyCount = \Illuminate\Support\Facades\DB::table('patients')->where('first_name', 'FakeUser')->count();
    $activeDummyCount = \Illuminate\Support\Facades\DB::table('patients')->where('first_name', 'FakeUser')->whereNull('deleted_at')->count();
    $totalPatients = \Illuminate\Support\Facades\DB::table('patients')->count();

    return response()->json([
        'status' => 'success',
        'dummy_patients_total' => $dummyCount,
        'dummy_patients_active' => $activeDummyCount,
        'dummy_patients_soft_deleted' => $dummyCount - $activeDummyCount,
        'total_patients_in_db' => $totalPatients,
        'real_patients_estimate' => $totalPatients - $dummyCount
    ]);
});

