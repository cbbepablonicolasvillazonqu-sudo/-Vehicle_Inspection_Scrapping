@php
    // Datos para la vista previa al compartir el link (WhatsApp, Facebook…).
    // La ficha de un auto los manda con ->layoutData(); el catálogo usa los
    // de la marca. og:image tiene que ser una URL absoluta.
    $negocio = config('app.name', 'The Underground Auto');
    $descripcion ??= __('Autos en venta en :negocio: precios y millas actualizados.', ['negocio' => $negocio]);
    $ogTitulo ??= isset($title) ? $title.' · '.$negocio : $negocio;
    $ogImagen ??= asset('marca/logo-og.jpg');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ $negocio }}</title>
        <meta name="description" content="{{ $descripcion }}">

        {{-- Vista previa al compartir el link por chat o redes --}}
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $negocio }}">
        <meta property="og:title" content="{{ $ogTitulo }}">
        <meta property="og:description" content="{{ $descripcion }}">
        <meta property="og:image" content="{{ $ogImagen }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'es_US' }}">
        <meta name="twitter:card" content="summary_large_image">

        <link rel="manifest" href="{{ asset(app()->getLocale() === 'en' ? 'manifest.en.webmanifest' : 'manifest.webmanifest') }}">
        <meta name="theme-color" content="#0B0B0F">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('iconos/favicon-32.png') }}">
        <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('iconos/icono-192.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('iconos/apple-touch-icon.png') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    {{-- tema-oscuro (app.css): el catálogo usa la paleta de la marca sobre negro. --}}
    <body class="font-sans antialiased tema-oscuro">
        <div class="min-h-screen flex flex-col">
            {{-- Barra superior: logo, idioma y acceso del personal --}}
            <header class="border-b border-marca-borde bg-marca-negro">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2 sm:gap-3">
                    <a href="{{ route('catalogo') }}" class="flex items-center min-w-0 shrink" aria-label="{{ $negocio }}">
                        <img src="{{ asset('marca/logo.webp') }}" alt="{{ $negocio }}"
                             width="960" height="415" class="h-11 sm:h-14 w-auto">
                    </a>

                    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                        <x-selector-idioma :oscuro="true" class="!bg-white/10" />

                        @auth
                            <a href="{{ route('dashboard') }}" class="btn-primario btn-sm whitespace-nowrap !px-3 sm:!px-3.5">
                                {{ __('Ir al panel') }}
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="btn-secundario btn-sm whitespace-nowrap !px-3 sm:!px-3.5">
                                {{ __('Iniciar sesión') }}
                            </a>
                        @endauth
                    </div>
                </div>
                {{-- Línea morada de neón, como la del logo --}}
                <div class="h-px bg-gradient-to-r from-transparent via-marca-morado to-transparent"></div>
            </header>

            <main class="flex-1">
                {{ $slot }}
            </main>

            <footer class="border-t border-marca-borde">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 text-sm text-marca-plata">
                    © {{ date('Y') }} {{ $negocio }}
                </div>
            </footer>
        </div>

        @livewireScripts

        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/sw.js');
                });
            }
        </script>
    </body>
</html>
