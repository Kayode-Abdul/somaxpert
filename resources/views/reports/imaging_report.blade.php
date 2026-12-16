<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Imaging Report - {{ $study->accession_number }}</title>
    <style>
        @if(!empty($is_pdf))
        @page {
            margin: {{ $lab->pdf_margin_top ?? 1.20 }}in 15mm {{ $lab->pdf_margin_bottom ?? 45 }}mm 15mm;
        }
        body { font-family: 'DejaVu Sans', sans-serif; color: #000; font-size: 11px; line-height: 1.35; margin: 0; }
        .header {
            position: fixed; top: -{{ $lab->pdf_margin_top ?? 1.20 }}in; left: -15mm; right: -15mm;
            width: calc(100% + 30mm); height: {{ $lab->pdf_margin_top ?? 1.20 }}in; text-align: center;
        }
        .footer {
            position: fixed; bottom: -{{ $lab->pdf_margin_bottom ?? 45 }}mm; left: -15mm; right: -15mm;
            width: calc(100% + 30mm); height: {{ $lab->pdf_margin_bottom ?? 45 }}mm; text-align: center;
        }
        @else
        @page {
            size: A4 portrait;
            margin: 0;
        }
        @page {
            @top-left { content: none; }
            @top-center { content: none; }
            @top-right { content: none; }
            @bottom-left { content: none; }
            @bottom-center { content: none; }
            @bottom-right { content: none; }
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #000;
            font-size: 11px;
            line-height: 1.35;
            margin: 0;
            padding: 12mm 15mm;
            background: #fff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .header { width: 100%; max-height: {{ $lab->pdf_margin_top ?? 1.20 }}in; text-align: center; margin-bottom: 10px; }
        .footer { width: 100%; max-height: {{ $lab->pdf_margin_bottom ?? 45 }}mm; text-align: center; margin-top: 20px; }
        @endif
        .footer img, .header img { width: 100%; height: 100%; object-fit: contain; }
        .title { text-align: center; font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 8px 0 12px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { vertical-align: top; padding: 2px 4px; width: 50%; }
        .block { margin: 10px 0; }
        .block h3 { margin: 0 0 4px; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 2px; }
        .block p { margin: 0; white-space: pre-wrap; }
        .status { font-weight: bold; text-transform: uppercase; }
        .sign { margin-top: 28px; width: 100%; }
        .sign td { width: 50%; vertical-align: bottom; }
        .muted { color: #333; font-size: 10px; }
        .end { text-align: center; margin-top: 18px; font-size: 10px; }
    </style>
</head>
<body>
    <div class="header">
        @if(!empty($lab->header_base64))
            <img src="{{ $lab->header_base64 }}" alt="">
        @else
            <div style="padding-top:16px;font-size:18px;font-weight:bold;">{{ $lab->name ?? 'Diagnostic Centre' }}</div>
        @endif
    </div>
    <div class="footer">
        @if(!empty($lab->footer_base64))
            <img src="{{ $lab->footer_base64 }}" alt="">
        @else
            <div class="muted">{{ $lab->name ?? '' }} · Accession {{ $study->accession_number }}</div>
        @endif
    </div>

    <div class="title">{{ strtoupper($study->modality ?: 'Imaging') }} Report</div>
    @if($study->status !== 'final')
        <div class="status" style="text-align:center;margin-bottom:8px;">{{ $study->status }} REPORT</div>
    @endif

    <table class="meta">
        <tr>
            <td>
                <strong>Patient:</strong> {{ $study->patient->first_name ?? '' }} {{ $study->patient->last_name ?? '' }}<br>
                <strong>Patient ID:</strong> {{ $study->patient->patient_id ?? 'N/A' }}<br>
                <strong>Sex:</strong> {{ $study->patient->sex ?? 'N/A' }}
            </td>
            <td>
                <strong>Accession:</strong> {{ $study->accession_number }}<br>
                <strong>Order:</strong> {{ $study->testOrder->order_number ?? 'N/A' }}<br>
                <strong>Examination:</strong> {{ $study->testOrder->test->test_name ?? 'N/A' }}<br>
                <strong>Body part:</strong> {{ $study->body_part ?: 'N/A' }}<br>
                <strong>Priority:</strong> {{ strtoupper($study->priority) }}
            </td>
        </tr>
    </table>

    @if($study->clinical_history)
    <div class="block">
        <h3>Clinical history / indication</h3>
        <p>{{ $study->clinical_history }}</p>
    </div>
    @endif

    @if($study->technique)
    <div class="block">
        <h3>Technique</h3>
        <p>{{ $study->technique }}</p>
    </div>
    @endif

    @if(!empty($study->contrast_used) || !empty($study->radiation_dose_mgy))
    <div class="block">
        <h3>Safety / exposure</h3>
        <p>
            @if(!empty($study->contrast_used))
                Contrast: {{ $study->contrast_agent ?: 'Yes' }}{{ $study->contrast_volume_ml ? ' · '.$study->contrast_volume_ml.' ml' : '' }}
            @else
                Contrast: None
            @endif
            @if(!empty($study->radiation_dose_mgy))
                <br>Radiation dose: {{ $study->radiation_dose_mgy }} mGy
            @endif
        </p>
    </div>
    @endif

    <div class="block">
        <h3>Findings</h3>
        <p>{{ $study->findings ?: '—' }}</p>
    </div>

    <div class="block">
        <h3>Impression</h3>
        <p>{{ $study->impression ?: '—' }}</p>
    </div>

    <table class="sign">
        <tr>
            <td class="muted">
                Reported: {{ optional($study->reported_at)->format('d M Y, H:i') ?: '—' }}<br>
                Finalized: {{ optional($study->finalized_at)->format('d M Y, H:i') ?: '—' }}
            </td>
            <td style="text-align:right;">
                @php $signer = $study->finalizedBy ?: $study->reportedBy; @endphp
                @if($signer)
                    <strong>{{ $signer->first_name }} {{ $signer->last_name }}</strong><br>
                    <span class="muted">Reporting clinician</span>
                @endif
            </td>
        </tr>
    </table>

    <div class="end">— End of Report — {{ $study->accession_number }} —</div>
</body>
</html>
