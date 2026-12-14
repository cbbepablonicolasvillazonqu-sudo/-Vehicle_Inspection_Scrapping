<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en cada respuesta web.
 *
 * Van acá y no en .htaccess para que viajen con la app: sobreviven a un cambio
 * de servidor y se pueden probar desde la suite.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        // Evita que el navegador adivine el tipo de un archivo servido desde
        // /storage (fotos y contratos subidos por los usuarios).
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');

        // La app no se embebe en ningún lado: nadie debería poder ponerla en
        // un iframe para engañar a un usuario logueado.
        $respuesta->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // No filtrar la URL completa (que puede incluir el id de un vehículo)
        // al salir hacia Google Maps desde la ficha de recojo.
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // CSP compatible con Livewire/Alpine (necesitan 'unsafe-inline' y
        // 'unsafe-eval'): lo que suma es que nada se cargue de otro dominio,
        // que no se embeba en otro sitio y que los formularios no salgan de
        // la app. Con `npm run dev` (public/hot) no se pone: Vite sirve desde
        // otro puerto.
        if (! Vite::isRunningHot()) {
            $respuesta->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]));
        }

        // Cámara y ubicación solo para la propia app (fotos y "compartir
        // ubicación"); el resto apagado.
        $respuesta->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(), payment=(), usb=()');

        // No anunciar la versión de PHP.
        $respuesta->headers->remove('X-Powered-By');
        if (! app()->runningUnitTests()) {
            header_remove('X-Powered-By');
        }

        // HSTS solo cuando el HTTPS ya está estable: el navegador recuerda esta
        // instrucción durante un año y revertirla es lento.
        if (config('forte.forzar_https') && $request->secure()) {
            $respuesta->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $respuesta;
    }
}
