<?php

namespace App\Services;

use App\Models\Lab;
use App\Models\TestResult;
use App\Models\TestResultRevision;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ResultAmendmentService
{
    public function isLocked(?TestResult $result): bool
    {
        if (!$result) {
            return false;
        }

        return $result->verified_at !== null || $result->printed_at !== null;
    }

    /**
     * Lab policy: high labs usually require a reason + show the Amended indicator.
     * Low labs can disable that in Lab Settings (show_amended_indicator = false).
     */
    public function requiresAmendmentReason(?TestResult $result = null, ?Lab $lab = null): bool
    {
        $lab = $lab
            ?? ($result?->lab_id ? Lab::query()->find($result->lab_id) : null)
            ?? ($result?->relationLoaded('testOrder') ? $result->testOrder?->lab : null)
            ?? Auth::user()?->lab;

        if (!$lab) {
            return true; // safe default when lab context is missing
        }

        return $lab->showsAmendedIndicator();
    }

    /**
     * Snapshot the current result as a revision, then prepare fields for the amended live row.
     *
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    public function prepareAmendment(TestResult $existing, array $incoming, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '' && $this->requiresAmendmentReason($existing)) {
            throw ValidationException::withMessages([
                'amend_reason' => 'An amendment reason is required for verified or printed results.',
            ]);
        }

        if ($reason === '') {
            $reason = 'Result corrected after release.';
        }

        $currentRevision = max(1, (int) ($existing->revision ?: 1));

        TestResultRevision::create([
            'lab_id' => $existing->lab_id ?? $existing->testOrder?->lab_id,
            'test_result_id' => $existing->id,
            'revision' => $currentRevision,
            'result_value' => $existing->result_value,
            'subtest_results' => $existing->subtest_results,
            'sensitivities' => $existing->sensitivities,
            'culture_isolates' => $existing->culture_isolates,
            'reference_range' => $existing->reference_range,
            'units' => $existing->units,
            'is_abnormal' => (bool) $existing->is_abnormal,
            'is_critical' => (bool) $existing->is_critical,
            'notes' => $existing->notes,
            'verified_by' => $existing->verified_by,
            'verified_at' => $existing->verified_at,
            'printed_at' => $existing->printed_at,
            'entered_by' => $existing->entered_by,
            'reason' => $reason,
            'amended_by' => Auth::id(),
            'amended_at' => now(),
        ]);

        $incoming['revision'] = $currentRevision + 1;
        $incoming['is_amended'] = true;
        $incoming['amendment_reason'] = $reason;
        $incoming['amended_at'] = now();
        $incoming['amended_by'] = Auth::id();
        // Force re-verification; keep original printed_at for audit of first release.
        $incoming['verified_at'] = null;
        $incoming['verified_by'] = null;

        return $incoming;
    }
}
