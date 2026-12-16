<?php

namespace App\Services;

use App\Models\InstrumentStagingResult;
use App\Models\TestOrder;
use App\Models\TestResult;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstrumentPromoteService
{
    public function __construct(
        protected ResultAmendmentService $amendmentService,
        protected CriticalValueService $criticalValueService,
    ) {
    }

    public function promote(InstrumentStagingResult $staging, bool $requireReasonIfLocked = true, ?string $amendReason = null): TestResult
    {
        if ($staging->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only pending staging rows can be promoted.']);
        }

        $staging->loadMissing(['test', 'testOrder.test']);

        $order = $staging->test_order_id
            ? TestOrder::with('test')->find($staging->test_order_id)
            : null;

        if (!$order && $staging->test_id && $staging->order_number) {
            $order = TestOrder::with('test')
                ->where('order_number', $staging->order_number)
                ->where('test_id', $staging->test_id)
                ->first();
        }

        if (!$order && $staging->test_id && $staging->sample_id) {
            $specimenOrderId = \App\Models\Specimen::query()
                ->where('sample_id', $staging->sample_id)
                ->value('test_order_id');
            if ($specimenOrderId) {
                $batch = TestOrder::find($specimenOrderId)?->order_number;
                if ($batch) {
                    $order = TestOrder::with('test')
                        ->where('order_number', $batch)
                        ->where('test_id', $staging->test_id)
                        ->first() ?: TestOrder::with('test')->find($specimenOrderId);
                }
            }
        }

        if (!$order) {
            throw ValidationException::withMessages([
                'match' => 'Cannot promote: no matching test order. Link sample/order and assay map first.',
            ]);
        }

        if ($staging->test_id && (int) $order->test_id !== (int) $staging->test_id) {
            // Prefer exact mapped test within same batch
            $better = TestOrder::with('test')
                ->where('order_number', $order->order_number)
                ->where('test_id', $staging->test_id)
                ->first();
            if ($better) {
                $order = $better;
            }
        }

        return DB::transaction(function () use ($staging, $order, $requireReasonIfLocked, $amendReason) {
            $existing = TestResult::where('test_order_id', $order->id)->first();
            $payload = [
                'test_order_id' => $order->id,
                'result_value' => $staging->result_value,
                'units' => $staging->units ?: $order->test?->units,
                'reference_range' => $order->test?->reference_range,
                'entered_by' => Auth::id(),
                'lab_id' => $order->lab_id,
            ];

            if ($staging->subtest_key) {
                $subs = is_array($existing?->subtest_results) ? $existing->subtest_results : [];
                $key = (string) $staging->subtest_key;
                $subs[$key] = array_merge($subs[$key] ?? [], [
                    'name' => $key,
                    'value' => $staging->result_value,
                    'units' => $staging->units,
                ]);
                $payload['subtest_results'] = $subs;
                // Keep prior main value if any
                if ($existing?->result_value) {
                    $payload['result_value'] = $existing->result_value;
                } else {
                    $payload['result_value'] = '';
                }
            }

            if ($existing && $this->amendmentService->isLocked($existing)) {
                if ($requireReasonIfLocked) {
                    $reason = trim((string) $amendReason);
                    if ($reason === '') {
                        $reason = 'Instrument import amendment';
                    }
                } else {
                    $reason = trim((string) $amendReason) ?: 'Auto-promoted instrument amendment';
                }
                $payload = $this->amendmentService->prepareAmendment($existing, $payload, $reason);
            }

            $result = TestResult::updateOrCreate(
                ['test_order_id' => $order->id],
                $payload
            );

            if (!empty($result->result_value) || !empty($result->subtest_results)) {
                $order->update(['status' => 'completed']);
            }

            $this->criticalValueService->syncForResult($result->fresh(['testOrder.test']));

            $staging->update([
                'status' => 'promoted',
                'test_order_id' => $order->id,
                'promoted_result_id' => $result->id,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'match_status' => 'matched',
            ]);

            $message = $staging->message;
            if ($message) {
                $remaining = $message->stagingResults()->pending()->count();
                $message->update(['status' => $remaining ? 'partial' : 'done']);
            }

            return $result;
        });
    }

    public function reject(InstrumentStagingResult $staging, ?string $reason = null): void
    {
        $staging->update([
            'status' => 'rejected',
            'reject_reason' => $reason,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        $message = $staging->message;
        if ($message) {
            $remaining = $message->stagingResults()->pending()->count();
            $message->update(['status' => $remaining ? 'partial' : 'done']);
        }
    }
}
