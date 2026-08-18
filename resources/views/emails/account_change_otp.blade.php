<x-mail::message>
# Security Alert: Account Change Requested

You have requested to change sensitive account information. To verify your identity and authorize this change, please use the following One-Time Password (OTP).

<x-mail::panel>
# {{ $otpCode }}
</x-mail::panel>

This OTP is valid for 10 minutes. Do not share this code with anyone.

If you did not request this change, please ignore this email or contact support immediately.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
