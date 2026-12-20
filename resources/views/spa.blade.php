<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-id" content="{{ auth()->id() }}">
    <script>window.userId = @json(auth()->id());</script>

    <title>{{ config('app.name', 'Publio v2.0') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    <!-- PWA -->
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#110012">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@500;700;900&display=swap"
        rel="stylesheet">

    <!-- Vite Styles & Scripts -->
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
</head>

<body class="bg-dark">
    <div id="app"></div>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/build/sw.js', { scope: '/' })
                    .then((registration) => {
                        console.log('SW registered with scope:', registration.scope);
                    })
                    .catch(() => {
                        // Fallback to default build scope when Service-Worker-Allowed header is not provided
                        navigator.serviceWorker.register('/build/sw.js')
                            .then((registration) => {
                                console.log('SW registered with scope:', registration.scope);
                            })
                            .catch((err) => {
                                console.warn('SW registration skipped:', err);
                            });
                    });
            });
        }
    </script>
</body>

</html>