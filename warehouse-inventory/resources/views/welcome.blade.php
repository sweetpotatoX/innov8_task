<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Inventory Reservation Engine</title>

        <!-- Fonts & Icons -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

        <!-- Styles / Scripts -->
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @viteReactRefresh
            @vite(['resources/css/app.css', 'resources/js/app.jsx'])
        @else
            <style>
                body { font-family: 'Inter', sans-serif; padding: 2rem; background-color: #f8f9fa; }
            </style>
        @endif
    </head>
    <body class="bg-light">
        <div id="root">
            @if (!(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))))
                <div style="text-align: center; margin-top: 50px;">
                    <h2>Building Frontend Assets...</h2>
                    <p>Please wait or run <code>npm run dev</code>.</p>
                </div>
            @endif
        </div>
    </body>
</html>
