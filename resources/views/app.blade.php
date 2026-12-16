<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="application-name" content="somaXpert">
    <meta name="author" content="somaXpert">

    <title inertia>{{ config('app.name', 'somaXpert') }}</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/app-icon.png">
    <link rel="manifest" href="/site.webmanifest">

    <!-- Fonts -->
    <!-- Offline-friendly: Using system fonts -->

    <!-- Scripts -->
    @if(!env('NATIVEPHP_RUNNING', false) && !isset($_SERVER['NATIVEPHP_RUNNING']) && !getenv('NATIVEPHP_RUNNING'))
    <script src="https://js.paystack.co/v1/inline.js" defer></script>
    @endif
    @routes
    @viteReactRefresh
    @vite(['resources/js/app.tsx'])
    @inertiaHead
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark')
        } else {
            document.documentElement.classList.remove('dark')
        }
    </script>
    <style>
        /* Top-level @page (never nested in @media print, no !important) suppresses browser URL/date/title headers & footers */
        @page {
            size: auto;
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
        @media print {
            html, html.dark, body, html.dark body, #app, #app > div, main {
                background: #ffffff !important;
                background-color: #ffffff !important;
                background-image: none !important;
                color-scheme: light !important;
            }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                min-width: 100% !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            ::-webkit-scrollbar {
                display: none !important;
                width: 0 !important;
                height: 0 !important;
            }
            .print-hidden { display: none !important; }
            header, footer, nav, aside { display: none !important; }
            * { text-shadow: none !important; box-shadow: none !important; }
        }
    </style>
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>