<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex, nofollow">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'The Underground Auto') }}</title>

        <!-- PWA: instalable en la pantalla de inicio del celular -->
        <link rel="manifest" href="{{ asset(app()->getLocale() === 'en' ? 'manifest.en.webmanifest' : 'manifest.webmanifest') }}">
        <meta name="theme-color" content="#0B0B0F">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('iconos/favicon-32.png') }}">
        <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('iconos/icono-192.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('iconos/apple-touch-icon.png') }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'The Underground Auto') }}">

        <!-- Scripts y estilos compilados -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    {{-- tema-oscuro (app.css): login y demás pantallas de acceso con la paleta
         de la marca. El panel interno sigue claro. --}}
    <body class="font-sans antialiased tema-oscuro">
        <div class="relative min-h-screen flex flex-col justify-center items-center px-4 py-10 overflow-hidden bg-marca-negro">
            {{-- Halo morado detrás del logo, como el resplandor del logo --}}
            <div class="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 w-[40rem] h-[40rem] rounded-full bg-marca-morado/20 blur-3xl"></div>

            <div class="relative w-full sm:max-w-md">
                <div class="flex flex-col items-center mb-6">
                    <h1 class="sr-only">{{ config('app.name') }}</h1>
                    <a href="{{ route('catalogo') }}" aria-label="{{ __('Ver los autos en venta') }}">
                        <img src="{{ asset('marca/logo.webp') }}" alt="{{ config('app.name') }}"
                             width="960" height="415" class="w-64 sm:w-72 h-auto">
                    </a>
                    <p class="mt-3 text-sm text-marca-plata">{{ __('Inventario de vehículos') }}</p>
                </div>

                <div class="tarjeta px-6 py-7 shadow-2xl shadow-marca-morado/10">
                    {{ $slot }}
                </div>

                <div class="mt-6 flex justify-center">
                    <x-selector-idioma :oscuro="true" class="!bg-white/10" />
                </div>
            </div>
        </div>

        <!-- Registro del service worker (PWA) -->
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/sw.js');
                });
            }
        </script>
        @livewireScripts
    </body>
</html>
