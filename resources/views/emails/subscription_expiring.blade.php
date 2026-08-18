<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Subscription Expiring Soon</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f7f6;
            margin: 0;
            padding: 0;
            color: #333;
        }
        .container {
            max-width: 600px;
            margin: 40px auto;
            background-color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .header {
            background-color: #3e8189;
            color: #ffffff;
            padding: 20px;
            text-align: center;
        }
        .content {
            padding: 30px;
        }
        .footer {
            background-color: #f4f7f6;
            text-align: center;
            padding: 15px;
            font-size: 12px;
            color: #777;
        }
        .btn {
            display: inline-block;
            background-color: #3e8189;
            color: #ffffff;
            text-decoration: none;
            padding: 12px 25px;
            border-radius: 5px;
            font-weight: bold;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="{{ asset('somaxpert-logo-lone.png') }}" alt="somaXpert LIMS" style="height: 50px; margin-bottom: 10px;">
            <div class="title">Subscription Expiring Soon</div>
        </div>
        <div class="content">
            <p>Hello <strong>{{ $lab->name }}</strong>,</p>
            <p>This is a reminder that your access key/subscription to SomaXpert LIMS will expire in <strong>{{ $daysRemaining }} days</strong> (on {{ \Carbon\Carbon::parse($lab->expires_at)->format('F j, Y') }}).</p>
            
            <p>To avoid any disruption to your laboratory services, please procure a new access key before your current one expires.</p>

            <p style="text-align: center;">
                <a href="{{ url('/purchase-key') }}" class="btn">Purchase Access Key</a>
            </p>

            <p>If you have already purchased and activated a new key, you can ignore this email.</p>
            
            <p>Thank you,<br>The SomaXpert Team</p>
        </div>
        <div class="footer">
            &copy; {{ date('Y') }} SomaXpert LIMS. All rights reserved.
        </div>
    </div>
</body>
</html>
