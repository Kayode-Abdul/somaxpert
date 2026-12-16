<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shared Report — {{ $study->accession_number }}</title>
    <style>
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
        body { font-family: system-ui, -apple-system, sans-serif; margin: 0; background: #f5f5f5; color: #111; }
        .wrap { max-width: 860px; margin: 24px auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        h1 { font-size: 1.25rem; margin: 0 0 4px; }
        .muted { color: #666; font-size: .875rem; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin: 16px 0; }
        .block { margin: 16px 0; }
        .block h2 { font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid #ddd; padding-bottom: 4px; }
        .block p { white-space: pre-wrap; margin: 8px 0 0; }
        .actions { margin-top: 20px; display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { display: inline-block; padding: 8px 14px; background: #111; color: #fff; text-decoration: none; border-radius: 6px; font-size: .875rem; }
        .files { list-style: none; padding: 0; margin: 8px 0 0; }
        .files li { padding: 6px 0; border-bottom: 1px solid #eee; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #eee; font-size: .75rem; text-transform: uppercase; }
        @media print {
            body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .wrap { max-width: none; margin: 0; padding: 12mm; border-radius: 0; box-shadow: none; }
            .actions { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="muted">{{ $lab->name ?? config('app.name') }} · Shared diagnostic report</div>
        <h1>
            {{ $study->service_type === 'ecg' ? 'ECG Report' : (($study->modality ?: 'Imaging') . ' Report') }}
        </h1>
        <div class="muted">Accession {{ $study->accession_number }} · <span class="badge">{{ $study->status }}</span></div>

        <div class="meta">
            <div>
                <strong>Patient</strong><br>
                {{ $study->patient->first_name ?? '' }} {{ $study->patient->last_name ?? '' }}<br>
                <span class="muted">{{ $study->patient->patient_id ?? '' }}</span>
            </div>
            <div>
                <strong>Examination</strong><br>
                {{ $study->testOrder->test->test_name ?? 'N/A' }}<br>
                <span class="muted">Order {{ $study->testOrder->order_number ?? '' }}</span>
            </div>
        </div>

        @if($study->clinical_history)
            <div class="block"><h2>Clinical history</h2><p>{{ $study->clinical_history }}</p></div>
        @endif
        @if($study->service_type === 'imaging' && $study->technique)
            <div class="block"><h2>Technique</h2><p>{{ $study->technique }}</p></div>
        @endif
        <div class="block"><h2>{{ $study->service_type === 'ecg' ? 'Interpretation' : 'Findings' }}</h2><p>{{ $study->findings ?: '—' }}</p></div>
        <div class="block"><h2>{{ $study->service_type === 'ecg' ? 'Conclusion' : 'Impression' }}</h2><p>{{ $study->impression ?: '—' }}</p></div>

        @if($study->files && $study->files->count())
            <div class="block">
                <h2>Attached files</h2>
                <ul class="files">
                    @foreach($study->files as $file)
                        @php
                            $sharedUrl = route('diagnostic-studies.shared.file', [$study->share_token, $file->id]);
                        @endphp
                        <li>
                            <a href="{{ $sharedUrl }}" target="_blank" rel="noopener">{{ $file->original_name }}</a>
                            <span class="muted"> · {{ $file->file_type }}</span>
                            @if($file->is_viewable)
                                <span class="muted"> · viewable</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 12px;">
                    @foreach($study->files as $file)
                        @if($file->is_viewable && str_starts_with(strtolower((string)$file->mime_type), 'image/'))
                            <a href="{{ route('diagnostic-studies.shared.file', [$study->share_token, $file->id]) }}" target="_blank" rel="noopener">
                                <img src="{{ route('diagnostic-studies.shared.file', [$study->share_token, $file->id]) }}" alt="{{ $file->original_name }}" style="width:100%; height:120px; object-fit:cover; border-radius:6px; border:1px solid #eee;">
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif

        <div class="actions">
            <a class="btn" href="{{ route('diagnostic-studies.shared.pdf', $study->share_token) }}">Download PDF</a>
        </div>
        <p class="muted" style="margin-top:16px;">Link expires {{ optional($study->share_expires_at)->format('d M Y H:i') }}.</p>
    </div>
</body>
</html>
