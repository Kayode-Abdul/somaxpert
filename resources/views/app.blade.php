<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title inertia>{{ config('app.name', 'Laravel') }}</title>
    <link rel="icon" type="image/png" href="/favicon.png">

    <!-- Fonts -->
    <!-- Offline-friendly: Using system fonts -->

    <!-- Scripts -->
    <script src="https://js.paystack.co/v1/inline.js"></script>
    @routes
    @viteReactRefresh
    @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
    @inertiaHead
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark')
        } else {
            document.documentElement.classList.remove('dark')
        }
    </script>
    <style>
        @media print {
            @page { 
                margin: 0 !important;
                size: auto;
            }
            body { 
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact;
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