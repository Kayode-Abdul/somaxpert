<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Laboratory Report - {{ $results->first()->testOrder->order_number }}</title>
    <style>
        /* Define page margins for the whole document */
        @page {
            margin: {{ $lab->pdf_margin_top ?? 1.20 }}in 15mm {{ $lab->pdf_margin_bottom ?? 45 }}mm 15mm;
            /* Prevent browser print UI from injecting URL/title into PDF/print margins */
            @top-left { content: none; }
            @top-center { content: none; }
            @top-right { content: none; }
            @bottom-left { content: none; }
            @bottom-center { content: none; }
            @bottom-right { content: none; }
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #000;
            background-color: #fff;
            line-height: 1.1;
            margin: 0;
            padding: 0;
        }

        .watermark {
            position: fixed;
            top: 40%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 60px;
            font-weight: bold;
            color: rgba(200, 200, 200, 0.25);
            text-align: center;
            z-index: -10;
            white-space: nowrap;
            width: 100%;
        }

        /* Fixed header sits in the top margin area */
        .header {
            position: fixed;
            top: -{{ $lab->pdf_margin_top ?? 1.20 }}in;
            left: -15mm;
            right: -15mm;
            width: calc(100% + 30mm);
            height: {{ $lab->pdf_margin_top ?? 1.20 }}in;
            text-align: center;
        }

        /* Fixed footer sits in the bottom margin area */
        .footer {
            position: fixed;
            bottom: -{{ $lab->pdf_margin_bottom ?? 45 }}mm;
            left: -15mm;
            right: -15mm;
            width: calc(100% + 30mm);
            height: {{ $lab->pdf_margin_bottom ?? 45 }}mm;
            text-align: center;
            padding: 0;
            margin: 0;
        }
        .footer img {
            display: block;
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .main-content {
            width: 100%;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #000;
        }

        .report-title {
            font-size: 11px;
            font-weight: bold;
            margin-top: 10px;
            text-transform: uppercase;
            color: #000;
        }

        .section {
            margin-bottom: 5px;
            width: 100%;
        }

        .section-report-title {
            font-size: 11px;
            font-weight: bold;
            color: #000;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 3px;
            margin-bottom: 5px;
            text-align: center;
            text-transform: uppercase;
        }

        table.result-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            padding: 0;
            border-spacing: 0;
            table-layout: fixed;
        }

        table.result-table th, 
        table.result-table td {
            padding: 0;
            text-align: left;
            font-size: 10px;
            line-height: 1.0;
            border: none;
            color: #000;
            margin: 0;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        /* Ensure images inside notes don't exceed page width */
        .notes-content img {
            max-width: 100% !important;
            height: auto !important;
            display: block;
        }

        table.result-table th, 
        table.result-table td {
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.result-table th {
            padding-bottom: 10px;
            font-size: 8px;
        }

        table.result-table td {
            padding-top: 2px;
            padding-bottom: 2px;
        }

        .info-grid {
            display: table;
            width: 100%;
        }

        .info-item {
            display: table-cell;
            width: 50%;
            padding: 4px 0;
            font-size: 10px;
            line-height: 1.5;
        }

        .abnormal {
            color: #000;
            font-weight: bold;
        }

        /* 1. PDF Signature Block (Absolute Bottom of content area) */
        .signatures-pdf {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
            page-break-inside: avoid;
        }

        .signature-spacer {
            height: 90px; /* Reserve space so content doesn't overlap signature */
        }
        .signature-spacer.dual {
            /* Compact dual pad (~70px) + 150px PDF lift */
            height: 250px;
        }

        /* 2. Web Print Signature Block (Standard Flow) */
        .signatures-web {
            display: none; /* Hidden by default */
            width: 100%;
            padding-top: 30px;
            margin-top: 30px;
            page-break-inside: avoid;
        }

        @media print {
            .signatures-pdf, .signature-spacer {
                display: none !important; /* Hide absolute positioning logic during browser print */
            }
            .signatures-web {
                display: block !important; /* Show normal flow logic */
            }
        }
    .footer-image-container {
    position: relative;
    width: 100%;
    height: auto;
}
.order-number-overlay {
    position: absolute;
    top: 8px;
    right: 16px;
    font-size: 8px;
    font-weight: bold;
    color: #000;
    background-color: rgba(255, 255, 255, 0.7);
    padding: 2px 6px;
    border-radius: 4px;
}
</style>
</head>

<body>
    <div class="header">
        @if(isset($lab) && isset($lab->header_base64) && $lab->header_base64)
        <img src="{{ $lab->header_base64 }}" style="width: 100%; height: 100%; object-fit: contain;">
        @else
        <div class="logo" style="padding-top: 20px;">{{ $lab->name ?? 'GLOBAL DIAGNOSTICS' }}</div>
        <div class="report-title">Laboratory Diagnostic Report</div>
        @endif
    </div>

    <div class="footer">
        @if(isset($lab) && isset($lab->footer_base64) && $lab->footer_base64)
            <div class="footer-image-container">
                <img src="{{ $lab->footer_base64 }}" style="width: 100%; height: 100%; object-fit: contain;">
                <div class="order-number-overlay">{{ $orderNumber }}</div>
            </div>
        @else
            <div style="text-align: center; font-size: 10px; color: #000;">
                ID: {{ $orderNumber }}
            </div>
        @endif
    </div>

    <div class="main-content">
        <div class="section">
            <div class="info-grid">
                <div class="info-item">
                    @php
                    $firstOrder = $results->first()->testOrder;
                    $patient = $firstOrder->patient;
                    if (empty($patient->date_of_birth)) {
                        $ageString = $patient->age ?? 'N/A';
                    } else {
                        try {
                            $dob = \Carbon\Carbon::parse($patient->date_of_birth);
                            $now = now();
                            $diff = $dob->diff($now);
                        } catch (\Throwable $e) {
                            $dob = null;
                        }
                        if (!$dob) {
                            $ageString = $patient->age ?? 'N/A';
                        } else {
                        $parts = [];
                        if ($diff->y > 0) {
                            $parts[] = $diff->y . ' Year' . ($diff->y > 1 ? 's' : '');
                            if ($diff->m > 0) {
                                $parts[] = $diff->m . ' Month' . ($diff->m > 1 ? 's' : '');
                            }
                        } elseif ($diff->m > 0) {
                            $parts[] = $diff->m . ' Month' . ($diff->m > 1 ? 's' : '');
                            if ($diff->d > 0) {
                                $parts[] = $diff->d . ' Day' . ($diff->d > 1 ? 's' : '');
                            }
                        } else {
                            $parts[] = $diff->d . ' Day' . ($diff->d != 1 ? 's' : '');
                        }
                            $ageString = implode(', ', $parts);
                        }
                    }
                    @endphp
                    <strong>Patient Name:</strong> {{ $patient->first_name }} {{ $patient->last_name }}<br>
                    <strong>Patient ID:</strong> {{ $patient->patient_id }}<br>
                    <strong>Gender / Age:</strong> {{ ucfirst($patient->sex ?? 'N/A') }} / {{ $ageString }}<br>
                    <strong>Phone:</strong> {{ $patient->phone ?? 'N/A' }}<br>
                    @if($firstOrder->patient_type === 'hmo')
                    <strong>HMO Name:</strong> {{ $firstOrder->hmo->name ?? 'N/A' }}<br>
                    <strong>HMO Type:</strong> {{ $firstOrder->hmo_type ?? 'N/A' }}
                    @elseif($firstOrder->patient_type === 'referred' || $firstOrder->hospital || $firstOrder->doctor)
                    @if($firstOrder->hospital) <strong>Ref. Hospital:</strong> {{ $firstOrder->hospital->name }}<br> @endif
                    @if($firstOrder->doctor) <strong>Ref. Dr.:</strong> {{ $firstOrder->doctor->name }} @endif
                    @else
                    <strong>Patient Type:</strong> Walk-in
                    @endif
                </div>
                <div class="info-item" style="vertical-align: top;">
                    <strong>Order Number:</strong> {{ $firstOrder->order_number }}<br>
                    <strong>Sample Type:</strong> {{ $firstOrder->sample_type ?? 'N/A' }}<br>
                    <strong>Date Ordered:</strong> {{ \Carbon\Carbon::parse($firstOrder->ordered_at)->format('d M Y, H:i') }}<br>
                    @php
                        $firstResult = $results->first();
                        $reportDate = $firstResult && $firstResult->printed_at ? $firstResult->printed_at->format('d M Y, H:i') : now()->format('d M Y, H:i');
                    @endphp
                    <strong>Report Date:</strong> {{ $reportDate }}
                </div>
            </div>
        </div>

        <div class="section">
            <div class="section-report-title">Laboratory Report</div>
            @php
                $showAmended = !isset($lab) || !method_exists($lab, 'showsAmendedIndicator') || $lab->showsAmendedIndicator();
                $amendedResults = $showAmended ? $results->filter(fn ($r) => !empty($r->is_amended)) : collect();
                $maxRevision = (int) $results->max('revision');
            @endphp
            @if($amendedResults->isNotEmpty())
            <div style="border: 1.5px solid #000; padding: 6px 8px; margin: 0 0 10px 0; font-size: 9px; font-weight: bold; text-transform: uppercase;">
                Amended Report — Revision {{ max(1, $maxRevision) }}
                @foreach($amendedResults as $ar)
                    @if(!empty($ar->amendment_reason))
                    <div style="font-weight: normal; text-transform: none; margin-top: 3px;">
                        {{ $ar->testOrder->test->test_name ?? 'Test' }}: {{ $ar->amendment_reason }}
                    </div>
                    @endif
                @endforeach
            </div>
            @endif
            <table class="result-table">
                <colgroup>
                    <col style="width: 33.33%;">
                    <col style="width: 33.33%;">
                    <col style="width: 33.33%;">
                </colgroup>
                <thead>
                    <tr>
                        <th>Test Parameter</th>
                        <th>Result</th>
                        <th style="text-align: right;">Ref Value/Unit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($results as $result)
                    @php $isChildTest = !empty($result->testOrder->test->parent_id); @endphp
                    <tr>
                        @if($isChildTest)
                        <td style="font-weight: bold; color: #000; text-transform: uppercase; font-size: 9px; font-style: italic;">
                            {{ $result->testOrder->test->test_name }}
                        </td>
                        @else
                        <td style="font-weight: bold; text-transform: uppercase; font-size: 10px;">
                            {{ $result->testOrder->test->test_name }}
                        </td>
                        @endif
                        <td class="{{ ($result->is_critical || $result->is_abnormal) ? 'abnormal' : '' }}" style="font-weight: bold;">
                            {!! nl2br(e($result->result_value)) !!}@if(!empty($result->is_critical)) <strong style="color:#b91c1c;">*CRITICAL*</strong>@endif
                        </td>
                        <td style="font-weight: bold; text-align: right;">
                            {{ $result->reference_range ?? '' }} {{ $result->units ?? '' }}
                        </td>
                    </tr>
                    @if($result->subtest_results && is_array($result->subtest_results))
                    @php 
                    $lastSubName = ''; 
                    $orderedSubtests = [];
                    $subresultsObj = $result->subtest_results;
                    $definitions = $result->testOrder->test->subtest_definitions ?? [];
                    if (is_string($definitions)) $definitions = json_decode($definitions, true) ?? [];
                    $selectedSubtests = $result->testOrder->selected_subtests ?? [];
                    if (is_string($selectedSubtests)) $selectedSubtests = json_decode($selectedSubtests, true) ?? [];

                    if (!empty($selectedSubtests)) {
                        foreach ($selectedSubtests as $defKey) {
                            $key = (string)$defKey;
                            if (isset($subresultsObj[$key])) $orderedSubtests[$key] = $subresultsObj[$key];
                        }
                    } elseif (!empty($definitions)) {
                        foreach ($definitions as $def) {
                            $key = (string)($def['id'] ?? $def['name'] ?? $def['investigation'] ?? '');
                            if ($key && isset($subresultsObj[$key])) $orderedSubtests[$key] = $subresultsObj[$key];
                        }
                    }
                    foreach ($subresultsObj as $key => $sub) {
                        if (!isset($orderedSubtests[$key])) $orderedSubtests[$key] = $sub;
                    }
                    @endphp
                    @foreach($orderedSubtests as $sub)
                    @php
                    $currentSubName = $sub['name'] ?? $sub['investigation'] ?? '';
                    $displaySubName = ($currentSubName === $lastSubName) ? '' : $currentSubName;
                    $lastSubName = $currentSubName;
                    @endphp
                    <tr>
                        <td style="font-size: 10px; font-weight: bold; font-style: italic; color: #000; vertical-align: top;">
                            {{ $displaySubName }}
                        </td>
                        <td style="font-size: 10px; font-weight: bold; color: #000; vertical-align: top; text-align: left;" class="{{ ($sub['is_abnormal'] ?? false) ? 'abnormal' : '' }}">{!! nl2br(e($sub['value'] ?? '')) !!}</td>
                        <td style="font-size: 10px; font-weight: bold; color: #000; text-align: right;">
                            {{ $sub['reference_range'] ?? $sub['reference_value'] ?? '' }} {{ $sub['units'] ?? '' }}
                        </td>
                    </tr>
                    @if(isset($sub['additional_ranges']) && is_array($sub['additional_ranges']))
                        @foreach($sub['additional_ranges'] as $ar)
                            <tr>
                                <td></td>
                                <td></td>
                                <td style="font-size: 10px; color: #000; text-align: right;">
                                    {{ $ar['range'] ?? $ar['reference_range'] ?? '' }} {{ $ar['units'] ?? '' }}
                                </td>
                            </tr>
                        @endforeach
                    @endif
                    @if(isset($sub['child_results']) && is_array($sub['child_results']))
                        @foreach($sub['child_results'] as $child)
                            <tr>
                                <td></td>
                                <td style="font-size: 10px; font-weight: bold; color: #000; vertical-align: top; text-align: left;" class="{{ ($child['is_abnormal'] ?? false) ? 'abnormal' : '' }}">
                                    {!! nl2br(e($child['value'] ?? '')) !!}
                                </td>
                                <td style="font-size: 10px; font-weight: bold; color: #000; text-align: right;">
                                    {{ $child['reference_range'] ?? $child['reference_value'] ?? '' }} {{ $child['units'] ?? '' }}
                                </td>
                            </tr>
                        @endforeach
                    @endif
                    @endforeach
                    @endif
                    @php
                    $cultureIsolatesList = [];
                    $cultureIsolates = is_string($result->culture_isolates) ? json_decode($result->culture_isolates, true) : $result->culture_isolates;
                    if (!empty($cultureIsolates) && is_array($cultureIsolates)) {
                        foreach ($cultureIsolates as $ci) {
                            $label = $ci['name'] ?? $ci['isolate_name'] ?? '';
                            $parasite = $ci['parasite_name'] ?? '';
                            if ($label) {
                                $cultureIsolatesList[] = ['label' => $label, 'parasite' => $parasite];
                            }
                        }
                    }
                    @endphp
                    @if(count($cultureIsolatesList) > 0)
                    <tr>
                        <td style="font-weight: bold; font-style: italic; text-transform: uppercase; font-size: 10px; vertical-align: top; padding-top: 4px;">Culture Isolate</td>
                        <td style="font-weight: bold; font-style: italic; font-size: 10px; text-align: left; word-break: break-word; vertical-align: top; padding-top: 4px;">
                            @foreach($cultureIsolatesList as $index => $ci)
                                <div>{{ $ci['label'] }}{{ $ci['parasite'] ? ' (' . $ci['parasite'] . ')' : '' }}</div>
                            @endforeach
                        </td>
                        <td></td>
                    </tr>
                    @endif
                    @php
                    $sensitivitiesList = [];
                    $sensitivities = is_string($result->sensitivities) ? json_decode($result->sensitivities, true) : $result->sensitivities;
                    if (!empty($sensitivities) && is_array($sensitivities)) {
                        foreach ($sensitivities as $s) {
                            $label = $s['name'] ?? $s['sensitivity_name'] ?? '';
                            $type = $s['type'] ?? 'text';
                            $valRaw = $s['value'] ?? '';
                            $val = '';
                            if ($type === 'number') {
                                $intVal = intval($valRaw);
                                $val = $intVal === 0 ? 'R' : str_repeat('+', max(0, $intVal));
                            } else {
                                $val = $valRaw;
                            }
                            if ($label) {
                                $sensitivitiesList[] = ['label' => $label, 'val' => $val];
                            }
                        }
                    }
                    @endphp
                    @if(count($sensitivitiesList) > 0)
                    <tr>
                        <td style="font-weight: bold; text-transform: uppercase; font-size: 10px; vertical-align: top; padding-top: 4px;">Sensitivity</td>
                        <td style="font-weight: bold; font-size: 10px; text-align: left; vertical-align: top; padding-top: 4px;">
                            @php
                                $sensStrings = [];
                                foreach($sensitivitiesList as $s) {
                                    $sensStrings[] = $s['label'] . '[' . $s['val'] . ']';
                                }
                                echo implode(', ', $sensStrings);
                            @endphp
                        </td>
                        <td></td>
                    </tr>
                    @endif
                    @endforeach


                </tbody>
            </table>

            @foreach($results as $result)
            @if($result->notes)
            <div style="margin-top: 15px; border-top: 1px dashed #eee; padding-top: 10px; margin-bottom: 20px;" class="notes-content">
                <!-- <div style="font-size: 11px; font-weight: bold; color: #000; margin-bottom: 5px;">Comment:</div> -->
                <div style="font-size: 11px; color: #000;">{!! preg_replace('#<(script|iframe|object|embed|form)[^>]*>.*?</\1>#is', '', (string) $result->notes) !!}</div>
            </div>
            @endif
            @endforeach

            @php
            $verifiedResult = $results->first(fn($r) => $r->verified_at !== null && $r->verifiedBy);
            $verifiedBy = $verifiedResult ? $verifiedResult->verifiedBy : null;
            $enteredBy = $verifiedResult?->enteredBy
                ?? $results->first(fn($r) => $r->enteredBy)?->enteredBy;
            $deptName = $results->first()->testOrder->test->department ?? '';
            $signatoryMode = (isset($lab) && method_exists($lab, 'signatoryModeForDepartment'))
                ? $lab->signatoryModeForDepartment($deptName)
                : 'single';
            // Dual pad whenever lab mode is dual and the report is verified.
            // Distinct enterer is preferred but not required to show the plate
            // (historical rows often lack entered_by — pad + approved still render).
            $useDual = $signatoryMode === 'dual' && (bool) $verifiedBy;

            $verifiedAt = $results
                ->filter(fn ($r) => $r->verified_at)
                ->max('verified_at');
            $verifiedDateLabel = $verifiedAt
                ? \Carbon\Carbon::parse($verifiedAt)->format('d/m/Y')
                : null;

            $shouldHideSignatureBlock = false;
            if (isset($lab) && is_array($lab->hidden_signature_departments)) {
                $rule = collect($lab->hidden_signature_departments)->first(function($d) use ($deptName) {
                    return strcasecmp($d['name'] ?? '', $deptName) === 0;
                });

                if ($rule) {
                    if (!empty($rule['hide_when_verified'])) {
                        $shouldHideSignatureBlock = true;
                    } else {
                        $shouldHideSignatureBlock = !$verifiedBy;
                    }
                }
            }

            $signaturePad = $lab->signature_pad_base64 ?? null;

            $userName = function ($user) {
                if (!$user) {
                    return '';
                }
                return e(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')));
            };

            // DomPDF-safe ink: fixed height, no object-fit (unsupported).
            $inkHtml = function ($user, $imgHeight = 60) use ($userName) {
                if (!$user) {
                    return '<div style="height: ' . (int) $imgHeight . 'px;">&nbsp;</div>';
                }
                $name = $userName($user);
                if (!empty($user->signature_base64)) {
                    // Height-only sizing keeps aspect ratio in DomPDF (object-fit unsupported).
                    return '<img src="' . $user->signature_base64 . '" style="height: ' . (int) $imgHeight . 'px; width: auto; max-width: 130px; display: block; margin: 0 auto;">';
                }
                return '<div style="font-family: DejaVu Sans, sans-serif; font-style: italic; font-size: 11px; color: #000; line-height: ' . (int) $imgHeight . 'px; height: ' . (int) $imgHeight . 'px; text-align: center;">' . $name . '</div>';
            };

            // Dual: fixed pad aspect (280x100) with layers on the printed lines.
            // Single: ink only, no pad.
            $renderSignatureBlock = function ($mode) use ($signaturePad, $inkHtml, $useDual, $enteredBy, $verifiedBy, $verifiedDateLabel) {
                if ($useDual) {
                    // Keep SVG aspect ratio so the date sits on the pad date line.
                    $padW = 196;
                    $padH = 70;
                    $inkH = 22;

                    $padLayer = $signaturePad
                        ? '<img src="' . $signaturePad . '" width="' . $padW . '" height="' . $padH . '" style="position: absolute; left: 0; top: 0; width: ' . $padW . 'px; height: ' . $padH . 'px; z-index: 0;">'
                        : '<div style="position: absolute; left: 0; top: 0; width: ' . $padW . 'px; height: ' . $padH . 'px; border: 1px solid #c8c8c8; background: #f7f7f7; z-index: 0;"></div>';

                    // SVG lines at 40% / 56% / 72% of pad height.
                    $dateCell = $verifiedDateLabel
                        ? '<div style="font-size: 7px; font-weight: 600; color: #000; line-height: 1; text-align: center;">' . e($verifiedDateLabel) . '</div>'
                        : '&nbsp;';

                    $body = '<div style="position: relative; width: ' . $padW . 'px; height: ' . $padH . 'px; margin: 0 48px 0 auto;">'
                        . $padLayer
                        . '<div style="position: absolute; left: 20px; right: 4px; top: 12px; height: 16px; text-align: center; z-index: 2; overflow: hidden;">'
                        . $inkHtml($enteredBy, $inkH)
                        . '</div>'
                        . '<div style="position: absolute; left: 20px; right: 4px; top: 28px; height: 14px; text-align: center; z-index: 2; overflow: hidden;">'
                        . $inkHtml($verifiedBy, min($inkH, 18))
                        . '</div>'
                        . '<div style="position: absolute; left: 20px; right: 4px; top: 48px; height: 14px; text-align: center; z-index: 2;">'
                        . $dateCell
                        . '</div>'
                        . '</div>';
                } elseif ($verifiedBy) {
                    // Single signatory: ink + title only (no underline border), pinned to the right.
                    $inkH = $mode === 'pdf' ? 56 : 50;
                    $body = '<div style="width: 180px; margin: 0 0 0 auto; text-align: center; padding-bottom: 2px;">'
                        . $inkHtml($verifiedBy, $inkH)
                        . '</div>'
                        . '<strong style="font-size: 8px; display: block; color: #000; text-transform: uppercase; margin-top: 2px;">MED. LAB. SCIENTIST.</strong>';
                    if ($verifiedDateLabel) {
                        $body .= '<div style="font-size: 8px; font-weight: 600; color: #000; margin-top: 4px;">Date Verified: ' . e($verifiedDateLabel) . '</div>';
                    }
                } else {
                    $body = '<strong style="font-size: 8px; display: block; color: #000;">MED. LAB. SCIENTIST.</strong>';
                    if ($verifiedDateLabel) {
                        $body .= '<div style="font-size: 8px; font-weight: 600; color: #000; margin-top: 4px;">Date Verified: ' . e($verifiedDateLabel) . '</div>';
                    }
                }

                // Dual keeps inset; single pulls past the content edge toward the page margin.
                if ($useDual) {
                    return '<div style="float: right; text-align: center; padding-right: 48px;">' . $body . '</div>';
                }
                return '<div style="float: right; text-align: center; margin-right: -28px;">' . $body . '</div>';
            };
            @endphp

            <!-- PDF ONLY: dual keeps 150px lift; single sits level with QR -->
            <div class="signature-spacer {{ $useDual ? 'dual' : '' }}"></div>
            <div class="signatures-pdf">
                <table style="width: 100%; border: none;">
                    <tr>
                        <td style="width: 50%; text-align: left; vertical-align: bottom; border: none; padding: 0;">
                            @if(isset($lab->qr_code_base64) && $lab->qr_code_base64)
                            <img src="{{ $lab->qr_code_base64 }}" style="height: 50px; width: 50px;">
                            <div style="font-size: 7px; color: #000; margin-top: 2px;">Scan to Verify</div>
                            @endif
                        </td>
                        {{-- Dual: 150px lift. Single: small lift so ink clears footer, still near QR. --}}
                        <td style="width: 50%; text-align: right; vertical-align: bottom; border: none; padding: {{ $useDual ? '0 0 150px 0' : '0 0 28px 0' }};">
                            @if(!$shouldHideSignatureBlock)
                                {!! $renderSignatureBlock('pdf') !!}
                            @endif
                        </td>
                    </tr>
                </table>
            </div>

            <!-- BROWSER PRINT ONLY SIGNATURE (Normal Flow) -->
            <div class="signatures-web">
                <table style="width: 100%; border: none;">
                    <tr>
                        <td style="width: 50%; text-align: left; vertical-align: bottom; border: none; padding: 0;">
                            @if(isset($lab->qr_code_base64) && $lab->qr_code_base64)
                            <img src="{{ $lab->qr_code_base64 }}" style="height: 50px; width: 50px;">
                            <div style="font-size: 7px; color: #000; margin-top: 2px;">Scan to Verify</div>
                            @endif
                        </td>
                        <td style="width: 50%; text-align: right; vertical-align: bottom; border: none; padding: 0;">
                            @if(!$shouldHideSignatureBlock)
                                {!! $renderSignatureBlock('web') !!}
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</body>

</html>