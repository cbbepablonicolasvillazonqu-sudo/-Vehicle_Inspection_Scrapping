<?php

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\EstablecerIdioma;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Confía en los encabezados X-Forwarded-* del proxy que tenga delante
        // (túnel de Cloudflare en demos, CDN de Hostinger en prod).
        // Sin esto, detrás de HTTPS Laravel generaría URLs http:// (contenido mixto).
        //
        // No es una lista de IP a propósito: Hostinger no publica las de su
        // CDN, y una lista equivocada deja la app sin detectar el HTTPS (y sin
        // HSTS). '*' confía solo en quien se conecta (el CDN), y la IP del
        // cliente sale del último valor de X-Forwarded-For, el que agrega el
        // CDN: a través del CDN no se puede falsear. Sí se podría llegando al
        // servidor sin pasar por el CDN; esa IP la usan el límite del login
        // (que además tiene un tope por correo, LoginRequest) y el de las
        // fotos del catálogo público.
        //
        // X-Forwarded-Prefix queda fuera: la app no vive en una subcarpeta, y
        // confiar en él dejaba ensuciar todas las URLs que genera (incluido el
        // enlace de restablecer la contraseña).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_AWS_ELB);

        // Como se confía en todos los proxies, hay que acotar qué host se
        // acepta: sin esto cualquiera puede falsear la cabecera Host y
        // envenenar los enlaces que la app genera. Laravel desactiva esta
        // comprobación sola en el entorno local y durante las pruebas.
        $middleware->trustHosts(at: fn () => config('forte.hosts_confiables'));

        // Fija el idioma (es/en) en cada petición web según la preferencia
        // del usuario o de la sesión, y agrega las cabeceras de seguridad.
        $middleware->web(append: [
            EstablecerIdioma::class,
            CabecerasSeguridad::class,
        ]);

        // Los dos corren antes de resolver los modelos de la URL: un 404 por un
        // vehículo inexistente sale en el idioma del usuario y con las cabeceras.
        $middleware->prependToPriorityList(SubstituteBindings::class, EstablecerIdioma::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, CabecerasSeguridad::class);

        // Middleware de roles y permisos (Spatie Laravel-Permission).
        // Protegen rutas y componentes Livewire de página completa.
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
