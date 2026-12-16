<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Standard Laboratory Report - {{ $orderNumber }}</title>
    <style>
        @page {
            margin: {{ $lab->pdf_margin_top ?? 1.20 }}in 12mm {{ $lab->pdf_margin_bottom ?? 45 }}mm 12mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #000;
            font-size: 11px;
            line-height: 1.25;
            margin: 0;
            padding: 0;
        }
        .header {
            position: fixed;
            top: -{{ $lab->pdf_margin_top ?? 1.20 }}in;
            left: -12mm;
            right: -12mm;
            width: calc(100% + 24mm);
            height: {{ $lab->pdf_margin_top ?? 1.20 }}in;
            text-align: center;
        }
        .footer {
            position: fixed;
            bottom: -{{ $lab->pdf_margin_bottom ?? 45 }}mm;
            left: -12mm;
            right: -12mm;
            width: calc(100% + 24mm);
            height: {{ $lab->pdf_margin_bottom ?? 45 }}mm;
            text-align: center;
        }
        .footer img, .header img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        h1 {
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0 0 10px;
        }
        table.meta, table.results {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.meta td, table.results th, table.results td {
            border: 1px solid #000;
            padding: 4px 6px;
            vertical-align: top;
        }
        table.results th {
            background: #e5e7eb;
            font-size: 9px;
            text-transform: uppercase;
            text-align: left;
        }
        .dept {
            background: #000;
            color: #fff;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 4px 6px;
            margin-top: 8px;
        }
        .abnormal { color: #b91c1c; font-weight: bold; }
        .italic { font-style: italic; }
        .pl-2 { padding-left: 14px !important; }
        .pl-3 { padding-left: 22px !important; }
        .comment-box {
            border: 1px solid #000;
            margin-bottom: 12px;
        }
        .comment-box .title {
            background: #e5e7eb;
            border-bottom: 1px solid #000;
            padding: 4px 6px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .comment-box .body { padding: 6px; font-size: 10px; }
        .sig-wrap { width: 100%; margin-top: 18px; }
        .sig-wrap td { border: none; vertical-align: bottom; }
        .end {
            text-align: center;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 16px;
            color: #444;
        }
    </style>
</head>
<body>
@php
    $first = $results->first();
    $patient = $first->testOrder->patient;
    $order = $first->testOrder;
    $age = $patient->age ?? 'N/A';
    $allVerified = $results->every(fn ($r) => (bool) $r->verified_at);
    $verifiedBy = $results->first(fn ($r) => $r->verifiedBy)?->verifiedBy;
    $enteredBy = $results->first(fn ($r) => $r->enteredBy)?->enteredBy
        ?? $results->first(fn ($r) => $r->verifiedBy)?->enteredBy;
    $verifiedAt = $results->filter(fn ($r) => $r->verified_at)->max('verified_at');
    $verifiedDateLabel = $verifiedAt ? \Carbon\Carbon::parse($verifiedAt)->format('d/m/Y') : null;
    $deptName = $order->test->department ?? '';
    $signatoryMode = (isset($lab) && method_exists($lab, 'signatoryModeForDepartment'))
        ? $lab->signatoryModeForDepartment($deptName)
        : 'single';
    $useDual = $signatoryMode === 'dual' && (bool) $verifiedBy;

    $shouldHideSignatureBlock = false;
    if (isset($lab) && is_array($lab->hidden_signature_departments)) {
        $rule = collect($lab->hidden_signature_departments)->first(
            fn ($d) => strcasecmp($d['name'] ?? '', $deptName) === 0
        );
        if ($rule) {
            $shouldHideSignatureBlock = !empty($rule['hide_when_verified']) ? true : !$verifiedBy;
        }
    }

    $flagFor = function ($value, $isAbnormal) {
        if (!$isAbnormal) return '';
        $v = (string) $value;
        if (str_contains($v, '(High)')) return 'H';
        if (str_contains($v, '(Low)')) return 'L';
        return '*';
    };
    $cleanValue = fn ($value) => preg_replace('/ \((High|Low)\)/', '', (string) ($value ?? '')) ?? '';

    $orderedSubs = function ($result) {
        $subresults = is_array($result->subtest_results) ? $result->subtest_results : [];
        $definitions = $result->testOrder->test->subtest_definitions ?? [];
        $selected = $result->testOrder->selected_subtests ?? [];
        $ordered = [];
        if (!empty($selected)) {
            foreach ($selected as $key) {
                $k = (string) $key;
                if (isset($subresults[$k])) $ordered[$k] = $subresults[$k];
            }
        } elseif (!empty($definitions)) {
            foreach ($definitions as $def) {
                $k = (string) ($def['id'] ?? $def['name'] ?? $def['investigation'] ?? '');
                if ($k !== '' && isset($subresults[$k])) $ordered[$k] = $subresults[$k];
            }
        }
        foreach ($subresults as $k => $sub) {
            if (!array_key_exists((string) $k, $ordered)) $ordered[(string) $k] = $sub;
        }
        return $ordered;
    };

    $grouped = $results->groupBy(fn ($r) => $r->testOrder->test->department ?: 'General');

    $inkHtml = function ($user, $imgHeight = 48) {
        if (!$user) return '<div style="height:' . (int) $imgHeight . 'px;">&nbsp;</div>';
        $name = e(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')));
        if (!empty($user->signature_base64)) {
            return '<img src="' . $user->signature_base64 . '" style="height:' . (int) $imgHeight . 'px;width:auto;max-width:130px;display:block;margin:0 auto;">';
        }
        return '<div style="font-style:italic;font-size:11px;line-height:' . (int) $imgHeight . 'px;height:' . (int) $imgHeight . 'px;text-align:center;">' . $name . '</div>';
    };
@endphp

    @if(!empty($lab->header_base64))
        <div class="header"><img src="{{ $lab->header_base64 }}" alt=""></div>
    @endif
    @if(!empty($lab->footer_base64))
        <div class="footer"><img src="{{ $lab->footer_base64 }}" alt=""></div>
    @endif

    <h1>Laboratory Report</h1>

    @php
        $showAmended = !isset($lab) || !method_exists($lab, 'showsAmendedIndicator') || $lab->showsAmendedIndicator();
    @endphp
    @if($showAmended && $results->contains(fn ($r) => $r->is_amended))
        <div style="border:1px solid #b45309;background:#fffbeb;padding:6px;margin-bottom:10px;font-size:10px;">
            <strong>AMENDED REPORT</strong>
            @foreach($results->where('is_amended', true) as $amd)
                @if($amd->amendment_reason)
                    <div>{{ $amd->testOrder->test->test_name ?? 'Test' }}: {{ $amd->amendment_reason }}</div>
                @endif
            @endforeach
        </div>
    @endif

    <table class="meta">
        <tr>
            <td style="width:50%;">
                <div><strong>Patient Name:</strong> {{ $patient->first_name }} {{ $patient->last_name }}</div>
                <div><strong>Patient ID:</strong> {{ $patient->patient_id }}</div>
                <div><strong>Sex / Age:</strong> {{ $patient->sex ?? 'N/A' }} / {{ $age }}</div>
                <div><strong>Phone:</strong> {{ $patient->phone ?? 'N/A' }}</div>
                @if(($order->patient_type ?? '') === 'hmo')
                    <div><strong>HMO:</strong> {{ $order->hmo->name ?? 'N/A' }}</div>
                    <div><strong>HMO Type:</strong> {{ strtoupper($order->hmo->type ?? 'N/A') }}</div>
                @elseif(($order->patient_type ?? '') === 'referred' || $order->hospital || $order->doctor)
                    @if($order->hospital)<div><strong>Ref. Hospital:</strong> {{ $order->hospital->name }}</div>@endif
                    @if($order->doctor)<div><strong>Ref. Doctor:</strong> {{ $order->doctor->name }}</div>@endif
                @else
                    <div><strong>Patient Type:</strong> Walk-in</div>
                @endif
            </td>
            <td style="width:50%;">
                <div><strong>Order No:</strong> {{ $orderNumber }}</div>
                <div><strong>Sample Type:</strong> {{ $order->sample_type ?? 'N/A' }}</div>
                <div><strong>Date Collected / Ordered:</strong> {{ optional($order->ordered_at)->format('d/m/Y') }}</div>
                <div><strong>Report Date:</strong> {{ optional($first->printed_at)->format('d/m/Y') ?: now()->format('d/m/Y') }}</div>
                <div><strong>Status:</strong> {{ $allVerified ? 'VERIFIED' : 'PRELIMINARY' }}</div>
                @if($verifiedDateLabel)
                    <div><strong>Date Verified:</strong> {{ $verifiedDateLabel }}</div>
                @endif
            </td>
        </tr>
    </table>

    @foreach($grouped as $department => $deptResults)
        <div class="dept">{{ $department }}</div>
        <table class="results">
            <thead>
                <tr>
                    <th style="width:32%;">Investigation</th>
                    <th style="width:28%;">Result</th>
                    <th style="width:8%;text-align:center;">Flag</th>
                    <th style="width:20%;">Reference Interval</th>
                    <th style="width:12%;">Unit</th>
                </tr>
            </thead>
            <tbody>
            @foreach($deptResults as $result)
                @php
                    $hasMain = filled(trim((string) ($result->result_value ?? '')));
                    $flag = $result->is_critical ? 'C' : $flagFor($result->result_value, $result->is_abnormal);
                    $subs = $orderedSubs($result);
                @endphp
                <tr>
                    <td class="{{ $result->testOrder->test->parent_id ? 'italic' : '' }}" style="{{ $result->testOrder->test->parent_id ? '' : 'font-weight:bold;' }}text-transform:uppercase;">
                        {{ $result->testOrder->test->test_name }}
                        @if($result->testOrder->test->test_code)
                            <div style="font-size:8px;text-transform:none;font-weight:normal;color:#555;">{{ $result->testOrder->test->test_code }}</div>
                        @endif
                    </td>
                    <td class="{{ ($result->is_critical || $result->is_abnormal) ? 'abnormal' : '' }}">
                        @if($hasMain)
                            {!! nl2br(e($cleanValue($result->result_value))) !!}{{ $result->is_critical ? ' *CRITICAL*' : '' }}
                        @endif
                    </td>
                    <td style="text-align:center;" class="{{ $flag ? 'abnormal' : '' }}">{{ $flag }}</td>
                    <td>{{ $hasMain ? ($result->reference_range ?? '') : '' }}</td>
                    <td>{{ $hasMain ? ($result->units ?? '') : '' }}</td>
                </tr>

                @foreach($subs as $sub)
                    <tr>
                        <td class="italic pl-2">{{ $sub['name'] ?? $sub['investigation'] ?? '' }}</td>
                        <td class="{{ !empty($sub['is_abnormal']) ? 'abnormal' : '' }}">{!! nl2br(e($sub['value'] ?? '')) !!}</td>
                        <td style="text-align:center;" class="{{ !empty($sub['is_abnormal']) ? 'abnormal' : '' }}">{{ $flagFor($sub['value'] ?? '', !empty($sub['is_abnormal'])) }}</td>
                        <td>{{ $sub['reference_range'] ?? $sub['reference_value'] ?? '' }}</td>
                        <td>{{ $sub['units'] ?? '' }}</td>
                    </tr>
                    @foreach(($sub['child_results'] ?? []) as $child)
                        <tr>
                            <td class="pl-3">&nbsp;</td>
                            <td class="{{ !empty($child['is_abnormal']) ? 'abnormal' : '' }}">{{ $child['value'] ?? '' }}</td>
                            <td style="text-align:center;" class="{{ !empty($child['is_abnormal']) ? 'abnormal' : '' }}">{{ $flagFor($child['value'] ?? '', !empty($child['is_abnormal'])) }}</td>
                            <td>{{ $child['reference_range'] ?? $child['reference_value'] ?? '' }}</td>
                            <td>{{ $child['units'] ?? '' }}</td>
                        </tr>
                    @endforeach
                @endforeach

                @if(is_array($result->culture_isolates) && count($result->culture_isolates))
                    <tr>
                        <td class="italic" style="font-weight:bold;text-transform:uppercase;">Culture Isolate</td>
                        <td colspan="4">
                            @foreach($result->culture_isolates as $iso)
                                @php $label = $iso['name'] ?? $iso['isolate_name'] ?? ''; $val = $iso['parasite_name'] ?? ''; @endphp
                                @if($label)
                                    <div>{{ $label }}{{ $val ? ' ('.$val.')' : '' }}</div>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                @endif

                @if(is_array($result->sensitivities) && count($result->sensitivities))
                    <tr>
                        <td style="font-weight:bold;text-transform:uppercase;">Sensitivity</td>
                        <td colspan="4">
                            @php
                                $items = [];
                                foreach ($result->sensitivities as $s) {
                                    $label = $s['name'] ?? $s['sensitivity_name'] ?? '';
                                    if (!$label) continue;
                                    if (($s['type'] ?? '') === 'number') {
                                        $n = (int) ($s['value'] ?? 0);
                                        $val = $n === 0 ? 'R' : str_repeat('+', max(0, $n));
                                    } else {
                                        $val = $s['value'] ?? '';
                                    }
                                    $items[] = $label . '[' . $val . ']';
                                }
                            @endphp
                            {{ implode(', ', $items) }}
                        </td>
                    </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    @endforeach

    @if($results->contains(fn ($r) => filled($r->notes)))
        <div class="comment-box">
            <div class="title">Comments / Interpretation</div>
            <div class="body">
                @foreach($results as $result)
                    @if(filled($result->notes))
                        <div style="margin-bottom:6px;">{!! $result->notes !!}</div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    <table class="sig-wrap">
        <tr>
            <td style="width:50%;text-align:left;">
                @if(!empty($lab->qr_code_base64))
                    <img src="{{ $lab->qr_code_base64 }}" style="width:56px;height:56px;">
                    <div style="font-size:8px;font-weight:bold;text-transform:uppercase;margin-top:2px;">Scan to Verify</div>
                @endif
            </td>
            <td style="width:50%;text-align:right;">
                @if(!$shouldHideSignatureBlock)
                    @if($useDual)
                        @php
                            // Keep SVG aspect (280x100) so date sits on the pad date line.
                            $padW = 196; $padH = 70; $inkH = 22;
                            $pad = $lab->signature_pad_base64 ?? null;
                        @endphp
                        <div style="position:relative;width:{{ $padW }}px;height:{{ $padH }}px;margin:0 48px 0 auto;">
                            @if($pad)
                                <img src="{{ $pad }}" width="{{ $padW }}" height="{{ $padH }}" style="position:absolute;left:0;top:0;width:{{ $padW }}px;height:{{ $padH }}px;z-index:0;">
                            @endif
                            {{-- SVG lines at 40% / 56% / 72% — slightly right of center --}}
                            <div style="position:absolute;left:20px;right:4px;top:12px;height:16px;text-align:center;z-index:2;overflow:hidden;">
                                {!! $inkHtml($enteredBy, $inkH) !!}
                            </div>
                            <div style="position:absolute;left:20px;right:4px;top:28px;height:14px;text-align:center;z-index:2;overflow:hidden;">
                                {!! $inkHtml($verifiedBy, min($inkH, 18)) !!}
                            </div>
                            <div style="position:absolute;left:20px;right:4px;top:48px;height:14px;text-align:center;z-index:2;font-size:7px;font-weight:600;line-height:1;">
                                @if($verifiedDateLabel) {{ $verifiedDateLabel }} @endif
                            </div>
                        </div>
                    @elseif($verifiedBy)
                        {{-- Single: further right, clears footer; no underline border --}}
                        <div style="width:180px;margin:0 -28px 0 auto;text-align:center;">
                            {!! $inkHtml($verifiedBy, 50) !!}
                            <div style="font-size:8px;font-weight:bold;text-transform:uppercase;margin-top:2px;">Med. Lab. Scientist.</div>
                            @if($verifiedDateLabel)
                                <div style="font-size:8px;font-weight:600;margin-top:3px;">Date Verified: {{ $verifiedDateLabel }}</div>
                            @endif
                        </div>
                    @endif
                @endif
            </td>
        </tr>
    </table>

    <div class="end">— End of Report — {{ $orderNumber }} —</div>
</body>
</html>
