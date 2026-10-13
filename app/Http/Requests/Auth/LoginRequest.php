<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // 1. Try Local Authentication
        if (Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::clear($this->throttleKey());
            
            // Re-authenticate silently with Cloud to grab a fresh sync token for background jobs
            try {
                $lab = \App\Models\Lab::first();
                $syncUrl = ($lab && $lab->sync_url) ? $lab->sync_url : env('SYNC_LIVE_SERVER_URL', 'https://somaxpert.com/api/sync');
                
                $response = \Illuminate\Support\Facades\Http::timeout(10)->post("{$syncUrl}/login", [
                    'email' => $this->email,
                    'password' => $this->password,
                ]);
                
                if ($response->successful() && $response->json('status') === 'success') {
                    $token = $response->json('token');
                    if ($token) {
                        file_put_contents(storage_path('sync_token.txt'), $token);
                    }
                }
            } catch (\Exception $e) {
                // Ignore silent failures if offline
                \Illuminate\Support\Facades\Log::warning("Silent Cloud Auth Fallback Failed: " . $e->getMessage());
            }
            
            // Trigger background sync immediately upon local login only for desktop app
            $this->triggerBackgroundSync();
            
            return;
        }

        // 2. Cloud Fallback (If local fails, try the live server)
        if ($this->attemptCloudAuthentication()) {
            RateLimiter::clear($this->throttleKey());
            return;
        }

        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.failed'),
        ]);
    }

    protected function attemptCloudAuthentication(): bool
    {
        // Get the sync URL from .env or db
        $lab = \App\Models\Lab::first();
        $syncUrl = ($lab && $lab->sync_url)
            ? $lab->sync_url
            : env('SYNC_LIVE_SERVER_URL', 'https://somaxpert.com/api/sync');

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(60)->post("{$syncUrl}/login", [
                'email' => $this->email,
                'password' => $this->password,
            ]);

            if ($response->successful() && $response->json('status') === 'success') {
                $userData = $response->json('user');
                $labData = $response->json('lab');
                $token = $response->json('token');

                // Security check: Only admins can initialize a new installation
                $existingLab = \App\Models\Lab::first();
                $isFirstSetup = \App\Models\User::count() === 0 || ($existingLab && $existingLab->slug === 'somaxpert-main-lab');
                if ($isFirstSetup) {
                    $role = strtolower($userData['role'] ?? '');
                    $isAdmin = ($userData['is_super_admin'] ?? false) || in_array($role, ['admin', 'lab_admin']);
                    if (!$isAdmin) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'email' => ['Only a Laboratory Admin can perform the initial login to set up this device. Please have an admin log in first.'],
                        ]);
                    }

                    if ($existingLab && $existingLab->sync_id !== $labData['sync_id']) {
                        \App\Models\User::where('email', 'admin@lims.com')->delete();
                        \App\Models\User::where('email', 'pathologist@lims.com')->delete();
                        \App\Models\User::where('email', 'tech@lims.com')->delete();
                        $existingLab->delete();
                    }
                } else {
                    // Prevent a different Lab from logging into this machine
                    if ($existingLab && $existingLab->sync_id !== $labData['sync_id']) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'email' => ['This application is already registered to a different Laboratory (' . ($existingLab->name ?? '') . '). Please contact Support to reset the application.'],
                        ]);
                    }
                }

                // Cache the sync token for subsequent background sync calls
                if ($token) {
                    @file_put_contents(storage_path('sync_token.txt'), $token);
                    $appdataStorage = getenv('APPDATA') ? (getenv('APPDATA') . '/somaxpert/storage') : null;
                    if ($appdataStorage && is_dir($appdataStorage)) {
                        @file_put_contents($appdataStorage . '/sync_token.txt', $token);
                    }
                }

                // Clear any stale local session so AuditLog observers don't try to use an invalid user_id
                Auth::logout();

                // Provision Lab record locally (KEEP THE CLOUD ID!)
                if ($labData) {
                    $labColumns = \Illuminate\Support\Facades\Schema::getColumnListing('labs');
                    $cleanLabData = \Illuminate\Support\Arr::only($labData, $labColumns);
                    
                    $localLab = \App\Models\Lab::where('sync_id', $labData['sync_id'])->first();
                    $updateData = \Illuminate\Support\Arr::except($cleanLabData, ['is_synced', 'license_signature']);
                    $updateData['is_synced'] = true; // Prevents pushing back to cloud
                    
                    if ($localLab) {
                        $localLab->forceFill($updateData)->save();
                    } else {
                        $localLab = (new \App\Models\Lab())->forceFill($updateData);
                        $localLab->save();
                    }
                    
                    // Secure the local SQLite database by signing the expiration date
                    $localLab->forceFill([
                        'license_signature' => $localLab->generateLicenseSignature(),
                        'is_synced' => true
                    ])->save();
                    
                    $userData['lab_id'] = $localLab->id;
                }

                // Provision User record locally (KEEP THE CLOUD ID!)
                $userColumns = \Illuminate\Support\Facades\Schema::getColumnListing('users');
                $cleanUserData = \Illuminate\Support\Arr::only($userData, $userColumns);
                
                $localUser = \App\Models\User::where('email', $userData['email'])->first();
                $userUpdateData = \Illuminate\Support\Arr::except($cleanUserData, ['is_synced']);
                $userUpdateData['is_synced'] = true; // Prevents pushing back to cloud
                
                if ($localUser) {
                    $localUser->forceFill($userUpdateData)->save();
                } else {
                    $localUser = (new \App\Models\User())->forceFill($userUpdateData);
                    $localUser->save();
                }

                // Now log in the local user
                Auth::login($localUser, $this->boolean('remember'));
                
                // Immediately trigger data sync in the background so the UI and HTTP request don't freeze/timeout
                $this->triggerBackgroundSync();

                return true;
            }
        }
        catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        }
        catch (\Exception $e) {
            // Log error but allow fall-through to standard "failed" message
            \Illuminate\Support\Facades\Log::warning("Cloud Auth Fallback Failed: " . $e->getMessage());
        }

        return false;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (!RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')) . '|' . $this->ip());
    }

    /**
     * Check if the application is running as a Native Desktop App
     */
    protected function isNativeApp(): bool
    {
        if (getenv('NATIVEPHP_RUNNING') === 'true' || env('NATIVEPHP_RUNNING') === 'true') {
            return true;
        }
        if (isset($_SERVER['HTTP_USER_AGENT']) && (strpos($_SERVER['HTTP_USER_AGENT'], 'Electron') !== false || strpos($_SERVER['HTTP_USER_AGENT'], 'somaXpert') !== false)) {
            return true;
        }
        return false;
    }

    /**
     * Launch background sync asynchronously without blocking the web request
     */
    protected function triggerBackgroundSync(): void
    {
        if (!$this->isNativeApp()) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Cache::put('is_syncing', true, 3600);
            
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
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Background Sync Trigger Failed: " . $e->getMessage());
        }
    }
}