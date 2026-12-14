<?php

namespace App\Http\Controllers;

use App\Models\CatalyticConverter;
use App\Models\Sale;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehiclePhoto;
use App\Services\ServicioArchivos;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Entrega los archivos que suben los usuarios, solo con sesión y permiso.
 *
 * Cada tipo pide lo mismo que la sección de la ficha donde se muestra. Los id
 * son consecutivos y se adivinan: si alguien no ve esa sección, tampoco puede
 * pedir el archivo escribiendo el id a mano.
 */
class ArchivoController extends Controller
{
    /**
     * Lo único que se muestra en el navegador; cualquier otro tipo se descarga.
     * Las subidas ya filtran el formato, esto es por si algo se cuela.
     */
    private const EN_LINEA = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'bmp' => 'image/bmp',
        'pdf' => 'application/pdf',
    ];

    /** Foto del vehículo (la ve quien ve la ficha) o de un gasto (además, quien ve los gastos). */
    public function foto(Request $request, VehiclePhoto $foto)
    {
        $this->autorizar($request, $foto->vehiculo, $foto->expense_id ? 'registrar gastos' : null);

        return $this->entregar($request, $this->rutaFoto($request, $foto), $foto->nombre_original);
    }

    /**
     * Foto del catálogo público: sin sesión, pero solo de la galería (nunca
     * de un gasto) de un vehículo que está en el catálogo. Todo lo demás da
     * 404, igual que un id que no existe, para no delatar qué ids hay.
     */
    public function fotoCatalogo(Request $request, VehiclePhoto $foto)
    {
        abort_if(
            $foto->expense_id !== null
                || ! Vehicle::enCatalogo()->whereKey($foto->vehicle_id)->exists(),
            404,
        );

        if ($request->query('tam') === 'og' && ($jpeg = $this->vistaPreviaJpeg($foto))) {
            return $jpeg;
        }

        return $this->entregar($request, $this->rutaFoto($request, $foto), $foto->nombre_original);
    }

    /**
     * ?tam=og: la foto en JPEG de hasta 1200 px de ancho, para la vista previa
     * al compartir el link de un auto (og:image). Las fotos se guardan solo en
     * WebP y WhatsApp no siempre muestra WebP en la vista previa.
     *
     * Se arma en el momento y no se guarda: se pide una vez por link
     * compartido, y así no quedan archivos sueltos al borrar la foto. Null si
     * GD no puede leerla: entonces va la foto tal cual.
     */
    private function vistaPreviaJpeg(VehiclePhoto $foto): ?Response
    {
        $disco = filled($foto->ruta) ? app(ServicioArchivos::class)->discoDe($foto->ruta) : null;
        $imagen = $disco ? @imagecreatefromstring((string) $disco->get($foto->ruta)) : false;

        if ($imagen === false) {
            return null;
        }

        if (imagesx($imagen) > 1200) {
            $imagen = imagescale($imagen, 1200);
        }

        ob_start();
        imagejpeg($imagen, null, 82);

        return response((string) ob_get_clean(), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="vista-previa.jpg"',
            // Igual que las demás fotos: un auto que sale del catálogo deja
            // de mostrar su foto apenas el servidor la niega.
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * ?tam=mini: la misma foto, más chica, con los mismos permisos. Si la
     * miniatura falta en el disco se entrega la foto: mejor pesada que rota.
     */
    private function rutaFoto(Request $request, VehiclePhoto $foto): ?string
    {
        return $request->query('tam') === 'mini'
            && filled($foto->ruta_miniatura)
            && app(ServicioArchivos::class)->discoDe($foto->ruta_miniatura)
                ? $foto->ruta_miniatura
                : $foto->ruta;
    }

    /** Documento del vehículo: la sección "Fotos, VIN y documentos". */
    public function documento(Request $request, VehicleDocument $documento)
    {
        $this->autorizar($request, $documento->vehiculo, 'completar datos del vehiculo');

        return $this->entregar($request, $documento->ruta, $documento->nombre_original);
    }

    /** Contrato de venta: la sección de venta lo muestra a todo el que ve la ficha. */
    public function contrato(Request $request, Sale $venta)
    {
        $this->autorizar($request, $venta->vehiculo);

        return $this->entregar($request, $venta->contrato_ruta, $venta->contrato_nombre);
    }

    /**
     * Foto de un catalizador: solo quien gestiona catalizadores (el Admin).
     * Sigue abriendo aunque el auto de origen se haya borrado: el registro de
     * catalizadores lo conserva. ?tam=mini entrega la miniatura.
     */
    public function catalizador(Request $request, CatalyticConverter $catalizador)
    {
        abort_unless($request->user()->can('gestionar catalizadores'), 403);

        $ruta = $request->query('tam') === 'mini'
            && filled($catalizador->foto_miniatura)
            && app(ServicioArchivos::class)->discoDe($catalizador->foto_miniatura)
                ? $catalizador->foto_miniatura
                : $catalizador->foto_ruta;

        return $this->entregar($request, $ruta, $catalizador->foto_nombre);
    }

    private function autorizar(Request $request, ?Vehicle $vehiculo, ?string $permiso = null): void
    {
        // Vehículo borrado: su ficha da 404, sus archivos también.
        abort_if($vehiculo === null, 404);

        $usuario = $request->user();

        abort_unless(
            $usuario->can('view', $vehiculo) && ($permiso === null || $usuario->can($permiso)),
            403,
        );
    }

    private function entregar(Request $request, ?string $ruta, ?string $nombre): BinaryFileResponse
    {
        $disco = filled($ruta) ? app(ServicioArchivos::class)->discoDe($ruta) : null;
        abort_if($disco === null, 404);

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $tipo = self::EN_LINEA[$extension] ?? null;

        $respuesta = new BinaryFileResponse($disco->path($ruta), 200, [
            'Content-Type' => $tipo ?? 'application/octet-stream',
        ]);

        $nombre = $this->nombreDescarga($nombre, $ruta);
        $respuesta->setContentDisposition(
            $tipo ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nombre,
            $this->nombreAscii($nombre, $ruta),
        );

        // El navegador puede guardarla, pero cada vez pregunta al servidor:
        // con sesión recibe "no cambió" (304) sin volver a bajarla; sin
        // sesión, el login. "private" evita que el CDN la guarde.
        $respuesta->setPrivate();
        $respuesta->headers->addCacheControlDirective('no-cache');
        $respuesta->setAutoLastModified();
        $respuesta->isNotModified($request);

        return $respuesta;
    }

    /**
     * El nombre con que se subió, sin barras (el encabezado no las admite) y
     * con la extensión del archivo que se entrega: la foto subida como
     * "IMG_1234.jpg" se guarda en WebP, y descargada con .jpg no abriría.
     */
    private function nombreDescarga(?string $nombre, string $ruta): string
    {
        $nombre = trim(str_replace(['/', '\\'], '-', (string) $nombre));

        if ($nombre === '') {
            return basename($ruta);
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

        if ($extension !== '' && strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== $extension) {
            $nombre = pathinfo($nombre, PATHINFO_FILENAME).'.'.$extension;
        }

        return $nombre;
    }

    /** Versión ASCII del nombre, para navegadores viejos. */
    private function nombreAscii(string $nombre, string $ruta): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]|%/', '', Str::ascii($nombre));

        return trim($ascii) !== '' ? $ascii : basename($ruta);
    }
}
