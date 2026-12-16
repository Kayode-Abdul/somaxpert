<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $isNative = (bool)(
            getenv('NATIVEPHP_RUNNING') === 'true'
            || env('NATIVEPHP_RUNNING', false)
            || (isset($_SERVER['HTTP_USER_AGENT']) && (strpos($_SERVER['HTTP_USER_AGENT'], 'Electron') !== false || strpos($_SERVER['HTTP_USER_AGENT'], 'somaXpert') !== false))
        );

        $authUser = $request->user();
        $sharedUser = null;
        if ($authUser) {
            $authUser->load(['lab', 'labs']);

            // Build a plain array payload instead of calling setAttribute('is_lab_admin', ...)
            // on the live Auth::user() model (which would break Auth::logout() / $user->save()
            // with "no such column: is_lab_admin").
            $isLabAdmin = (bool) ($authUser->is_super_admin || $authUser->isLabAdmin());
            $effectivePermissions = $isLabAdmin
                ? \App\Support\LabPermissions::allIds()
                : array_values(array_filter(array_map('strval', $authUser->permissions ?? [])));

            $sharedUser = array_merge($authUser->toArray(), [
                'permissions' => $effectivePermissions,
                'is_lab_admin' => $isLabAdmin,
            ]);
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $sharedUser,
            ],
            'paystackPublicKey' => config('services.paystack.public_key') ?: env('PAYSTACK_PUBLIC_KEY'),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'message' => $request->session()->get('message'),
                'status' => $request->session()->get('status'),
                'share_url' => $request->session()->get('share_url'),
            ],
            'is_native' => $isNative,
            'app_version' => (string) (getenv('LIMS_APP_VERSION') ?: config('app.version', '1.9.4')),
            'is_syncing' => $isNative ? (bool)\Illuminate\Support\Facades\Cache::get('is_syncing', false) : false,
            'last_sync_time' => $isNative ? (function () {
                $file = storage_path('last_sync_time.txt');
                if (file_exists($file)) {
                    $ts = trim(@file_get_contents($file));
                    return $ts ?: null;
                }
                return null;
            })() : null,
        ];
    }
}
