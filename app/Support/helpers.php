<?php

use App\Enums\CategoriaGasto;
use App\Enums\ColorVehiculo;
use App\Enums\EstadoCatalizador;
use App\Enums\EstadoTitulo;
use App\Enums\EstadoVehiculo;
use App\Enums\EtapaFoto;
use App\Enums\LugarCatalizador;
use App\Enums\MetodoPago;
use App\Enums\MetodoPagoGruero;
use App\Enums\UbicacionDestino;
use App\Models\Vehicle;
use Carbon\CarbonInterface;

if (! function_exists('dinero')) {
    /**
     * Formatea un monto como dinero en dólares: 1234.5 => "$1,234.50".
     */
    function dinero(float|int|string|null $valor): string
    {
        return '$'.number_format((float) ($valor ?? 0), 2, '.', ',');
    }
}

if (! function_exists('nombreCampo')) {
    /**
     * Nombre legible de un campo, en el idioma del usuario: "precio_compra"
     * pasa a "precio de compra" o "purchase price".
     *
     * Reutiliza el bloque 'attributes' de los validation.php de cada idioma,
     * que ya existe para los mensajes de validación: un solo diccionario para
     * las dos cosas.
     * Si el campo no está listado, devuelve el nombre con guiones bajos
     * convertidos en espacios, que siempre es más legible que la clave cruda.
     */
    function nombreCampo(string $campo): string
    {
        $clave = "validation.attributes.$campo";
        $traducido = __($clave);

        return $traducido === $clave ? str_replace('_', ' ', $campo) : $traducido;
    }
}

if (! function_exists('valorCampo')) {
    /**
     * Valor legible de un dato de auditoría, en el idioma del usuario.
     *
     * Los detalles de auditoría guardan valores neutros ("casa_hugo",
     * "efectivo", true) a propósito: si guardáramos la etiqueta ya traducida,
     * cada fila quedaría en el idioma de quien hizo la acción. La traducción
     * se hace aquí, al mostrar.
     *
     * Las filas viejas guardaron la etiqueta en texto: no coinciden con ningún
     * caso del enum y se devuelven tal cual, que es lo correcto para un
     * registro histórico.
     */
    function valorCampo(string $campo, mixed $valor): string
    {
        if (is_bool($valor)) {
            return $valor ? __('Sí') : __('No');
        }

        // Las notas del sistema se guardan en español y son su propia clave;
        // las que escribió una persona no coinciden con ninguna y salen tal cual.
        if ($campo === 'nota' && is_string($valor)) {
            return __($valor);
        }

        $enums = [
            'categoria' => CategoriaGasto::class,
            'de' => EstadoVehiculo::class,
            'a' => EstadoVehiculo::class,
            'estado' => EstadoVehiculo::class,
            'pago' => MetodoPagoGruero::class,
            'metodo_pago_gruero' => MetodoPagoGruero::class,
            'metodo_pago' => MetodoPago::class,
            'destino' => UbicacionDestino::class,
            'ubicacion_destino' => UbicacionDestino::class,
            'titulacion' => EstadoTitulo::class,
            'estado_titulo' => EstadoTitulo::class,
            'etapa' => EtapaFoto::class,
            'color' => ColorVehiculo::class,
            'lugar' => LugarCatalizador::class,
            'estado_catalizador' => EstadoCatalizador::class,
        ];

        if (isset($enums[$campo]) && is_string($valor)) {
            return $enums[$campo]::tryFrom($valor)?->etiqueta() ?? $valor;
        }

        return (string) $valor;
    }
}

if (! function_exists('motivoPendiente')) {
    /**
     * Por qué una salida del inventario todavía no se puede valorar.
     *
     * Vive acá para que el reporte en pantalla y el Excel digan siempre lo
     * mismo: antes el Excel le decía "falta el monto del Junk car" a una fila
     * que era una venta.
     */
    function motivoPendiente(?string $motivo): string
    {
        return match ($motivo) {
            'sin_precio_venta' => __('Falta el precio de venta'),
            'sin_monto_junk' => __('Falta el monto del Junk car'),
            'sin_fecha' => __('Falta la fecha'),
            default => __('Falta el precio de compra'),
        };
    }
}

if (! function_exists('fecha')) {
    /** Fecha en formato corto, o un guion si todavía no se cargó. */
    function fecha(?CarbonInterface $valor): string
    {
        return $valor?->format('d/m/Y') ?? '—';
    }
}

if (! function_exists('enlaceWhatsapp')) {
    /**
     * Enlace https://wa.me/... que abre un chat con el negocio con el mensaje
     * ya escrito. Null si no hay número configurado (WHATSAPP_NUMERO): la
     * vista entonces no muestra el botón, en vez de un enlace roto.
     *
     * Sin mensaje, usa el saludo general del catálogo.
     */
    function enlaceWhatsapp(?string $mensaje = null): ?string
    {
        // wa.me exige solo dígitos: se limpian "+", espacios y guiones.
        $numero = preg_replace('/\D+/', '', (string) config('forte.whatsapp'));

        if ($numero === '') {
            return null;
        }

        $mensaje ??= __('Hola :negocio, quisiera información sobre los autos en venta.', [
            'negocio' => config('app.name'),
        ]);

        return 'https://wa.me/'.$numero.'?text='.rawurlencode($mensaje);
    }
}

if (! function_exists('enlaceWhatsappAuto')) {
    /**
     * Enlace de WhatsApp para preguntar por un auto del catálogo. El mensaje
     * sale listo para enviar, una línea por dato: el auto (año, marca y
     * modelo), su color, sus millas, su precio y el link a su ficha pública,
     * así el vendedor sabe de cuál se trata sin preguntar. Lo que el auto no
     * tiene cargado (color, millas, precio) no aparece.
     */
    function enlaceWhatsappAuto(Vehicle $vehiculo): ?string
    {
        $lineas = array_filter([
            __('Hola, me interesa este auto que vi en :negocio:', ['negocio' => config('app.name')]),
            __('Auto: :auto', ['auto' => $vehiculo->nombreCompleto()]),
            $vehiculo->color ? __('Color: :color', ['color' => $vehiculo->color->etiqueta()]) : null,
            $vehiculo->millas !== null ? __('Millas: :millas', ['millas' => number_format($vehiculo->millas)]) : null,
            $vehiculo->precio_sugerido !== null ? __('Precio: :precio', ['precio' => dinero($vehiculo->precio_sugerido)]) : null,
            route('catalogo.ficha', $vehiculo->id),
        ]);

        return enlaceWhatsapp(implode("\n", $lineas));
    }
}
