<?php

namespace App\Services;

use App\Models\Instrument;
use App\Models\InstrumentMessage;
use App\Models\InstrumentStagingResult;
use App\Models\InstrumentTestMap;
use App\Models\Specimen;
use App\Models\TestOrder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InstrumentIngestService
{
    public function __construct(
        protected InstrumentResultParser $parser,
        protected InstrumentPromoteService $promoteService,
    ) {
    }

    public function ingest(
        string $payload,
        ?Instrument $instrument = null,
        ?string $filename = null,
        string $source = 'upload',
        ?int $labId = null,
    ): InstrumentMessage {
        $labId = $labId ?: (Auth::user()?->lab_id ?? $instrument?->lab_id);
        if (!$labId) {
            throw new \RuntimeException('Lab context required for instrument ingest.');
        }

        return DB::transaction(function () use ($payload, $instrument, $filename, $source, $labId) {
            $message = InstrumentMessage::create([
                'lab_id' => $labId,
                'instrument_id' => $instrument?->id,
                'filename' => $filename,
                'source' => $source,
                'raw_payload' => $payload,
                'status' => 'pending',
                'received_by' => Auth::id(),
                'received_at' => now(),
            ]);

            try {
                $rows = $this->parser->parse($payload);
                if (!$rows) {
                    $message->update([
                        'status' => 'error',
                        'error_message' => 'No result rows could be parsed from the file.',
                        'parsed_count' => 0,
                    ]);
                    return $message->fresh(['stagingResults']);
                }

                $maps = $instrument
                    ? InstrumentTestMap::query()
                        ->where('instrument_id', $instrument->id)
                        ->where('is_active', true)
                        ->get()
                        ->keyBy(fn ($m) => strtoupper((string) $m->assay_code))
                    : collect();

                $created = 0;
                foreach ($rows as $row) {
                    $assay = strtoupper((string) ($row['assay_code'] ?? ''));
                    $map = $assay !== '' ? $maps->get($assay) : null;

                    [$specimen, $order, $matchStatus] = $this->resolveMatch(
                        $row['sample_id'] ?? null,
                        $row['order_number'] ?? null,
                        $map?->test_id
                    );

                    InstrumentStagingResult::create([
                        'lab_id' => $labId,
                        'instrument_message_id' => $message->id,
                        'instrument_id' => $instrument?->id,
                        'sample_id' => $row['sample_id'] ?? null,
                        'order_number' => $row['order_number'] ?? ($order?->order_number),
                        'assay_code' => $row['assay_code'] ?? null,
                        'test_id' => $map?->test_id,
                        'subtest_key' => $map?->subtest_key,
                        'result_value' => (string) $row['value'],
                        'units' => $map?->units_override ?: ($row['units'] ?? null),
                        'test_order_id' => $order?->id,
                        'specimen_id' => $specimen?->id,
                        'match_status' => $matchStatus,
                        'status' => 'pending',
                    ]);
                    $created++;
                }

                $message->update([
                    'status' => 'parsed',
                    'parsed_count' => $created,
                    'error_message' => null,
                ]);

                if ($instrument?->auto_promote) {
                    $pending = $message->stagingResults()->pending()->where('match_status', 'matched')->get();
                    foreach ($pending as $staging) {
                        try {
                            $this->promoteService->promote($staging, requireReasonIfLocked: false);
                        } catch (\Throwable $e) {
                            // leave pending for manual review
                        }
                    }
                    $remaining = $message->stagingResults()->pending()->count();
                    $message->update(['status' => $remaining ? 'partial' : 'done']);
                }

                return $message->fresh(['stagingResults.test', 'stagingResults.testOrder.patient', 'instrument']);
            } catch (\Throwable $e) {
                $message->update([
                    'status' => 'error',
                    'error_message' => $e->getMessage(),
                ]);
                return $message->fresh(['stagingResults']);
            }
        });
    }

    /**
     * @return array{0:?Specimen,1:?TestOrder,2:string}
     */
    protected function resolveMatch(?string $sampleId, ?string $orderNumber, ?int $preferredTestId): array
    {
        $specimen = null;
        $order = null;

        if ($sampleId) {
            $specimen = Specimen::query()->where('sample_id', $sampleId)->with('testOrder')->first();
            if ($specimen?->testOrder) {
                $order = $specimen->testOrder;
            }
        }

        if (!$order && $orderNumber) {
            $orders = TestOrder::query()->where('order_number', $orderNumber)->get();
            if ($preferredTestId) {
                $order = $orders->firstWhere('test_id', $preferredTestId) ?: $orders->first();
            } else {
                $order = $orders->count() === 1 ? $orders->first() : null;
                if ($orders->count() > 1) {
                    return [$specimen, null, 'ambiguous'];
                }
            }
        }

        // If sample matched a batch, prefer the order for the mapped test
        if ($specimen && $preferredTestId && $specimen->test_order_id) {
            $batchNumber = $specimen->testOrder?->order_number;
            if ($batchNumber) {
                $specific = TestOrder::query()
                    ->where('order_number', $batchNumber)
                    ->where('test_id', $preferredTestId)
                    ->first();
                if ($specific) {
                    $order = $specific;
                }
            }
        }

        if ($order || $specimen) {
            return [$specimen, $order, 'matched'];
        }

        return [null, null, 'unmatched'];
    }
}
