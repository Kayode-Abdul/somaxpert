<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
        // Emails are unique per lab, so the same address may exist on multiple user rows.
        if ($this->attemptLocalAuthentication()) {
            RateLimiter::clear($this->throttleKey());

            // Desktop-only: silently refresh cloud sync token and kick off background sync.
            // Never call /api/sync/login from the shared-host cloud server itself.
            if ($this->isNativeApp()) {
                try {
                    $lab = Auth::user()?->lab ?: \App\Models\Lab::first();
                    $syncUrl = \App\Support\DesktopRuntime::resolveSyncUrl($lab);

                    $payload = [
                        'email' => $this->email,
                        'password' => $this->password,
                    ];
                    if ($lab && $lab->sync_id) {
                        $payload['lab_sync_id'] = $lab->sync_id;
                    }

                    $response = \Illuminate\Support\Facades\Http::timeout(10)->post("{$syncUrl}/login", $payload);

                    if ($response->successful() && $response->json('status') === 'success') {
                        $token = $response->json('token');
                        if ($token) {
                            \App\Support\DesktopSecretStore::saveSyncToken((string) $token);
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore silent failures if offline
                    \Illuminate\Support\Facades\Log::warning('Silent Cloud Auth Fallback Failed: ' . $e->getMessage());
                }

                $this->triggerBackgroundSync();
            }

            return;
        }

        // 2. Cloud Fallback (Desktop only — cloud server already checked its own DB above)
        if ($this->isNativeApp() && $this->attemptCloudAuthentication()) {
            RateLimiter::clear($this->throttleKey());
            return;
        }

        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.failed'),
        ]);
    }

    /**
     * Authenticate against any active user row matching email + password.
     * Prefer the desktop-bound lab when several labs share the same email.
     */
    protected function attemptLocalAuthentication(): bool
    {
        $email = Str::lower(trim((string) $this->input('email')));
        $password = (string) $this->input('password');

        $candidates = User::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->get();

        if ($candidates->isEmpty()) {
            return false;
        }

        $matched = $candidates->first(fn (User $user) => Hash::check($password, $user->password));
        if (!$matched) {
            return false;
        }

        // On a single-lab desktop install, prefer the local lab's account when passwords collide.
        $localLab = \App\Models\Lab::query()->first();
        if ($localLab && $candidates->count() > 1) {
            $labMatch = $candidates->first(
                fn (User $user) => (int) $user->lab_id === (int) $localLab->id
                    && Hash::check($password, $user->password)
            );
            if ($labMatch) {
                $matched = $labMatch;
            }
        }

        Auth::login($matched, $this->boolean('remember'));

        return true;
    }

    protected function attemptCloudAuthentication(): bool
    {
        // Get the validated sync URL from lab settings or config
        $lab = \App\Models\Lab::first();
        $syncUrl = \App\Support\DesktopRuntime::resolveSyncUrl($lab);

        $payload = [
            'email' => $this->email,
            'password' => $this->password,
        ];
        if ($lab && $lab->sync_id) {
            $payload['lab_sync_id'] = $lab->sync_id;
        }

        try {
            $httpTimeout = max(15, (int) config('services.sync_http_timeout', 60));
            $response = \Illuminate\Support\Facades\Http::timeout($httpTimeout)->post("{$syncUrl}/login", $payload);

            if ($response->successful() && $response->json('status') === 'success') {
                $userData = $response->json('user');
                $labData = $response->json('lab');
                $token = $response->json('token');

                // Security check: Only admins can initialize a new installation
                $existingLab = \App\Models\Lab::first();
                $isFirstSetup = \App\Models\User::count() === 0 || ($existingLab && $existingLab->slug === 'somaxpert-main-lab');
                if ($isFirstSetup) {
                    $isAdmin = (bool) ($userData['is_super_admin'] ?? false)
                        || \App\Support\LabPermissions::isLabAdminRole($userData['role'] ?? null);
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

                // Seal the sync token encrypted at rest (never plaintext on disk)
                if ($token) {
                    \App\Support\DesktopSecretStore::saveSyncToken((string) $token);
                }

                // Clear any stale local session so AuditLog observers don't try to use an invalid user_id
                Auth::logout();

                // Provision Lab & User quietly so first-login bootstrap doesn't create noisy unsynced audit_logs
                $localLab = null;
                $localUser = \Illuminate\Database\Eloquent\Model::withoutEvents(function () use ($labData, &$userData, &$localLab) {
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

                        // Secure the local SQLite database with the cloud Ed25519 license signature
                        // when issued by the server, falling back to DPAPI-sealed local HMAC otherwise.
                        $cloudSig = is_string($labData['license_signature'] ?? null) ? $labData['license_signature'] : null;
                        $effectiveSig = \App\Support\LicenseSigner::isAsymmetricSignature($cloudSig)
                            ? $cloudSig
                            : $localLab->generateLicenseSignature();

                        $localLab->forceFill([
                            'license_signature' => $effectiveSig,
                            'is_synced' => true,
                        ])->save();

                        \App\Support\LabPermissions::ensureAdminRoleTemplate($localLab);

                        $userData['lab_id'] = $localLab->id;
                    }

                    // Provision User record locally (KEEP THE CLOUD ID!)
                    $userColumns = \Illuminate\Support\Facades\Schema::getColumnListing('users');
                    $cleanUserData = \Illuminate\Support\Arr::only($userData, $userColumns);

                    $foundUser = null;
                    if (!empty($userData['sync_id'])) {
                        $foundUser = \App\Models\User::withoutGlobalScopes()
                            ->where('sync_id', $userData['sync_id'])
                            ->first();
                    }
                    if (!$foundUser && !empty($userData['email'])) {
                        $foundUser = \App\Models\User::withoutGlobalScopes()
                            ->where('email', $userData['email'])
                            ->when(!empty($userData['lab_id']) || isset($localLab), function ($q) use ($userData, $localLab) {
                                $labId = $userData['lab_id'] ?? ($localLab->id ?? null);
                                if ($labId) {
                                    $q->where('lab_id', $labId);
                                }
                            })
                            ->first();
                    }

                    // Do not trust a password field from the API response — hash the plaintext
                    // credentials the user just typed for local SQLite Auth::attempt.
                    $userUpdateData = \Illuminate\Support\Arr::except($cleanUserData, ['is_synced', 'password']);
                    $userUpdateData['password'] = \Illuminate\Support\Facades\Hash::make($this->password);
                    $userUpdateData['is_synced'] = true; // Prevents pushing back to cloud

                    if ($foundUser) {
                        $foundUser->forceFill($userUpdateData)->save();
                        return $foundUser;
                    }

                    $newUser = (new \App\Models\User())->forceFill($userUpdateData);
                    $newUser->save();
                    return $newUser;
                });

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
        catch (\Illuminate\Http\Client\ConnectionException $e) {
            \Illuminate\Support\Facades\Log::warning('Cloud Auth Connection Failed: ' . $e->getMessage());
            if (\App\Models\User::count() === 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'email' => ['Unable to reach the somaXpert cloud server to initialize this device. Please check your internet connection and try again.'],
                ]);
            }
        }
        catch (\Exception $e) {
            // Log error but allow fall-through to standard "failed" message
            \Illuminate\Support\Facades\Log::warning('Cloud Auth Fallback Failed: ' . $e->getMessage());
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
        return \App\Support\DesktopRuntime::isDesktopRequest();
    }

    /**
     * Launch background sync asynchronously without blocking the web request
     */
    protected function triggerBackgroundSync(): void
    {
        try {
            \App\Support\DesktopRuntime::spawnBackgroundSync();
        } catch (\Throwable $e) {
            // Already logged in DesktopRuntime
        }
    }
}