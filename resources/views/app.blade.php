<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Richie Cinema') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased bg-background text-foreground">
        <noscript>
            <div class="mx-auto max-w-xl p-6 text-sm text-foreground">
                <p class="font-semibold">JavaScript diperlukan untuk membuka Richie Cinema.</p>
                <p class="mt-1 text-muted-foreground">Aktifkan JavaScript di peramban kamu lalu muat ulang halaman ini.</p>
            </div>
        </noscript>
        <x-inertia::app />
    </body>
</html>
