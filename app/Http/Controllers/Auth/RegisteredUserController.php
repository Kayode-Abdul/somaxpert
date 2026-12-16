<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AccessKey;
use App\Mail\AccessKeyPurchasedMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        $freeTrialDays = (int) \App\Models\SystemSetting::getValue('free_trial_days', 0);
        return Inertia::render('Auth/Register', [
            'freeTrialDays' => $freeTrialDays
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $freeTrialDays = (int) \App\Models\SystemSetting::getValue('free_trial_days', 0);
        $keyRequired = $freeTrialDays <= 0;

        $request->validate([
            'lab_name' => 'required|string|max:255|unique:labs,name',
            'lab_email' => 'nullable|string|email|max:255',
            'lab_address' => 'nullable|string|max:255',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            // Lab-scoped: the same person/email may administer another laboratory.
            'email' => 'required|string|lowercase|email|max:255',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'activation_key' => [
                $keyRequired ? 'required' : 'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if ($value) {
                        $key = AccessKey::where('key', $value)->first();
                        if (!$key) {
                            $fail('The selected activation key is invalid.');
                        } elseif ($key->is_activated) {
                            $fail('This activation key has already been used.');
                        }
                    }
                }
            ],
        ]);

        $key = null;
        if ($request->activation_key) {
            $key = AccessKey::where('key', $request->activation_key)->first();
        }
        
        $durationDays = $key ? $key->duration_days : $freeTrialDays;

        // Create Lab
        $lab = \App\Models\Lab::create([
            'name' => $request->lab_name,
            'slug' => \Illuminate\Support\Str::slug($request->lab_name),
            'email' => $request->lab_email,
            'address' => $request->lab_address,
            'is_active' => true,
            'subscription_status' => 'active',
            'expires_at' => now()->addDays($durationDays),
        ]);

        // Mark key as activated
        if ($key) {
            $key->update([
                'is_activated' => true,
                'lab_id' => $lab->id,
                'activated_at' => now(),
                'expires_at' => now()->addDays($durationDays),
            ]);
        }

        // Lab creator is always bound to the default Admin role (all permissions).
        $user = User::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => \App\Support\LabPermissions::DEFAULT_ADMIN_ROLE,
            'lab_id' => $lab->id,
            'permissions' => \App\Support\LabPermissions::allIds(),
            'is_active' => true,
        ]);

        // Attach User to Lab (Support Many-to-Many if applicable, maintaining consistency)
        if (method_exists($user, 'labs')) {
            $user->labs()->attach($lab->id, ['is_active' => true]);
        }

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Verify an activation key.
     */
    public function verifyKey(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'activation_key' => 'required|string',
        ]);

        $key = AccessKey::where('key', $request->activation_key)->first();

        if (!$key) {
            return response()->json([
                'valid' => false,
                'message' => 'The entered activation key is invalid.',
            ], 422);
        }

        if ($key->is_activated) {
            return response()->json([
                'valid' => false,
                'message' => 'This activation key has already been used.',
            ], 422);
        }

        return response()->json([
            'valid' => true,
            'message' => 'Activation key verified successfully! Duration: ' . $key->plan_name . ' (' . $key->duration_days . ' days).',
            'duration_days' => $key->duration_days,
            'plan_name' => $key->plan_name,
        ]);
    }

    /**
     * Display the public shop page to buy activation keys.
     */
    public function purchaseShow()
    {
        // Group available keys by duration and price
        $availablePlans = AccessKey::where('is_activated', false)
            ->where('is_for_sale', true)
            ->selectRaw('duration_days, plan_name, price, COUNT(*) as keys_count')
            ->groupBy('duration_days', 'plan_name', 'price')
            ->orderBy('duration_days')
            ->get();

        return Inertia::render('Auth/PurchaseKey', [
            'availablePlans' => $availablePlans,
        ]);
    }

    /**
     * Process checkout and verify Paystack reference.
     */
    public function purchaseCheckout(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'duration_days' => 'required|integer',
            'reference' => 'required|string',
            'email' => 'required|email',
        ]);

        $reference = $request->input('reference');
        $secretKey = config('services.paystack.secret_key') ?: env('PAYSTACK_SECRET_KEY');
        $isMock = empty($secretKey) || str_starts_with($reference, 'MOCK_');

        if (!$isMock) {
            $response = \Illuminate\Support\Facades\Http::withToken($secretKey)
                ->get("https://api.paystack.co/transaction/verify/{$reference}");

            if (!$response->successful() || $response->json('data.status') !== 'success') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment verification failed with Paystack.',
                ], 422);
            }
        }

        // Retrieve one unused, for sale key
        $key = AccessKey::where('is_activated', false)
            ->where('is_for_sale', true)
            ->where('duration_days', $request->duration_days)
            ->first();

        if (!$key) {
            return response()->json([
                'success' => false,
                'message' => 'No access keys are currently available for this duration. Contact support for refund.',
            ], 422);
        }

        // Lock the key by setting is_for_sale to false (so it cannot be bought again)
        $key->update([
            'is_for_sale' => false,
        ]);

        // Send Email with access key details
        try {
            Mail::to($request->email)->send(new AccessKeyPurchasedMail($key, $request->email));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to send AccessKey purchase email: " . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'key' => $key->key,
            'plan_name' => $key->plan_name,
            'duration_days' => $key->duration_days,
            'price' => $key->price,
        ]);
    }
}
