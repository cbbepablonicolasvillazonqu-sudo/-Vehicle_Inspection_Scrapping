<?php

namespace Tests\Feature;

use App\Enums\EstadoCatalizador;
use App\Enums\EstadoVehiculo;
use App\Livewire\Catalizadores\ListaCatalizadores;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorEstado;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ServicioEstadoVehiculo;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * "Enviar a CAT" (PDF del cliente, punto 2): el Admin registra el catalizador
 * que se le sacó a un auto, el auto pasa a En CAT y sale del catálogo; la
 * pestaña Catalizadores lista el registro y lo baja en Excel.
 */
class CatalizadoresTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = $this->usuarioConRol('admin');
    }

    /** Una foto de verdad (JPEG), como la que sube el celular. */
    private function imagenSubida(): UploadedFile
    {
        $imagen = imagecreatetruecolor(1600, 1200);
        ob_start();
        imagejpeg($imagen, null, 90);

        return UploadedFile::fake()->createWithContent('catalizador.jpg', ob_get_clean());
    }

    private function enviar(Vehicle $vehiculo, array $datos = [], ?User $usuario = null): Testable
    {
        $datos += ['modelo' => 'AB-1234', 'lugar' => 'casa_hugo', 'fecha' => now()->format('Y-m-d')];

        $componente = Livewire::actingAs($usuario ?? $this->admin)
            ->test(GestorCatalizador::class, ['vehiculo' => $vehiculo]);

        foreach ($datos as $campo => $valor) {
            $componente->set($campo, $valor);
        }

        return $componente->call('registrar');
    }

    /* ------------------------------ Enviar -------------------------------- */

    public function test_el_admin_envia_un_auto_en_venta_a_cat_y_sale_del_catalogo(): void
    {
        $auto = $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Accord']);
        $galeria = $this->foto($auto, portada: true);

        $this->get(route('catalogo.ficha', $auto))->assertOk();

        $this->enviar($auto, ['foto' => $this->imagenSubida()])->assertHasNoErrors();

        $auto->refresh();
        $this->assertSame(EstadoVehiculo::EnCat, $auto->estado);

        $catalizador = CatalyticConverter::sole();
        $this->assertSame('AB-1234', $catalizador->modelo);
        $this->assertSame('casa_hugo', $catalizador->lugar->value);
        $this->assertSame(EstadoCatalizador::Guardado, $catalizador->estado);
        $this->assertSame($this->admin->id, $catalizador->user_id);
        $this->assertSame('catalizador.jpg', $catalizador->foto_nombre);

        // La foto se guarda reducida, en WebP, con miniatura y en el disco privado.
        $this->assertStringStartsWith("catalizadores/{$auto->id}/", $catalizador->foto_ruta);
        $this->assertStringEndsWith('.webp', $catalizador->foto_ruta);
        Storage::disk('privado')->assertExists([$catalizador->foto_ruta, $catalizador->foto_miniatura]);

        $this->assertDatabaseHas('vehicle_status_histories', [
            'vehicle_id' => $auto->id,
            'estado_anterior' => 'listo',
            'estado_nuevo' => 'en_cat',
            'nota' => 'Enviado a CAT',
        ]);
        $this->assertDatabaseHas('audit_logs', ['vehicle_id' => $auto->id, 'accion' => 'enviado_a_cat']);

        // Fuera del catálogo: la tarjeta, la ficha y la foto pública.
        $this->get('/')->assertDontSee('href="'.route('catalogo.ficha', $auto).'"', false);
        $this->get(route('catalogo.ficha', $auto))->assertNotFound();
        $this->get(route('catalogo.foto', $galeria))->assertNotFound();
    }

    public function test_al_enviar_a_cat_se_sabe_que_no_tiene_catalizador_y_se_ofrece_el_junk_car(): void
    {
        $auto = $this->autoEnVenta(['tiene_catalizador' => null]);

        $this->enviar($auto);

        $this->assertFalse($auto->fresh()->tiene_catalizador);
        $envio = $auto->auditoria()->where('accion', 'enviado_a_cat')->sole();
        $this->assertNull($envio->detalles['tenia_catalizador_antes']);

        // La ficha ofrece mandarlo a Junk car, y el formulario de Junk car está.
        $this->actingAs($this->admin)->get(route('vehiculos.ficha', $auto))
            ->assertOk()
            ->assertSee('Sin catalizador.')
            ->assertSee('data-lleva-a="formulario-junk"', false)
            ->assertSee('id="formulario-junk"', false);
    }

    public function test_sumar_otro_catalizador_no_vuelve_a_marcar_ni_pierde_el_dato_anterior(): void
    {
        $auto = $this->autoEnVenta(['tiene_catalizador' => true]);

        $this->enviar($auto);
        $this->assertFalse($auto->fresh()->tiene_catalizador);
        $this->assertTrue($auto->auditoria()->where('accion', 'enviado_a_cat')->sole()->detalles['tenia_catalizador_antes']);

        $this->enviar($auto->fresh(), ['modelo' => 'SEGUNDO']);
        $this->assertSame(1, $auto->auditoria()->where('accion', 'enviado_a_cat')->count());
    }

    public function test_el_boton_de_junk_car_desaparece_cuando_ya_se_envio_a_junk_car(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto);

        $this->actingAs($this->admin)->get(route('vehiculos.ficha', $auto))
            ->assertSee('data-lleva-a="formulario-junk"', false);

        Livewire::actingAs($this->admin)
            ->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->set('fecha', now()->format('Y-m-d'))->set('monto_recibido', '100')->set('empresa', 'Junk')
            ->call('registrar')
            ->assertHasNoErrors();

        $this->actingAs($this->admin)->get(route('vehiculos.ficha', $auto))
            ->assertDontSee('data-lleva-a="formulario-junk"', false);
    }

    public function test_se_puede_enviar_desde_comprado_en_reparacion_y_listo(): void
    {
        foreach ([EstadoVehiculo::Comprado, EstadoVehiculo::EnReparacion, EstadoVehiculo::Listo] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create();

            $this->enviar($auto)->assertHasNoErrors();

            $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado, $estado->value);
        }
    }

    public function test_no_se_envia_desde_vendido_publicado_ni_junk_car(): void
    {
        foreach ([EstadoVehiculo::Publicado, EstadoVehiculo::Vendido, EstadoVehiculo::Desguace] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create();

            $this->enviar($auto)->assertForbidden();

            $this->assertSame($estado, $auto->fresh()->estado);
            $this->actingAs($this->admin)->get(route('vehiculos.ficha', $auto))
                ->assertOk()
                ->assertDontSee('data-lleva-a="formulario-cat"', false)
                ->assertDontSee('Confirmar envío a CAT');
        }

        $this->assertSame(0, CatalyticConverter::count());
    }

    public function test_los_datos_se_validan_y_sin_datos_no_cambia_nada(): void
    {
        $auto = $this->autoEnVenta();

        $this->enviar($auto, ['modelo' => '', 'lugar' => 'garaje_secreto', 'fecha' => now()->addDay()->format('Y-m-d')])
            ->assertHasErrors(['modelo', 'lugar', 'fecha']);

        $this->enviar($auto, ['modelo' => str_repeat('x', 81)])->assertHasErrors('modelo');

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
        $this->assertSame(0, CatalyticConverter::count());
    }

    public function test_un_segundo_catalizador_se_suma_sin_volver_a_cambiar_el_estado(): void
    {
        $auto = $this->autoEnVenta();

        $this->enviar($auto, ['modelo' => 'DELANTERO']);
        $this->enviar($auto->fresh(), ['modelo' => 'TRASERO'])->assertHasNoErrors();

        $this->assertSame(2, $auto->catalizadores()->count());
        $this->assertSame(1, $auto->historialEstados()->where('estado_nuevo', 'en_cat')->count());
        $this->assertDatabaseHas('audit_logs', ['vehicle_id' => $auto->id, 'accion' => 'catalizador_registrado']);
    }

    /* ------------------------------ Permisos ------------------------------ */

    public function test_los_demas_roles_no_envian_a_cat_ni_ven_la_seccion(): void
    {
        $auto = $this->autoEnVenta();
        $auto->update(['asignado_a' => null]);

        foreach (['mecanico', 'vendedor', 'gruero'] as $rol) {
            $usuario = $this->usuarioConRol($rol);

            if ($rol === 'gruero') {
                $auto->update(['asignado_a' => $usuario->id]);
            }

            $this->enviar($auto, [], $usuario)->assertForbidden();

            $this->actingAs($usuario)->get(route('vehiculos.ficha', $auto))
                ->assertOk()
                ->assertDontSee('Enviar a CAT')
                ->assertDontSee('Catalizadores (CAT)');
        }

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
        $this->assertSame(0, CatalyticConverter::count());
    }

    public function test_los_demas_roles_no_tocan_catalizadores_ya_registrados(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto, ['foto' => $this->imagenSubida()]);
        $catalizador = CatalyticConverter::sole();

        foreach (['mecanico', 'vendedor', 'gruero'] as $rol) {
            $usuario = $this->usuarioConRol($rol);

            $this->actingAs($usuario)->get(route('archivos.catalizador', $catalizador))->assertForbidden();
            $this->actingAs($usuario)->get('/catalizadores')->assertForbidden();
            $this->actingAs($usuario)->get('/exportar/catalizadores')->assertForbidden();

            Livewire::actingAs($usuario)
                ->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()])
                ->call('eliminar', $catalizador->id)
                ->assertForbidden();
        }

        $this->assertSame(1, CatalyticConverter::count());
    }

    public function test_sin_sesion_todo_pide_iniciar_sesion(): void
    {
        $catalizador = CatalyticConverter::factory()->create();

        foreach (['/catalizadores', '/exportar/catalizadores', route('archivos.catalizador', $catalizador)] as $ruta) {
            $this->get($ruta)->assertRedirect('/login');
        }
    }

    public function test_en_cat_no_es_un_boton_de_cambio_de_estado(): void
    {
        $servicio = app(ServicioEstadoVehiculo::class);

        foreach ([EstadoVehiculo::Comprado, EstadoVehiculo::EnReparacion, EstadoVehiculo::Listo, EstadoVehiculo::Publicado] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create();
            $this->assertNotContains(EstadoVehiculo::EnCat, $servicio->transicionesPermitidas($this->admin, $auto));
        }

        // Y un cambio armado a mano tampoco pasa.
        $auto = $this->autoEnVenta();
        Livewire::actingAs($this->admin)
            ->test(GestorEstado::class, ['vehiculo' => $auto])
            ->call('cambiarEstado', 'en_cat')
            ->assertHasErrors('estado');
        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);

        // Desde En CAT el Admin sí puede devolverlo a otro estado.
        $this->enviar($auto);
        $this->assertContains(EstadoVehiculo::Listo, $servicio->transicionesPermitidas($this->admin, $auto->fresh()));
    }

    /* --------------------------- Deshacer y Junk -------------------------- */

    public function test_eliminar_el_ultimo_catalizador_devuelve_el_auto_a_su_estado(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();
        $this->enviar($auto, ['modelo' => 'UNO', 'foto' => $this->imagenSubida()]);
        $this->enviar($auto->fresh(), ['modelo' => 'DOS']);

        [$uno, $dos] = [CatalyticConverter::where('modelo', 'UNO')->sole(), CatalyticConverter::where('modelo', 'DOS')->sole()];
        $gestor = Livewire::actingAs($this->admin)->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()]);

        $gestor->call('eliminar', $uno->id);
        $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado, 'Queda otro: sigue En CAT');
        Storage::disk('privado')->assertMissing([$uno->foto_ruta, $uno->foto_miniatura]);

        $gestor->call('eliminar', $dos->id);
        $this->assertSame(EstadoVehiculo::EnReparacion, $auto->fresh()->estado);
        $this->assertNull($auto->fresh()->tiene_catalizador, 'Vuelve a «sin dato»: ya no se da por hecho que no lo tiene');
        $this->assertDatabaseHas('vehicle_status_histories', [
            'vehicle_id' => $auto->id, 'estado_nuevo' => 'en_reparacion', 'nota' => 'Catalizador eliminado por Admin',
        ]);
        $this->assertSame(2, $auto->auditoria()->where('accion', 'catalizador_eliminado')->count());
    }

    public function test_de_en_cat_a_junk_car_y_de_vuelta_al_borrar_el_junk_car(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto);

        $desguace = Livewire::actingAs($this->admin)
            ->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->set('fecha', now()->format('Y-m-d'))
            ->set('monto_recibido', '300')
            ->set('empresa', 'Junkyard')
            ->call('registrar')
            ->assertHasNoErrors();
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado);

        // En Junk car (final) ya no se suman catalizadores.
        $this->enviar($auto->fresh())->assertForbidden();

        // Borrar el catalizador con el auto en Junk car no le cambia el estado.
        Livewire::actingAs($this->admin)
            ->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()])
            ->call('eliminar', CatalyticConverter::sole()->id);
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado);

        $desguace->call('eliminarDesguace');
        $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado);
    }

    public function test_no_se_toca_un_catalizador_de_otro_auto_desde_la_ficha(): void
    {
        $uno = $this->autoEnVenta();
        $otro = $this->autoEnVenta();
        $this->enviar($otro);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($this->admin)
            ->test(GestorCatalizador::class, ['vehiculo' => $uno])
            ->call('eliminar', CatalyticConverter::sole()->id);
    }

    /* ------------------------------- Editar ------------------------------- */

    public function test_editar_cambia_los_datos_reemplaza_la_foto_y_lo_audita(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto, ['foto' => $this->imagenSubida()]);
        $vieja = CatalyticConverter::sole();

        Livewire::actingAs($this->admin)
            ->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()])
            ->call('editar', $vieja->id)
            ->assertSet('modelo', 'AB-1234')
            ->set('modelo', 'XY-9999')
            ->set('lugar', 'oficina_1_aldi')
            ->set('foto', $this->imagenSubida())
            ->call('actualizar')
            ->assertHasNoErrors()
            ->assertSet('editandoId', null);

        $nuevo = $vieja->fresh();
        $this->assertSame('XY-9999', $nuevo->modelo);
        $this->assertSame('oficina_1_aldi', $nuevo->lugar->value);
        $this->assertNotSame($vieja->foto_ruta, $nuevo->foto_ruta);
        Storage::disk('privado')->assertMissing([$vieja->foto_ruta, $vieja->foto_miniatura]);
        Storage::disk('privado')->assertExists($nuevo->foto_ruta);

        $registro = $auto->auditoria()->where('accion', 'catalizador_editado')->sole();
        $this->assertSame(['antes' => 'AB-1234', 'despues' => 'XY-9999'], $registro->detalles['cambios']['modelo']);
        $this->assertSame(['antes' => 'casa_hugo', 'despues' => 'oficina_1_aldi'], $registro->detalles['cambios']['lugar']);

        // La auditoría de la ficha lo muestra legible.
        $this->actingAs($this->admin)->get(route('vehiculos.ficha', $auto))
            ->assertSee('Catalizador editado')
            ->assertSee('CASA HUGO')
            ->assertSee('OFICINA 1 ALDI');
    }

    /* ------------------------- Pestaña Catalizadores ---------------------- */

    public function test_la_pestana_marca_vendido_y_vuelve_a_guardado(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto);
        $catalizador = CatalyticConverter::sole();

        $lista = Livewire::actingAs($this->admin)->test(ListaCatalizadores::class);

        $lista->call('cambiarEstado', $catalizador->id, 'vendido');
        $this->assertSame(EstadoCatalizador::Vendido, $catalizador->fresh()->estado);

        $lista->call('cambiarEstado', $catalizador->id, 'guardado');
        $this->assertSame(EstadoCatalizador::Guardado, $catalizador->fresh()->estado);

        $this->assertSame(1, $auto->auditoria()->where('accion', 'catalizador_vendido')->count());
        $this->assertSame(1, $auto->auditoria()->where('accion', 'catalizador_guardado')->count());

        // El estado del auto no se toca: sigue En CAT.
        $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado);
    }

    public function test_la_pestana_busca_y_filtra(): void
    {
        $toyota = Vehicle::factory()->create(['marca' => 'Toyota', 'modelo' => 'Corolla']);
        $honda = Vehicle::factory()->create(['marca' => 'Honda', 'modelo' => 'Civic']);

        CatalyticConverter::factory()->for($toyota, 'vehiculo')->create(['modelo' => 'TY-100', 'lugar' => 'casa_hugo', 'estado' => 'guardado']);
        CatalyticConverter::factory()->for($honda, 'vehiculo')->create(['modelo' => 'HN-200', 'lugar' => 'oficina_1_aldi', 'estado' => 'vendido']);

        $modelos = fn (array $filtros) => collect(
            Livewire::withQueryParams($filtros)->actingAs($this->admin)
                ->test(ListaCatalizadores::class)
                ->viewData('catalizadores')->items()
        )->pluck('modelo')->sort()->values()->all();

        $this->assertSame(['HN-200', 'TY-100'], $modelos([]));
        $this->assertSame(['TY-100'], $modelos(['buscar' => 'ty-1']));
        $this->assertSame(['HN-200'], $modelos(['buscar' => 'honda civic']));
        $this->assertSame(['TY-100'], $modelos(['estado' => 'guardado']));
        $this->assertSame(['HN-200'], $modelos(['lugar' => 'oficina_1_aldi']));
        $this->assertSame([], $modelos(['buscar' => '%']));

        // Valores raros en la URL no filtran ni rompen la página.
        $this->assertSame(['HN-200', 'TY-100'], $modelos(['estado' => 'robado', 'lugar' => 'luna']));
        $this->actingAs($this->admin)->get('/catalizadores?buscar[]=x&estado[]=y&lugar[]=z')->assertOk();
    }

    public function test_la_foto_se_ve_con_permiso_y_la_miniatura_aparte(): void
    {
        $auto = $this->autoEnVenta();
        $this->enviar($auto, ['foto' => $this->imagenSubida()]);
        $catalizador = CatalyticConverter::sole();

        $foto = $this->actingAs($this->admin)->get(route('archivos.catalizador', $catalizador))->assertOk();
        $this->assertSame('image/webp', $foto->headers->get('Content-Type'));

        $mini = $this->actingAs($this->admin)->get(route('archivos.catalizador', ['catalizador' => $catalizador, 'tam' => 'mini']))->assertOk();
        $this->assertSame(Storage::disk('privado')->get($catalizador->foto_miniatura), $mini->baseResponse->getFile()->getContent());

        // Sin foto: 404, no un error.
        $sinFoto = CatalyticConverter::factory()->create();
        $this->actingAs($this->admin)->get(route('archivos.catalizador', $sinFoto))->assertNotFound();
    }

    public function test_un_auto_borrado_sigue_en_el_registro(): void
    {
        $auto = $this->autoEnVenta(['marca' => 'Mazda', 'modelo' => 'Tribute']);
        $this->enviar($auto, ['foto' => $this->imagenSubida()]);
        $catalizador = CatalyticConverter::sole();

        $auto->delete();

        $this->actingAs($this->admin)->get('/catalizadores')
            ->assertOk()
            ->assertSee('Mazda Tribute')
            ->assertSee('vehículo eliminado');
        $this->actingAs($this->admin)->get(route('archivos.catalizador', $catalizador))->assertOk();
    }

    public function test_el_admin_ve_la_pestana_en_el_menu_y_los_demas_no(): void
    {
        $this->actingAs($this->admin)->get('/panel')->assertSee(route('catalizadores.index'));

        foreach (['mecanico', 'vendedor', 'gruero'] as $rol) {
            $this->actingAs($this->usuarioConRol($rol))->get('/panel')->assertDontSee(route('catalizadores.index'));
        }
    }

    /* -------------------------------- Excel ------------------------------- */

    public function test_el_excel_trae_todo_el_registro_y_no_ejecuta_formulas(): void
    {
        $auto = $this->autoEnVenta(['marca' => 'Ford', 'modelo' => 'Focus', 'vin' => '1FAFP34N55W123456']);
        $this->enviar($auto, ['modelo' => '=1+1', 'foto' => $this->imagenSubida()]);

        $borrado = Vehicle::factory()->create(['marca' => 'Kia', 'modelo' => 'Rio']);
        CatalyticConverter::factory()->for($borrado, 'vehiculo')->create(['modelo' => 'KIA-1', 'estado' => 'vendido']);
        $borrado->delete();

        $respuesta = $this->actingAs($this->admin)->get('/exportar/catalizadores')->assertOk();
        $this->assertStringContainsString(
            'catalizadores-'.now()->format('Y-m-d').'.xlsx',
            $respuesta->headers->get('Content-Disposition'),
        );

        $hoja = IOFactory::load($respuesta->baseResponse->getFile()->getPathname())->getActiveSheet();
        $filas = $hoja->toArray();

        $this->assertSame(
            ['N°', 'Fecha', 'Auto de origen', 'VIN', 'Modelo del catalizador', 'Lugar', 'Estado', 'Registrado por', 'Foto'],
            $filas[0],
        );
        $this->assertCount(3, $filas, 'Encabezado + 2 catalizadores (también el del auto borrado)');

        $porModelo = collect(array_slice($filas, 1))->keyBy(4);
        $this->assertSame('Ford Focus', trim(preg_replace('/^\d{4}\s*/', '', $porModelo['=1+1'][2])));
        $this->assertSame('1FAFP34N55W123456', $porModelo['=1+1'][3]);
        $this->assertSame('Guardado', $porModelo['=1+1'][6]);
        $this->assertStringContainsString('/archivos/catalizadores/', $porModelo['=1+1'][8]);
        $this->assertSame('Vendido', $porModelo['KIA-1'][6]);
        $this->assertNull($porModelo['KIA-1'][8]);

        // "=1+1" queda como texto, no como fórmula.
        foreach ($hoja->getRowIterator(2) as $fila) {
            $celda = $hoja->getCell('E'.$fila->getRowIndex());
            $this->assertSame(DataType::TYPE_STRING, $celda->getDataType());
        }
    }
}
