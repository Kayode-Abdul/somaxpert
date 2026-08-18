<!DOCTYPE html>
<html>

<head>
    <style>
        body {
            font-family: sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f3f4f6;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            padding: 32px;
            background-color: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        }

        .header {
            text-align: center;
            margin-bottom: 32px;
            border-bottom: 1px solid #f3f4f6;
            padding-bottom: 20px;
        }

        .logo {
            font-size: 24px;
            font-weight: 800;
            color: #111827;
            margin: 0;
        }

        .logo-x {
            color: #3e8189;
        }

        .title {
            color: #1f2937;
            font-size: 20px;
            font-weight: 700;
            margin-top: 10px;
        }

        .footer {
            font-size: 12px;
            color: #9ca3af;
            margin-top: 40px;
            text-align: center;
            border-top: 1px solid #f3f4f6;
            padding-top: 20px;
        }

        .button {
            display: inline-block;
            padding: 12px 24px;
            background: linear-gradient(135deg, #3e8189 0%, #51cbce 100%);
            color: #ffffff !important;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 700;
            font-size: 14px;
            margin-top: 10px;
            box-shadow: 0 4px 10px rgba(62, 129, 137, 0.2);
        }

        .details {
            background-color: #f9fafb;
            border: 1px solid #f3f4f6;
            padding: 24px;
            border-radius: 12px;
            margin: 24px 0;
        }

        .key-box {
            background-color: #eef2f3;
            border: 2px dashed #3e8189;
            padding: 16px;
            border-radius: 8px;
            text-align: center;
            margin-top: 16px;
        }

        .key-text {
            font-family: monospace;
            font-size: 20px;
            font-weight: 750;
            letter-spacing: 2px;
            color: #3e8189;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <img src="{{ asset('somaxpert-logo-lone.png') }}" alt="somaXpert LIMS" style="height: 50px; margin-bottom: 10px;">
            <div class="title">Access Key Purchase Receipt</div>
        </div>

        <p>Hello,</p>

        <p>Thank you for purchasing a laboratory access key. Below are the details of your purchase and your unique activation key. Please keep this email safe as you will need this key to register your laboratory or renew your subscription.</p>

        <div class="details">
            <h3 style="margin-top: 0; color: #111827;">Purchase Details:</h3>
            <p style="margin: 8px 0;"><strong>Plan Name:</strong> {{ $accessKey->plan_name ?? 'Custom Plan' }}</p>
            <p style="margin: 8px 0;"><strong>Duration:</strong> {{ $accessKey->duration_days }} Days</p>
            <p style="margin: 8px 0;"><strong>Price Paid:</strong> ₦{{ number_format((float)$accessKey->price, 2) }}</p>
            <p style="margin: 8px 0;"><strong>Recipient Email:</strong> {{ $email }}</p>

            <div class="key-box">
                <span style="font-size: 11px; text-transform: uppercase; font-weight: bold; color: #6b7280; letter-spacing: 1px; display: block; margin-bottom: 6px;">Your Activation Key</span>
                <span class="key-text">{{ $accessKey->key }}</span>
            </div>
        </div>

        <p>You can proceed to register your new laboratory by clicking the button below. The activation key will be filled in automatically.</p>

        <div style="text-align: center; margin: 32px 0;">
            <a href="{{ url('/register?key=' . $accessKey->key) }}" class="button">Register Your Laboratory Now</a>
        </div>

        <p>If you have any questions or require assistance setting up your LIMS environment, please do not hesitate to reach out to our support team.</p>

        <div class="footer">
            &copy; {{ date('Y') }} somaXpert Enterprise. All rights reserved.<br>
            Powering advanced diagnostic clinic workflows.
        </div>
    </div>
</body>

</html>
