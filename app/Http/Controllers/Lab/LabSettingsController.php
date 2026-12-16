<?php

namespace App\Http\Controllers\Lab;

use App\Models\Department;
use App\Models\Lab;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Validation\Rule;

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

        $departments = [];
        if ($lab) {
            $departments = Department::query()
                ->where('lab_id', $lab->id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return Inertia::render('Lab/Settings', [
            'lab' => $lab,
            'departments' => $departments,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the lab information.
     */
    public function update(Request $request)
    {
        $this->authorize('lab.settings');
        $user = $request->user();
        $lab = $user->lab ?: Lab::find($user->lab_id);

        // Match edit(): fall back to first lab membership when lab_id relation is empty
        if (!$lab && $user->labs()->exists()) {
            $lab = $user->labs()->first();
        }

        if (!$lab) {
            return back()->withErrors(['error' => 'No laboratory associated with your account.']);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'sync_url' => [
                'nullable',
                'url:http,https',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value) || trim($value) === '') {
                        return;
                    }
                    $host = strtolower((string) parse_url(trim($value), PHP_URL_HOST));
                    $isLocalOrIp = $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false;
                    if ($host === '' || (!$isLocalOrIp && !str_contains($host, '.'))) {
                        $fail('The sync URL must include a valid domain name (e.g. https://somaxpert.com/api/sync).');
                    }
                },
            ],
            'order_prefix' => 'nullable|string|max:10',
            'sample_prefix' => 'nullable|string|max:10',
            'currency' => 'nullable|string|max:10',
            'pdf_margin_top' => 'nullable|numeric|min:0|max:10',
            'pdf_margin_bottom' => 'nullable|numeric|min:0|max:100',
            'web_margin_top' => 'nullable|numeric|min:0|max:10',
            'web_margin_bottom' => 'nullable|numeric|min:0|max:20',
            'header_image' => \App\Support\ImageUpload::rules(false, 2048),
            'footer_image' => \App\Support\ImageUpload::rules(false, 2048),
            'signature_pad_image' => \App\Support\ImageUpload::rules(false, 2048),
            'hidden_signature_departments' => 'nullable|array',
            'hidden_signature_departments.*.name' => 'required|string|max:255',
            'hidden_signature_departments.*.hide_when_verified' => 'sometimes|boolean',
            'signatory_rules' => 'nullable|array',
            'signatory_rules.default_mode' => ['nullable', Rule::in(['single', 'dual'])],
            'signatory_rules.departments' => 'nullable|array',
            'signatory_rules.departments.*.name' => 'required_with:signatory_rules.departments|string|max:255',
            'signatory_rules.departments.*.mode' => ['required_with:signatory_rules.departments', Rule::in(['single', 'dual'])],
            'qc_block_verify_on_fail' => 'nullable|boolean',
            'show_amended_indicator' => 'nullable|boolean',
        ]);

        $updateData = collect($validated)->except(['header_image', 'footer_image', 'signature_pad_image'])->toArray();

        // Always persist explicit 0/1 — unchecked boxes must not be silently dropped.
        $qcBlock = $request->boolean('qc_block_verify_on_fail');
        $showAmended = $request->boolean('show_amended_indicator');
        $updateData['qc_block_verify_on_fail'] = $qcBlock;
        $updateData['show_amended_indicator'] = $showAmended;

        if (!Schema::hasColumn($lab->getTable(), 'show_amended_indicator')) {
            return back()
                ->withInput()
                ->withErrors([
                    'show_amended_indicator' => 'Database is missing show_amended_indicator. On the live server run: php artisan migrate --force',
                ]);
        }

        if (isset($updateData['signatory_rules'])) {
            $updateData['signatory_rules'] = [
                'default_mode' => $updateData['signatory_rules']['default_mode'] ?? 'single',
                'departments' => array_values(array_filter(
                    $updateData['signatory_rules']['departments'] ?? [],
                    fn ($row) => is_array($row) && filled($row['name'] ?? null)
                )),
            ];
        }

        $slug = $lab->slug ?: ('lab-' . $lab->id);

        try {
            if ($request->hasFile('header_image')) {
                if ($lab->header_image_path) {
                    Storage::disk('public')->delete($lab->header_image_path);
                }
                $path = $request->file('header_image')->store("lab/{$slug}/headers", 'public');
                if (!$path) {
                    throw new \RuntimeException('Header image could not be stored. Check storage permissions.');
                }
                \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
                $updateData['header_image_path'] = $path;
            }

            if ($request->hasFile('footer_image')) {
                if ($lab->footer_image_path) {
                    Storage::disk('public')->delete($lab->footer_image_path);
                }
                $path = $request->file('footer_image')->store("lab/{$slug}/footers", 'public');
                if (!$path) {
                    throw new \RuntimeException('Footer image could not be stored. Check storage permissions.');
                }
                \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
                $updateData['footer_image_path'] = $path;
            }

            if ($request->hasFile('signature_pad_image')) {
                if ($lab->signature_pad_path) {
                    Storage::disk('public')->delete($lab->signature_pad_path);
                }
                $path = $request->file('signature_pad_image')->store("lab/{$slug}/signature-pads", 'public');
                if (!$path) {
                    throw new \RuntimeException('Signature pad image could not be stored. Check storage permissions.');
                }
                \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
                $updateData['signature_pad_path'] = $path;
            }
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'header_image' => 'Image upload failed on the server. Ensure storage/app/public is writable and the public/storage link exists.',
                ]);
        }

        // forceFill so a stale Lab::$fillable on a partial deploy cannot silently drop this flag.
        $lab->forceFill($updateData)->save();

        $lab->refresh();
        if ((bool) $lab->show_amended_indicator !== $showAmended) {
            return back()
                ->withInput()
                ->withErrors([
                    'show_amended_indicator' => 'Amendment setting did not save. Confirm the migration ran and Lab model includes show_amended_indicator.',
                ]);
        }

        return Redirect::route('lab.settings.edit')->with('success', 'Laboratory settings updated successfully.');
    }
}