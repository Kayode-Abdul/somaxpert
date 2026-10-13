<?php

namespace App\Http\Controllers\Lab;

use App\Models\Lab;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class LabSettingsController extends Controller
{
    /**
     * Display the lab settings form.
     */
    public function edit(Request $request): Response
    {
        $this->authorize('lab.settings');
        $user = $request->user();
        $lab = Lab::find($user->lab_id);

        // If no lab is active, try to find the first one they belong to
        if (!$lab && $user->labs()->exists()) {
            $lab = $user->labs()->first();
        }

        return Inertia::render('Lab/Settings', [
            'lab' => $lab,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the lab information.
     */
    public function update(Request $request)
    {
        $this->authorize('lab.settings');
        $lab = $request->user()->lab;

        if (!$lab) {
            return back()->withErrors(['error' => 'No laboratory associated with your account.']);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'sync_url' => 'nullable|url|max:255',
            'order_prefix' => 'nullable|string|max:10',
            'sample_prefix' => 'nullable|string|max:10',
            'currency' => 'nullable|string|max:10',
            'pdf_margin_top' => 'nullable|numeric|min:0|max:10',
            'pdf_margin_bottom' => 'nullable|numeric|min:0|max:100',
            'web_margin_top' => 'nullable|numeric|min:0|max:10',
            'web_margin_bottom' => 'nullable|numeric|min:0|max:20',
            'header_image' => 'nullable|image|max:2048', // 2MB Max
            'footer_image' => 'nullable|image|max:2048', // 2MB Max
            'hidden_signature_departments' => 'nullable|array',
            'hidden_signature_departments.*.name' => 'required|string|max:255',
            'hidden_signature_departments.*.hide_when_verified' => 'boolean',
        ]);

        $updateData = collect($validated)->except(['header_image', 'footer_image'])->toArray();

        if ($request->hasFile('header_image')) {
            if ($lab->header_image_path) {
                Storage::disk('public')->delete($lab->header_image_path);
            }
            $path = $request->file('header_image')->store("lab/{$lab->slug}/headers", 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
            $updateData['header_image_path'] = $path;
        }

        if ($request->hasFile('footer_image')) {
            if ($lab->footer_image_path) {
                Storage::disk('public')->delete($lab->footer_image_path);
            }
            $path = $request->file('footer_image')->store("lab/{$lab->slug}/footers", 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
            $updateData['footer_image_path'] = $path;
        }

        $lab->update($updateData);

        return Redirect::route('lab.settings.edit')->with('success', 'Laboratory settings updated successfully.');
    }
}