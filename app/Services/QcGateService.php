<?php

namespace App\Services;

use App\Models\Lab;
use App\Models\QcResult;
use App\Models\TestResult;
use Carbon\Carbon;

class QcGateService
{
    /**
     * If lab setting enabled, block verify when today's QC for this test has a failed point.
     */
    public function assertVerifyAllowed(TestResult $testResult): void
    {
        $testResult->loadMissing(['testOrder.test', 'testOrder.lab']);
        $lab = $testResult->testOrder?->lab ?? Lab::find($testResult->lab_id);
        if (!$lab || !$lab->qc_block_verify_on_fail) {
            return;
        }

        $testId = $testResult->testOrder?->test_id;
        if (!$testId) {
            return;
        }

        $start = Carbon::today()->startOfDay();
        $end = Carbon::today()->endOfDay();

        $failed = QcResult::query()
            ->where('rule_status', 'fail')
            ->whereHas('run', function ($q) use ($start, $end) {
                $q->whereBetween('run_at', [$start, $end]);
            })
            ->whereHas('lot.material', function ($q) use ($testId) {
                $q->where('test_id', $testId)->where('is_active', true);
            })
            ->exists();

        if ($failed) {
            abort(403, 'Verification blocked: QC failed today for this test. Resolve QC before verifying patient results.');
        }
    }
}
