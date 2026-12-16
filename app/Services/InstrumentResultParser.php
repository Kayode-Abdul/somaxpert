<?php

namespace App\Services;

/**
 * Parses analyzer export files into normalized rows.
 * Supported:
 *  - CSV with headers: sample_id|sample, assay_code|assay|test_code, value|result, units|unit
 *  - Pipe/ASTM-like lines containing R|...|^ASSAY|VALUE|UNITS
 *  - Simple TSV same as CSV
 */
class InstrumentResultParser
{
    /**
     * @return array<int, array{sample_id:?string,order_number:?string,assay_code:?string,value:string,units:?string}>
     */
    public function parse(string $payload): array
    {
        $payload = trim(str_replace("\r\n", "\n", $payload));
        if ($payload === '') {
            return [];
        }

        if ($this->looksLikeCsv($payload)) {
            return $this->parseCsv($payload);
        }

        return $this->parseAstmLike($payload);
    }

    protected function looksLikeCsv(string $payload): bool
    {
        $first = strtolower(strtok($payload, "\n") ?: '');
        return str_contains($first, 'sample') || str_contains($first, 'assay') || str_contains($first, ',');
    }

    protected function parseCsv(string $payload): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $payload))));
        if (!$lines) {
            return [];
        }

        $delimiter = substr_count($lines[0], "\t") > substr_count($lines[0], ',') ? "\t" : ',';
        $headers = array_map(fn ($h) => strtolower(trim($h, " \t\"'")), str_getcsv(array_shift($lines), $delimiter));
        $map = [
            'sample_id' => $this->findHeader($headers, ['sample_id', 'sample', 'specimen', 'barcode', 'sid']),
            'order_number' => $this->findHeader($headers, ['order_number', 'order', 'orderno', 'accession']),
            'assay_code' => $this->findHeader($headers, ['assay_code', 'assay', 'test_code', 'test', 'analyte', 'code']),
            'value' => $this->findHeader($headers, ['value', 'result', 'result_value', 'measurement']),
            'units' => $this->findHeader($headers, ['units', 'unit', 'uom']),
        ];

        $rows = [];
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            $value = $map['value'] !== null ? trim((string) ($cols[$map['value']] ?? '')) : '';
            if ($value === '') {
                continue;
            }
            $rows[] = [
                'sample_id' => $map['sample_id'] !== null ? $this->clean($cols[$map['sample_id']] ?? null) : null,
                'order_number' => $map['order_number'] !== null ? $this->clean($cols[$map['order_number']] ?? null) : null,
                'assay_code' => $map['assay_code'] !== null ? $this->clean($cols[$map['assay_code']] ?? null) : null,
                'value' => $value,
                'units' => $map['units'] !== null ? $this->clean($cols[$map['units']] ?? null) : null,
            ];
        }

        return $rows;
    }

    protected function parseAstmLike(string $payload): array
    {
        $rows = [];
        $currentSample = null;
        $currentOrder = null;

        foreach (explode("\n", $payload) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = explode('|', $line);
            $record = strtoupper(substr($parts[0] ?? '', 0, 1));

            if ($record === 'P' || str_starts_with(strtoupper($parts[0] ?? ''), 'P|')) {
                // Patient / specimen hints often in field 3-5 depending on dialect
                $currentSample = $this->clean($parts[3] ?? $parts[2] ?? null) ?: $currentSample;
            }

            if ($record === 'O') {
                $currentOrder = $this->clean($parts[2] ?? $parts[3] ?? null) ?: $currentOrder;
                $maybeSample = $this->clean($parts[3] ?? null);
                if ($maybeSample) {
                    $currentSample = $maybeSample;
                }
            }

            if ($record === 'R') {
                // Common: R|1|^^ASSAY^|VALUE|UNITS|
                $assayField = $parts[2] ?? '';
                $assay = $assayField;
                if (str_contains($assayField, '^')) {
                    $bits = array_values(array_filter(explode('^', $assayField)));
                    $assay = end($bits) ?: $assayField;
                }
                $value = trim((string) ($parts[3] ?? ''));
                $units = $this->clean($parts[4] ?? null);
                if ($value !== '') {
                    $rows[] = [
                        'sample_id' => $currentSample,
                        'order_number' => $currentOrder,
                        'assay_code' => $this->clean($assay),
                        'value' => $value,
                        'units' => $units,
                    ];
                }
            }
        }

        return $rows;
    }

    protected function findHeader(array $headers, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $idx = array_search($candidate, $headers, true);
            if ($idx !== false) {
                return (int) $idx;
            }
        }

        return null;
    }

    protected function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value, " \t\"'");
        return $v === '' ? null : $v;
    }
}
