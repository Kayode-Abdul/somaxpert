<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice - {{ $sourceName }}</title>
    <style>
        @page {
            margin: {{ $lab->pdf_margin_top ?? 1.20 }}in 12mm 18mm 12mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #333;
            line-height: 1.4;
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
        .title {
            font-size: 15px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            margin-bottom: 10px;
            border-bottom: 2px solid #333;
            padding-bottom: 5px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .info-table td {
            padding: 2px 0;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        table.data-table th {
            background-color: #f3f4f6;
            border: 1px solid #d1d5db;
            padding: 7px 4px;
            text-align: left;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8px;
        }
        table.data-table td {
            border: 1px solid #d1d5db;
            padding: 5px 4px;
            vertical-align: top;
        }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .footer-stats {
            margin-top: 18px;
            width: 55%;
            margin-left: 45%;
        }
        .stat-row {
            display: table;
            width: 100%;
            padding: 4px 0;
            border-bottom: 1px solid #eee;
        }
        .stat-label { display: table-cell; font-weight: bold; }
        .stat-value { display: table-cell; text-align: right; }
        .grand-total {
            border-top: 2px solid #333;
            font-size: 12px;
            color: #b91c1c;
        }
        .muted { color: #6b7280; font-size: 8px; }
    </style>
</head>
<body>
    <div class="header">
        @if(isset($lab->header_base64) && $lab->header_base64)
            <img src="{{ $lab->header_base64 }}" style="width: 100%; height: 100%; object-fit: contain;">
        @else
            <div style="font-size: 20px; font-weight: bold; padding-top: 20px;">{{ $lab->name }}</div>
        @endif
    </div>

    <div class="title">Invoice</div>

    <table class="info-table">
        <tr>
            <td width="50%">
                <strong>Account Name:</strong> {{ $sourceName }}<br>
                <strong>Source Type:</strong> {{ $sourceType }}
            </td>
            <td width="50%" class="text-right">
                <strong>Period:</strong> {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}<br>
                <strong>Generated:</strong> {{ now()->format('d M Y, H:i') }}
            </td>
        </tr>
    </table>

    @php
        $currency = $lab->currency ?? '₦';
        $totalGross = 0.0;
        $totalDiscount = 0.0;
        $totalNet = 0.0;
        $totalPeriodPaid = 0.0;
        $totalOutstanding = 0.0;
    @endphp

    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Lab No</th>
                <th>Patient Name</th>
                <th>Investigations</th>
                <th class="text-right">Gross</th>
                <th class="text-right">Discount</th>
                <th class="text-right">Net Billed</th>
                <th class="text-right">Paid (Period)</th>
                <th class="text-right">Balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($orders as $order)
                @php
                    $gross = (float) ($order->price ?? 0);
                    $discount = (float) ($order->discount ?? 0);
                    $net = max(0, $gross - $discount);
                    $lifetimePaid = (float) ($order->amount_paid ?? 0);
                    $periodPaid = (float) ($order->period_payments ?? 0);
                    // Same formula as on-screen ledger / print
                    $balance = max(0, $net - $lifetimePaid);

                    $totalGross += $gross;
                    $totalDiscount += $discount;
                    $totalNet += $net;
                    $totalPeriodPaid += $periodPaid;
                    $totalOutstanding += $balance;
                @endphp
                <tr>
                    <td>{{ \Carbon\Carbon::parse($order->ordered_at)->format('d/m/y') }}</td>
                    <td class="font-bold">{{ $order->order_number }}</td>
                    <td>{{ optional($order->patient)->first_name }} {{ optional($order->patient)->last_name }}</td>
                    <td style="font-size: 8px;">{{ optional($order->test)->test_name }}</td>
                    <td class="text-right">{{ $currency }}{{ number_format($gross, 2) }}</td>
                    <td class="text-right">
                        @if($discount > 0)
                            -{{ $currency }}{{ number_format($discount, 2) }}
                        @else
                            <span class="muted">-</span>
                        @endif
                    </td>
                    <td class="text-right font-bold">{{ $currency }}{{ number_format($net, 2) }}</td>
                    <td class="text-right">{{ $currency }}{{ number_format($periodPaid, 2) }}</td>
                    <td class="text-right font-bold" style="color: {{ $balance > 0 ? '#b91c1c' : '#059669' }}">
                        {{ $currency }}{{ number_format($balance, 2) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-right" style="text-align:center;padding:16px;">No records found for this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-stats">
        <div class="stat-row">
            <div class="stat-label">Total Gross:</div>
            <div class="stat-value">{{ $currency }}{{ number_format($totalGross, 2) }}</div>
        </div>
        <div class="stat-row">
            <div class="stat-label">Total Discount:</div>
            <div class="stat-value">-{{ $currency }}{{ number_format($totalDiscount, 2) }}</div>
        </div>
        <div class="stat-row">
            <div class="stat-label">Total Net Billed:</div>
            <div class="stat-value">{{ $currency }}{{ number_format($totalNet, 2) }}</div>
        </div>
        <div class="stat-row">
            <div class="stat-label">Period Received:</div>
            <div class="stat-value">{{ $currency }}{{ number_format($totalPeriodPaid, 2) }}</div>
        </div>
        <div class="stat-row grand-total">
            <div class="stat-label">Outstanding Balance:</div>
            <div class="stat-value">{{ $currency }}{{ number_format($totalOutstanding, 2) }}</div>
        </div>
    </div>

    <div style="margin-top: 28px; font-size: 8px; color: #666; text-align: center;">
        This statement matches the on-screen source ledger. Computer-generated by {{ $lab->name }}.
    </div>
</body>
</html>
