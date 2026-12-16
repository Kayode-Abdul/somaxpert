<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $emailChanging = array_key_exists('email', $validated)
            && strcasecmp((string) $validated['email'], (string) $user->email) !== 0;

        if ($emailChanging && !$request->session()->pull('otp_verified_update_email')) {
            throw ValidationException::withMessages([
                'email' => 'OTP verification is required before changing your email address.',
            ]);
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('success', 'Profile updated successfully.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Update the lab logo.
     */
    public function updateLabLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => \App\Support\ImageUpload::rules(true, 2048),
        ]);

        $user = $request->user();
        $lab = $user->lab;

        if (!$lab) {
            return back()->withErrors(['error' => 'No laboratory associated with this user.']);
        }

        // Only allow users with lab.settings permission (admins, supervisors, or assigned staff) to update the logo
        if (!$user->can('lab.settings')) {
            return back()->withErrors(['error' => 'Unauthorized.']);
        }

        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($lab->logo_path) {
                Storage::disk('public')->delete($lab->logo_path);
            }

            $path = $request->file('logo')->store("lab/{$lab->slug}/logos", 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
            $lab->update(['logo_path' => $path]);
        }

        return Redirect::route('profile.edit')->with('success', 'Laboratory logo updated successfully.');
    }
}