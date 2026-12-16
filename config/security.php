<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | mode:
    |   off          — do not send CSP
    |   report-only  — send Content-Security-Policy-Report-Only (safe rollout)
    |   enforce      — send Content-Security-Policy (blocks violations)
    |
    | Default: report-only so live deploy does not break Paystack/TinyMCE/QR
    | until you confirm the browser console is clean, then set CSP_MODE=enforce.
    |
    */
    'csp' => [
        'mode' => env('CSP_MODE', 'report-only'),

        // Optional violation endpoint (leave empty to omit report-uri).
        'report_uri' => env('CSP_REPORT_URI', ''),

        /*
         * Allowlists tuned for somaXpert:
         * - Vite / Inertia / Ziggy (self + inline for @routes / theme boot)
         * - Paystack checkout
         * - TinyMCE CDN (cdnjs)
         * - QR images + Google Fonts (barcode print)
         * - Desktop localhost + Vite HMR websockets
         */
        'directives' => [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            // Scripts: Ziggy @routes + theme boot are inline; Paystack + TinyMCE CDN.
            // TinyMCE historically needs 'unsafe-eval'.
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.paystack.co https://cdnjs.cloudflare.com",
            "script-src-elem 'self' 'unsafe-inline' https://js.paystack.co https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "style-src-elem 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "img-src 'self' data: blob: https: http://127.0.0.1:* http://localhost:*",
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "connect-src 'self' https://api.paystack.co https://js.paystack.co https://standard.paystack.co https://checkout.paystack.com ws: wss: http://127.0.0.1:* http://localhost:* ws://127.0.0.1:* ws://localhost:*",
            "frame-src 'self' https://js.paystack.co https://checkout.paystack.com https://standard.paystack.co blob: data:",
            "worker-src 'self' blob:",
            "media-src 'self' blob: data:",
            "manifest-src 'self'",
        ],
    ],

];
