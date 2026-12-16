<?php

namespace App\Services;

use App\Models\CriticalAlert;
use App\Models\TestResult;
use Illuminate\Support\Facades\Auth;

class CriticalValueService
{
    /**
     * Extract a leading numeric value from a result string (strips High/Low suffixes).
     */
    public function parseNumeric(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $clean = preg_replace('/\s*\((High|Low)\)\s*/i', '', $value);
        $clean = trim((string) $clean);

        if ($clean === '') {
            return null;
        }

        if (is_numeric($clean)) {
            return (float) $clean;
        }

        if (preg_match('/^[-+]?\d*\.?\d+(?:[eE][-+]?\d+)?/', $clean, $m)) {
            return (float) $m[0];
        }

        return null;
    }

    /**
     * @return 'L'|'H'|null
     */
    public function flagFor(?float $number, $criticalLow, $criticalHigh): ?string
    {
        if ($number === null) {
            return null;
        }

        if ($criticalLow !== null && $criticalLow !== '' && $number < (float) $criticalLow) {
            return 'L';
        }

        if ($criticalHigh !== null && $criticalHigh !== '' && $number > (float) $criticalHigh) {
            return 'H';
        }

        return null;
    }

    /**
     * Recompute critical hits for a result, upsert open alerts, clear stale ones.
     *
     * @return array<int, array{analyte: string, flag: string, value: string, low: mixed, high: mixed}>
     */
    public function syncForResult(TestResult $result): array
    {
        $result->loadMissing(['testOrder.test']);
        $test = $result->testOrder?->test;
        $hits = [];

        if ($test) {
            $mainFlag = $this->flagFor(
                $this->parseNumeric($result->result_value),
                $test->critical_low,
                $test->critical_high
            );
            if ($mainFlag) {
                $hits[] = [
                    'analyte' => $test->test_name,
                    'flag' => $mainFlag,
                    'value' => (string) $result->result_value,
                    'low' => $test->critical_low,
                    'high' => $test->critical_high,
                ];
            }

            $subs = is_array($result->subtest_results) ? $result->subtest_results : [];
            $defs = is_array($test->subtest_definitions) ? $test->subtest_definitions : [];
            $defsByKey = [];
            foreach ($defs as $def) {
                if (!is_array($def)) {
                    continue;
                }
                $key = (string) ($def['id'] ?? $def['name'] ?? $def['investigation'] ?? '');
                if ($key !== '') {
                    $defsByKey[$key] = $def;
                }
                if (!empty($def['name'])) {
                    $defsByKey[(string) $def['name']] = $def;
                }
            }

            foreach ($subs as $key => $sub) {
                if (!is_array($sub)) {
                    continue;
                }
                $def = $defsByKey[(string) $key] ?? $defsByKey[(string) ($sub['name'] ?? '')] ?? null;
                $low = $def['critical_low'] ?? null;
                $high = $def['critical_high'] ?? null;
                if (($low === null || $low === '') && ($high === null || $high === '')) {
                    continue;
                }
                $raw = isset($sub['value']) ? (string) $sub['value'] : '';
                $flag = $this->flagFor($this->parseNumeric($raw), $low, $high);
                if (!$flag) {
                    continue;
                }
                $hits[] = [
                    'analyte' => (string) ($sub['name'] ?? $sub['investigation'] ?? $key),
                    'flag' => $flag,
                    'value' => $raw,
                    'low' => $low,
                    'high' => $high,
                ];
            }
        }

        $isCritical = count($hits) > 0;
        $updates = [];
        if ((bool) $result->is_critical !== $isCritical) {
            $updates['is_critical'] = $isCritical;
        }
        if ($isCritical && !$result->is_abnormal) {
            $updates['is_abnormal'] = true;
        }
        if ($updates) {
            $result->update($updates);
        }

        $openAlerts = CriticalAlert::withoutGlobalScopes()
            ->where('test_result_id', $result->id)
            ->whereNull('acknowledged_at')
            ->get();

        $activeKeys = [];
        foreach ($hits as $hit) {
            $key = strtolower($hit['analyte'] . '|' . $hit['flag']);
            $activeKeys[$key] = true;

            $existing = $openAlerts->first(function ($alert) use ($hit) {
                return strcasecmp((string) $alert->analyte, $hit['analyte']) === 0
                    && strtoupper((string) $alert->flag) === strtoupper($hit['flag']);
            });

            if ($existing) {
                $existing->update([
                    'result_value' => $hit['value'],
                    'critical_low' => $hit['low'],
                    'critical_high' => $hit['high'],
                    'test_name' => $test?->test_name,
                    'detected_at' => now(),
                    'detected_by' => Auth::id() ?? $existing->detected_by,
                ]);
                continue;
            }

            CriticalAlert::create([
                'lab_id' => $result->lab_id ?? $result->testOrder?->lab_id,
                'test_result_id' => $result->id,
                'test_name' => $test?->test_name,
                'analyte' => $hit['analyte'],
                'result_value' => $hit['value'],
                'flag' => $hit['flag'],
                'critical_low' => $hit['low'],
                'critical_high' => $hit['high'],
                'detected_at' => now(),
                'detected_by' => Auth::id(),
            ]);
        }

        foreach ($openAlerts as $alert) {
            $key = strtolower((string) $alert->analyte . '|' . $alert->flag);
            if (!isset($activeKeys[$key])) {
                $alert->delete();
            }
        }

        return $hits;
    }
}
