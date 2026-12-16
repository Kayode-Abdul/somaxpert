<?php

namespace App\Services;

use App\Models\QcLot;
use App\Models\QcResult;

class WestgardRulesService
{
    /**
     * Evaluate a QC measurement against lot targets and prior point (same lot).
     *
     * @return array{z_score: ?float, flags: string[], rule_status: string}
     */
    public function evaluate(float $value, QcLot $lot, ?QcResult $previousSameLot = null): array
    {
        $flags = [];
        $status = 'pass';

        $mean = $lot->mean !== null ? (float) $lot->mean : null;
        $sd = $lot->sd !== null && (float) $lot->sd > 0 ? (float) $lot->sd : null;
        $min = $lot->min_value !== null ? (float) $lot->min_value : null;
        $max = $lot->max_value !== null ? (float) $lot->max_value : null;

        $z = null;
        if ($mean !== null && $sd !== null) {
            $z = ($value - $mean) / $sd;

            // 1-2s warning
            if (abs($z) >= 2 && abs($z) < 3) {
                $flags[] = '1-2s';
                $status = 'warn';
            }

            // 1-3s reject
            if (abs($z) >= 3) {
                $flags[] = '1-3s';
                $status = 'fail';
            }

            // 2-2s: this and previous same side beyond 2SD
            if ($previousSameLot && $previousSameLot->z_score !== null) {
                $prevZ = (float) $previousSameLot->z_score;
                if (abs($z) >= 2 && abs($prevZ) >= 2 && (($z > 0 && $prevZ > 0) || ($z < 0 && $prevZ < 0))) {
                    $flags[] = '2-2s';
                    $status = 'fail';
                }

                // R-4s: consecutive difference >= 4SD
                if (abs($z - $prevZ) >= 4) {
                    $flags[] = 'R-4s';
                    $status = 'fail';
                }
            }
        } elseif ($min !== null || $max !== null) {
            // Fallback absolute range when mean/SD not configured
            if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
                $flags[] = 'range';
                $status = 'fail';
            }
        }

        return [
            'z_score' => $z !== null ? round($z, 4) : null,
            'flags' => array_values(array_unique($flags)),
            'rule_status' => $status,
        ];
    }

    public function previousResultForLot(int $lotId, ?int $excludeResultId = null): ?QcResult
    {
        $q = QcResult::query()
            ->where('qc_lot_id', $lotId)
            ->orderByDesc('id');

        if ($excludeResultId) {
            $q->where('id', '!=', $excludeResultId);
        }

        return $q->first();
    }

    /**
     * Roll up point statuses into a run status.
     */
    public function rollupStatus(array $pointStatuses): string
    {
        if (in_array('fail', $pointStatuses, true)) {
            return 'rejected';
        }
        if (in_array('warn', $pointStatuses, true)) {
            return 'warning';
        }

        return 'accepted';
    }
}
