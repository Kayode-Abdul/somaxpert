<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
    ],

    /*
    | Cloud API rate limits (requests per minute). Desktop sync does ~1 pull
    | per table (~25) every 60s when idle, plus bursts during initial sync and
    | media transfer, so the sync bucket must be far above the generic API one.
    */
    'rate_limits' => [
        'api' => (int) env('RATE_LIMIT_API', 120),
        'sync' => (int) env('RATE_LIMIT_SYNC', 600),
        'sync_auth' => (int) env('RATE_LIMIT_SYNC_AUTH', 10),
        'login' => (int) env('RATE_LIMIT_LOGIN', 10),
        'otp' => (int) env('RATE_LIMIT_OTP', 5),
        'auth_sensitive' => (int) env('RATE_LIMIT_AUTH_SENSITIVE', 10),
    ],

    /*
    | Desktop HTTP client TLS verification when calling the cloud sync API.
    | Keep true in production; set SYNC_SSL_VERIFY=false only for self-signed lab setups.
    */
    'sync_ssl_verify' => filter_var(env('SYNC_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN),

    'sync_live_server_url' => env('SYNC_LIVE_SERVER_URL', 'https://somaxpert.com/api/sync'),

    // Server-side pull ceiling & desktop push/pull chunk size (clamped 50..1000).
    'sync_batch_size' => max(50, min(1000, (int) env('SYNC_BATCH_SIZE', 500))),

    // Outbound HTTP timeout in seconds for sync/cloud login (clamped 15..300).
    'sync_http_timeout' => max(15, min(300, (int) env('SYNC_HTTP_TIMEOUT', 60))),

    'desktop_ingest_token' => env('DESKTOP_INGEST_TOKEN', ''),

    // Shared-host maintenance token for /__migrate and /__clear-cache (leave blank to disable).
    'maintenance_token' => env('MAINTENANCE_TOKEN', ''),

    // Offline desktop Ed25519 license signing (private key on live server ONLY; public key embedded in desktop).
    'license' => [
        'private_key' => env('LICENSE_SIGNING_PRIVATE_KEY', ''),
        'public_key' => env('LICENSE_SIGNING_PUBLIC_KEY', 'vy1+S9E23WVInObLnbCPc+DiI3jy3aWiNHhYmnJtdeM='),
        'require_asymmetric' => filter_var(env('LICENSE_REQUIRE_ASYMMETRIC', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'sync_test' => [
        'enabled' => filter_var(env('SYNC_TEST_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'key' => env('SYNC_TEST_KEY', ''),
    ],

];
