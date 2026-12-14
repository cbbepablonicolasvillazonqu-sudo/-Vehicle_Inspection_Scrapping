<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('Página no encontrada') }} · {{ config('app.name', 'The Underground Auto') }}</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen grid place-items-center bg-marca-negro text-marca-plata font-sans p-6">
        <main class="text-center max-w-md">
            <p class="text-6xl font-black text-white">404</p>
            <h1 class="mt-4 text-2xl font-bold text-white">{{ __('Página no encontrada') }}</h1>
            <p class="mt-2 text-slate-300">{{ __('La página que buscas no existe o ya no está disponible.') }}</p>
            <a href="{{ url('/') }}" class="mt-6 inline-block rounded-full bg-marca-morado px-6 py-3 font-semibold text-white hover:bg-marca-morado-hover">
                {{ __('Ver autos en venta') }}
            </a>
        </main>
    </body>
</html>
