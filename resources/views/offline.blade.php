@php
    $negocio = config('app.name', 'The Underground Auto');
    // La página se guarda una sola vez en el service worker, en el idioma de ese
    // momento. Por eso trae los dos idiomas y elige al mostrarse, según el idioma
    // de la última página que se abrió (lo guarda resources/js/app.js).
    $textos = collect(['es', 'en'])->mapWithKeys(fn ($l) => [$l => [
        'titulo' => __('Sin conexión', [], $l),
        'mensaje' => __('No pudimos conectar con el servidor de :negocio. Revisa tu señal o tus datos móviles e inténtalo de nuevo.', ['negocio' => $negocio], $l),
        'boton' => __('Reintentar', [], $l),
    ]])->all();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Sin conexión') }} · {{ $negocio }}</title>
    {{-- Estilos en línea: esta página debe funcionar sin ningún asset externo --}}
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
               background: #f3f4f6; color: #111827; display: flex; min-height: 100vh;
               align-items: center; justify-content: center; padding: 24px; }
        .tarjeta { background: #fff; border-radius: 16px; box-shadow: 0 4px 14px rgba(0,0,0,.08);
                   padding: 32px 28px; max-width: 380px; text-align: center; }
        .icono { font-size: 52px; }
        h1 { font-size: 22px; margin: 12px 0 8px; }
        p { color: #6b7280; font-size: 15px; line-height: 1.5; margin: 0 0 20px; }
        button { background: #9233BF; color: #fff; border: 0; border-radius: 12px;
                 padding: 14px 26px; font-size: 16px; font-weight: 600; cursor: pointer; width: 100%; }
        button:active { background: #7B2AA3; }
    </style>
</head>
<body>
    <div class="tarjeta">
        <div class="icono" aria-hidden="true">📡</div>
        <h1 id="titulo">{{ __('Sin conexión') }}</h1>
        <p id="mensaje">{{ __('No pudimos conectar con el servidor de :negocio. Revisa tu señal o tus datos móviles e inténtalo de nuevo.', ['negocio' => $negocio]) }}</p>
        <button id="boton" onclick="location.reload()">{{ __('Reintentar') }}</button>
    </div>
    <script>
        (function () {
            var textos = @json($textos);
            var idioma;
            try { idioma = localStorage.getItem('idioma-ui'); } catch (e) {}
            var t = textos[idioma];
            if (!t) return;
            document.documentElement.lang = idioma;
            document.title = t.titulo + ' · ' + @json($negocio);
            document.getElementById('titulo').textContent = t.titulo;
            document.getElementById('mensaje').textContent = t.mensaje;
            document.getElementById('boton').textContent = t.boton;
        })();
    </script>
</body>
</html>
