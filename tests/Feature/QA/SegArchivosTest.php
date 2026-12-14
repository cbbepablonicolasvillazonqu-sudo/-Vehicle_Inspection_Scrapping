<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Models\CatalyticConverter;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): /archivos/* con sesión, por rol.
 *
 * ArchivosPrivadosTest ya cubre fotos, documentos, gastos y contratos de un
 * auto en taller y de uno vendido. Aquí van los estados nuevos (En CAT, Junk
 * car), las fotos de catalizadores y los ids raros.
 */
#[Group('qa')]
class SegArchivosTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesYPermisosSeeder::class);
    }

    private function documento(Vehicle $vehiculo): VehicleDocument
    {
        $ruta = "vehiculos/{$vehiculo->id}/documentos/".uniqid().'.pdf';
        Storage::disk('privado')->put($ruta, '%PDF-1.4 titulo');

        return $vehiculo->documentos()->create(['ruta' => $ruta, 'nombre_original' => 'titulo.pdf']);
    }

    private function contrato(Vehicle $vehiculo): Sale
    {
        $ruta = "ventas/{$vehiculo->id}/".uniqid().'.pdf';
        Storage::disk('privado')->put($ruta, '%PDF-1.4 contrato con datos del comprador');

        return $vehiculo->venta()->create([
            'fecha_venta' => now()->format('Y-m-d'), 'precio_venta' => 5000, 'nombre_comprador' => 'Comprador',
            'contrato_ruta' => $ruta, 'contrato_nombre' => 'contrato.pdf',
        ]);
    }

    private function catalizadorConFoto(Vehicle $vehiculo): CatalyticConverter
    {
        $ruta = "catalizadores/{$vehiculo->id}/".uniqid().'.webp';
        $mini = "catalizadores/{$vehiculo->id}/mini/".uniqid().'.webp';
        Storage::disk('privado')->put($ruta, 'cat-grande');
        Storage::disk('privado')->put($mini, 'cat-chica');

        return CatalyticConverter::factory()->create([
            'vehicle_id' => $vehiculo->id, 'foto_ruta' => $ruta, 'foto_miniatura' => $mini, 'foto_nombre' => 'cat.jpg',
        ]);
    }

    /**
     * El Gruero conserva su ficha mientras el auto está asignado, en cualquier
     * estado; el mecánico y el vendedor pierden de vista un auto En CAT o en
     * Junk car, y con él sus fotos y documentos.
     */
    #[Group('qa-cobertura')]
    public function test_los_archivos_de_un_auto_en_cat_o_en_junk_car_siguen_la_visibilidad_de_la_ficha(): void
    {
        $admin = $this->usuarioConRol('admin');
        $gruero = $this->usuarioConRol('gruero');
        $mecanico = $this->usuarioConRol('mecanico');
        $vendedor = $this->usuarioConRol('vendedor');

        foreach ([EstadoVehiculo::EnCat, EstadoVehiculo::Desguace] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create(['asignado_a' => $gruero->id]);
            $urls = [
                'foto' => $this->foto($auto)->url(),
                'foto mini' => $this->foto($auto, conMiniatura: true)->urlMiniatura(),
                'gasto' => $this->foto($auto, deGasto: true)->url(),
                'documento' => $this->documento($auto)->url(),
            ];

            foreach ($urls as $que => $url) {
                $this->assertSame(200, $this->actingAs($admin)->get($url)->getStatusCode(), "admin / {$que} / {$estado->value}");
                $this->assertSame(403, $this->actingAs($mecanico)->get($url)->getStatusCode(), "mecanico / {$que} / {$estado->value}");
                $this->assertSame(403, $this->actingAs($vendedor)->get($url)->getStatusCode(), "vendedor / {$que} / {$estado->value}");

                // El Gruero asignado ve su ficha, pero nunca la foto de un gasto.
                $this->assertSame($que === 'gasto' ? 403 : 200, $this->actingAs($gruero)->get($url)->getStatusCode(), "gruero / {$que} / {$estado->value}");
            }
        }
    }

    /** La foto del catalizador es solo del Admin, también su miniatura; el resto de roles y el visitante no. */
    #[Group('qa-cobertura')]
    public function test_la_foto_del_catalizador_es_solo_del_admin(): void
    {
        $auto = $this->autoEnVenta();
        $catalizador = $this->catalizadorConFoto($auto);

        $grande = route('archivos.catalizador', $catalizador);
        $chica = route('archivos.catalizador', ['catalizador' => $catalizador, 'tam' => 'mini']);

        // Primero el visitante (despues de actingAs la sesion queda abierta en la prueba).
        foreach ([$grande, $chica] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach ([$grande, $chica] as $url) {
            foreach (['mecanico', 'vendedor', 'gruero'] as $rol) {
                $usuario = $this->usuarioConRol($rol);
                $auto->update(['asignado_a' => $rol === 'gruero' ? $usuario->id : null]);

                $this->assertSame(403, $this->actingAs($usuario)->get($url)->getStatusCode(), "{$rol} pidiendo {$url}");
            }
        }

        $admin = $this->usuarioConRol('admin');
        $this->assertSame('cat-grande', $this->actingAs($admin)->get($grande)->baseResponse->getFile()->getContent());
        $this->assertSame('cat-chica', $this->actingAs($admin)->get($chica)->baseResponse->getFile()->getContent());

        // Un id que no existe o que no es un número: 404, nunca otro archivo.
        foreach (['/archivos/catalizadores/999999', '/archivos/catalizadores/abc', '/archivos/catalizadores/99999999999999999999'] as $url) {
            $this->assertSame(404, $this->actingAs($admin)->get($url)->getStatusCode(), $url);
        }
    }

    /** Los ids que no son números o no caben en un entero dan 404, no 500 ni otra respuesta. */
    #[Group('qa-cobertura')]
    public function test_ids_raros_en_las_rutas_de_archivos_dan_404(): void
    {
        $admin = $this->usuarioConRol('admin');

        foreach (['fotos', 'documentos', 'contratos'] as $tipo) {
            foreach (['abc', '-1', '0', '1.5', '99999999999999999999', '%00', '1%20or%201=1'] as $id) {
                $this->assertSame(404, $this->actingAs($admin)->get("/archivos/{$tipo}/{$id}")->getStatusCode(), "/archivos/{$tipo}/{$id}");
            }
        }
    }

    /**
     * Defensa en profundidad: si una ruta guardada en la base trajera "..", el
     * archivo de fuera de storage no se entrega.
     */
    #[Group('qa-cobertura')]
    public function test_una_ruta_con_puntos_puntos_no_entrega_archivos_de_fuera_del_disco(): void
    {
        $admin = $this->usuarioConRol('admin');
        $auto = Vehicle::factory()->create();
        $foto = $this->foto($auto);

        // Archivo "secreto" justo encima de la raíz del disco privado simulado.
        $secreto = dirname(Storage::disk('privado')->path('x')).DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'secreto-qa-seg.txt';
        $centinela = 'CONTENIDO-'.strrev('AQ-ODERCES'); // armado así para que no aparezca literal en el código que muestra la página de error
        file_put_contents($secreto, $centinela);

        try {
            $foto->update(['ruta' => '../secreto-qa-seg.txt', 'ruta_miniatura' => null]);

            $respuesta = $this->actingAs($admin)->get($foto->url());

            // Hoy da 500 (Flysystem detecta el recorrido de ruta): lo que importa es que no sea 200.
            $this->assertNotSame(200, $respuesta->getStatusCode());
            $this->assertFalse(str_contains((string) $respuesta->getContent(), $centinela), 'Se entregó un archivo de fuera del disco');
        } finally {
            @unlink($secreto);
        }
    }

    /** Las respuestas de archivos llevan nosniff y no se guardan en cachés compartidas. */
    #[Group('qa-cobertura')]
    public function test_las_respuestas_de_archivos_llevan_nosniff_y_cache_privada(): void
    {
        $admin = $this->usuarioConRol('admin');
        $auto = $this->autoEnVenta();
        $foto = $this->foto($auto);

        $privada = $this->actingAs($admin)->get($foto->url());
        $publica = $this->get($foto->urlCatalogo());

        foreach (['privada' => $privada, 'publica' => $publica] as $cual => $respuesta) {
            $respuesta->assertOk();
            $this->assertSame('nosniff', $respuesta->headers->get('X-Content-Type-Options'), $cual);
            $this->assertStringContainsString('private', (string) $respuesta->headers->get('Cache-Control'), $cual);
            $this->assertStringNotContainsString('public', (string) $respuesta->headers->get('Cache-Control'), $cual);
        }
    }

    /**
     * Documenta una decisión que conviene confirmar con el negocio: el Gruero
     * conserva la ficha de un auto que tuvo asignado aunque ya se vendió, y
     * con ella ve el precio de venta, los datos del comprador y el contrato.
     * Hoy es así (ArchivoController::contrato: "la sección de venta lo muestra
     * a todo el que ve la ficha"). Ver informe, sección Sospechas.
     */
    #[Group('qa-cobertura')]
    public function test_documenta_que_el_gruero_con_un_auto_asignado_ya_vendido_ve_los_datos_del_comprador(): void
    {
        $gruero = $this->usuarioConRol('gruero');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create(['asignado_a' => $gruero->id]);
        $venta = $this->contrato($auto);
        $venta->update(['telefono_comprador' => '555-0100', 'email_comprador' => 'comprador@example.test']);

        $html = $this->actingAs($gruero)->get(route('vehiculos.ficha', $auto))->assertOk()->getContent();

        $this->assertStringContainsString('555-0100', $html);
        $this->assertStringContainsString('comprador@example.test', $html);
        $this->assertSame(200, $this->actingAs($gruero)->get($venta->contratoUrl())->getStatusCode());
    }
}
