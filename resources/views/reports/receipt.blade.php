<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Receipt - {{ $orderNumber }}</title>
    <style>
        /* Base Styles */
        body {
            font-family: 'Courier New', Courier, monospace;
            color: #000;
            line-height: 1.3;
            margin: 0;
            padding: 0;
            background: #f3f4f6;
        }

        .receipt-container {
            width: 80mm;
            background: #fff;
            padding: 4mm;
            margin: 20px auto;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            box-sizing: border-box;
        }

        /* Page setup: zero page margin suppresses browser URL/date/title headers & footers */
        @if(!empty($is_pdf))
        @page {
            size: 80mm 200mm;
            margin: 0;
        }
        body {
            background: #fff;
        }
        .receipt-container {
            width: 80mm;
            margin: 0;
            padding: 3mm;
            box-shadow: none;
        }
        @else
        @page {
            size: 80mm auto;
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
        @endif

        /* Print Override */
        @media print {
            body {
                background: #fff;
            }
            .receipt-container {
                width: 80mm;
                margin: 0;
                padding: 3mm;
                box-shadow: none;
            }
            .print-toolbar {
                display: none !important;
            }
        }

        .logo-container {
            text-align: center;
            margin-bottom: 3mm;
        }

        .logo {
            max-height: 15mm;
            max-width: 50mm;
            margin: 0 auto;
            display: block;
        }

        .lab-name {
            font-size: 17px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            margin: 1mm 0;
        }

        .lab-info {
            font-size: 13px;
            text-align: center;
            margin-bottom: 3mm;
            color: #000;
            font-weight: bold;
        }

        .divider {
            border-top: 1px dashed #000;
            margin: 3mm 0;
        }

        .title {
            font-size: 15px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            margin-bottom: 2mm;
        }

        .meta-table {
            width: 100%;
            font-size: 13px;
            margin-bottom: 2mm;
        }

        .meta-table td {
            padding: 0.5mm 0;
            border: none;
        }

        .meta-label {
            font-weight: bold;
            width: 35%;
        }

        .meta-val {
            text-align: left;
            font-weight: bold;
        }

        .item-table {
            width: 100%;
            font-size: 13px;
            border-collapse: collapse;
            margin: 2mm 0;
        }

        .item-table th {
            border-bottom: 1px dashed #000;
            padding: 1mm 0;
            font-weight: bold;
            background: none;
            font-size: 13px;
            text-align: left;
        }

        .item-table td {
            padding: 1.5mm 0;
            border-bottom: 1px dotted #000;
            font-size: 13px;
            font-weight: bold;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .summary-container {
            width: 100%;
            margin-top: 2mm;
            font-size: 13px;
        }

        .summary-row {
            display: table;
            width: 100%;
            padding: 0.5mm 0;
        }

        .summary-label {
            display: table-cell;
            font-weight: bold;
        }

        .summary-value {
            display: table-cell;
            text-align: right;
            font-weight: bold;
        }

        .grand-total {
            font-size: 14px;
            font-weight: bold;
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            padding: 1.5mm 0;
            margin: 1mm 0;
        }

        .footer-msg {
            font-size: 12px;
            text-align: center;
            margin-top: 4mm;
            color: #000;
            font-weight: bold;
        }

        /* Print toolbar styles */
        .print-toolbar {
            display: flex;
            justify-content: center;
            gap: 12px;
            padding: 16px;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            max-width: 800px;
            margin: 0 auto;
            border-radius: 8px 8px 0 0;
        }

        .print-toolbar button,
        .print-toolbar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 20px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            border: none;
            transition: all 0.15s ease;
        }

        .btn-print {
            background: #059669;
            color: #fff;
        }

        .btn-print:hover {
            background: #047857;
        }

        .btn-download {
            background: #1e40af;
            color: #fff;
        }

        .btn-download:hover {
            background: #1e3a8a;
        }

        .btn-back {
            background: #6b7280;
            color: #fff;
        }

        .btn-back:hover {
            background: #4b5563;
        }
    </style>
</head>

<body>
    {{-- Print toolbar — only rendered for the web view --}}
    @if(empty($is_pdf))
    <div class="print-toolbar">
        @auth
        <a class="btn-back" href="{{ route('test-orders.show-batch', $orderNumber) }}">
            ← Back
        </a>
        @else
        <button class="btn-back" onclick="window.close()">
            ✕ Close
        </button>
        @endauth
        <button class="btn-print" onclick="window.somaDesktop?.printWithoutHeaders ? window.somaDesktop.printWithoutHeaders({ pageSize: null }) : window.print()">
            🖨️ Print Receipt
        </button>
        <a class="btn-download" href="{{ route('test-orders.receipt', $orderNumber) }}">
            📥 Download PDF
        </a>
    </div>
    @endif

    <div class="receipt-container">
        <!-- Header -->
        <div class="logo-container">
            @if(isset($lab->logo_base64) && $lab->logo_base64)
                <img src="{{ $lab->logo_base64 }}" class="logo">
            @endif
            <div class="lab-name">{{ $lab->name ?? 'Global Diagnostics' }}</div>
            <div class="lab-info">
                {{ $lab->address ?? 'Lab Address Not Specified' }}<br>
                @if($lab->phone) Tel: {{ $lab->phone }} @endif
                @if($lab->email) | Email: {{ $lab->email }} @endif
            </div>
        </div>

        <div class="divider"></div>
        <div class="title">Payment Receipt</div>

        <!-- Meta info -->
        <table class="meta-table">
            <tr>
                <td class="meta-label">Receipt No:</td>
                <td class="meta-val">{{ $receiptNumber }}</td>
            </tr>
            <tr>
                <td class="meta-label">Order No:</td>
                <td class="meta-val">{{ $orderNumber }}</td>
            </tr>
            <tr>
                <td class="meta-label">Date:</td>
                <td class="meta-val">{{ \Carbon\Carbon::parse($orderedAt)->format('d-M-Y H:i') }}</td>
            </tr>
            <tr>
                <td class="meta-label">Patient:</td>
                <td class="meta-val">{{ $patient->first_name }} {{ $patient->last_name }}</td>
            </tr>
            <tr>
                <td class="meta-label">Patient ID:</td>
                <td class="meta-val">{{ $patient->patient_id }}</td>
            </tr>
        </table>

        <!-- Services/Tests Section (List all together comma-separated) -->
        <div style="font-size: 13px; font-weight: bold; margin: 2mm 0; border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 2mm 0;">
            @php
                $packageNames = $orders->filter(fn ($o) => $o->package)->map(fn ($o) => $o->package->name)->unique()->values();
            @endphp
            @if($packageNames->isNotEmpty())
            <div style="margin-bottom: 1mm;">Packages:</div>
            <div style="font-family: 'Courier New', Courier, monospace; line-height: 1.4; margin-bottom: 2mm;">
                {{ $packageNames->implode(', ') }}
            </div>
            @endif
            <div style="margin-bottom: 1mm;">Tests:</div>
            <div style="font-family: 'Courier New', Courier, monospace; line-height: 1.4;">
                {{ $orders->map(fn($o) => $o->test->test_name . ($o->package ? ' [' . $o->package->name . ']' : ''))->implode(', ') }}
            </div>
        </div>

        <!-- Summary -->
        <div class="summary-container">
            <div class="summary-row">
                <div class="summary-label">Subtotal:</div>
                <div class="summary-value">{{ $lab->currency ?? '₦' }} {{ number_format($totalPrice, 2) }}</div>
            </div>
            @if($totalDiscount > 0)
            <div class="summary-row">
                <div class="summary-label">Discount:</div>
                <div class="summary-value">-{{ $lab->currency ?? '₦' }} {{ number_format($totalDiscount, 2) }}</div>
            </div>
            @endif
            <div class="summary-row grand-total">
                <div class="summary-label">Total Payable:</div>
                <div class="summary-value">{{ $lab->currency ?? '₦' }} {{ number_format($totalPrice - $totalDiscount, 2) }}</div>
            </div>
            <div class="summary-row">
                <div class="summary-label">Amount Paid:</div>
                <div class="summary-value">{{ $lab->currency ?? '₦' }} {{ number_format($totalPaid, 2) }}</div>
            </div>
            <div class="summary-row" style="font-weight: bold;">
                <div class="summary-label">Balance Due:</div>
                <div class="summary-value">{{ $lab->currency ?? '₦' }} {{ number_format($balance, 2) }}</div>
            </div>
        </div>

        <div class="divider"></div>

        <!-- Payment Details & Cashier Info -->
        @php
            $cashierName = 'N/A';
            $paymentMethod = 'N/A';
            if (!empty($payments) && $payments->isNotEmpty()) {
                $firstPayment = $payments->first();
                if ($firstPayment->processedBy) {
                    $cashierName = $firstPayment->processedBy->first_name . ' ' . $firstPayment->processedBy->last_name;
                }
                $paymentMethod = $payments->pluck('payment_method')->unique()->implode(', ');
            }
        @endphp
        
        <table class="meta-table" style="margin-top: 1mm;">
            <tr>
                <td class="meta-label">Pay Mode:</td>
                <td class="meta-val">{{ $paymentMethod }}</td>
            </tr>
            <tr>
                <td class="meta-label">Cashier:</td>
                <td class="meta-val">{{ $cashierName }}</td>
            </tr>
        </table>

        <!-- Footer Notes -->
        <div class="divider"></div>
        <div class="footer-msg">
            {{ $orders->first()->notes ?? ('Thank you for choosing ' . ($lab->name ?? 'us') . '.') }}<br>
            <strong>Powered by  somaXpert</strong>
        </div>
    </div>
</body>

</html>
