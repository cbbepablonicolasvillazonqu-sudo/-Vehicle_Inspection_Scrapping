<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Admin\GestionUsuarios;
use App\Livewire\Admin\ReporteGanancias;
use App\Livewire\Catalizadores\ListaCatalizadores;
use App\Livewire\Vehiculos\AsignarRecojo;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\FormularioVehiculo;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorEstado;
use App\Livewire\Vehiculos\GestorFotosDocumentos;
use App\Livewire\Vehiculos\GestorGastos;
use App\Livewire\Vehiculos\GestorJunkCar;
use App\Livewire\Vehiculos\GestorRecojo;
use App\Livewire\Vehiculos\GestorVenta;
use App\Models\User;
use App\Models\Vehicle;
use Database\Factories\VehicleFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): acciones de Livewire llamadas "a mano" por roles
 * sin permiso, sobre vehículos que no ven o bloqueados, y propiedades públicas
 * manipuladas.
 *
 * Se monta el componente directamente (como si el usuario ya tuviera la página
 * abierta) y se llama la acción; así se prueba lo que valida el servidor y no
 * lo que esconde la vista.
 */
#[Group('qa')]
class SegLivewireTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesYPermisosSeeder::class);
    }

    /** Un componente nuevo en cada llamada: tras un 403 el anterior ya no sirve para otra acción. */
    private function montar(User $usuario, string $clase, Vehicle $vehiculo): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($usuario)->test($clase, ['vehiculo' => $vehiculo]);
    }

    private function gastoDe(Vehicle $vehiculo, ?User $autor = null): \App\Models\Expense
    {
        return $vehiculo->gastos()->create([
            'categoria' => 'piezas', 'descripcion' => 'Repuesto', 'monto' => 50,
            'fecha' => now()->format('Y-m-d'), 'user_id' => $autor?->id,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Cobertura (pasan hoy)                                              */
    /* ------------------------------------------------------------------ */

    /** Las pantallas exclusivas del Admin no se pueden montar con otro rol. */
    #[Group('qa-cobertura')]
    public function test_las_pantallas_de_admin_no_se_montan_con_otro_rol(): void
    {
        $pantallas = [GestionUsuarios::class, AsignarRecojo::class, EnvioJunkCar::class, ListaCatalizadores::class, FormularioVehiculo::class];

        foreach (['gruero', 'mecanico', 'vendedor'] as $rol) {
            $usuario = $this->usuarioConRol($rol);

            foreach ($pantallas as $pantalla) {
                Livewire::actingAs($usuario)->test($pantalla)->assertForbidden();
            }

            // El editor de un auto existente también: update exige Admin o editar vehiculos.
            $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create(['asignado_a' => $usuario->id]);
            Livewire::actingAs($usuario)->test(FormularioVehiculo::class, ['vehiculo' => $auto])->assertForbidden();
        }

        // El reporte de ganancias es una ruta con role:admin; el componente no se monta por otro camino.
        foreach (['gruero', 'mecanico', 'vendedor'] as $rol) {
            $this->actingAs($this->usuarioConRol($rol))->get('/reportes/ganancias')->assertForbidden();
        }
    }

    /** Cada rol sin el permiso recibe 403 al llamar las acciones protegidas de la ficha. */
    #[Group('qa-cobertura')]
    public function test_las_acciones_protegidas_de_la_ficha_dan_403_sin_el_permiso(): void
    {
        $gruero = $this->usuarioConRol('gruero');
        $mecanico = $this->usuarioConRol('mecanico');
        $vendedor = $this->usuarioConRol('vendedor');

        // Un auto Listo que los tres ven (el gruero lo tiene asignado).
        $listo = $this->autoEnVenta(['asignado_a' => $gruero->id]);

        // Vender: solo quien tiene "registrar ventas".
        foreach ([$gruero, $mecanico] as $usuario) {
            Livewire::actingAs($usuario)->test(GestorVenta::class, ['vehiculo' => $listo])->call('registrar')->assertForbidden();
        }

        // Desguace (Junk car con monto): solo Admin.
        foreach ([$gruero, $mecanico, $vendedor] as $usuario) {
            Livewire::actingAs($usuario)->test(GestorDesguace::class, ['vehiculo' => $listo])->call('registrar')->assertForbidden();
        }

        // Registrar el recojo: solo el gruero asignado o el Admin.
        foreach ([$mecanico, $vendedor] as $usuario) {
            Livewire::actingAs($usuario)->test(GestorRecojo::class, ['vehiculo' => $listo])->call('guardar')->assertForbidden();
        }

        // Gastos: solo "registrar gastos" (admin y mecánico).
        foreach ([$gruero, $vendedor] as $usuario) {
            Livewire::actingAs($usuario)->test(GestorGastos::class, ['vehiculo' => $listo])->call('nuevo')->assertForbidden();
        }

        // Catalizadores: solo Admin (cada acción).
        foreach ([$gruero, $mecanico, $vendedor] as $usuario) {
            $this->montar($usuario, GestorCatalizador::class, $listo)->call('registrar')->assertForbidden();
            $this->montar($usuario, GestorCatalizador::class, $listo)->call('cambiarEstado', 1, 'vendido')->assertForbidden();
            $this->montar($usuario, GestorCatalizador::class, $listo)->call('eliminar', 1)->assertForbidden();
        }

        $this->assertSame(0, $listo->venta()->count());
        $this->assertSame(0, $listo->gastos()->count());
        $this->assertNull($listo->desguace);
        $this->assertSame(EstadoVehiculo::Listo, $listo->fresh()->estado);
    }

    /** Vendido o en Junk car: quien no es Admin no toca ni la venta cerrada, ni gastos, ni el recojo. */
    #[Group('qa-cobertura')]
    public function test_un_vehiculo_vendido_o_en_junk_car_no_se_modifica_sin_ser_admin(): void
    {
        $gruero = $this->usuarioConRol('gruero');
        $mecanico = $this->usuarioConRol('mecanico');
        $vendedor = $this->usuarioConRol('vendedor');

        $vendido = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create(['asignado_a' => $gruero->id]);
        $vendido->venta()->create(['fecha_venta' => now()->format('Y-m-d'), 'precio_venta' => 5000, 'nombre_comprador' => 'Comprador']);
        $gasto = $this->gastoDe($vendido, $mecanico);

        // La venta cerrada: solo "editar ventas cerradas" (Admin).
        foreach ([$vendedor, $gruero] as $usuario) {
            foreach (['editar', 'actualizar', 'eliminarVenta', 'registrar'] as $accion) {
                $this->montar($usuario, GestorVenta::class, $vendido)->call($accion)->assertForbidden();
            }
        }

        // Gastos de un vendido: el mecánico (autor del gasto) ya no puede editarlo ni borrarlo ni sumar otro.
        $this->montar($mecanico, GestorGastos::class, $vendido)->call('nuevo')->assertForbidden();
        $this->montar($mecanico, GestorGastos::class, $vendido)->call('editar', $gasto->id)->assertForbidden();
        $this->montar($mecanico, GestorGastos::class, $vendido)->call('eliminar', $gasto->id)->assertForbidden();

        // El recojo de un vendido: el gruero asignado ya no puede reescribir el precio de compra.
        Livewire::actingAs($gruero)->test(GestorRecojo::class, ['vehiculo' => $vendido])->call('guardar')->assertForbidden();

        $this->assertSame(1, $vendido->gastos()->count());
        $this->assertNotNull($vendido->venta()->first());
        $this->assertSame(EstadoVehiculo::Vendido, $vendido->fresh()->estado);
    }

    /** Un gruero distinto del asignado no completa el recojo ni el Junk car, ni siquiera montando el componente. */
    #[Group('qa-cobertura')]
    public function test_otro_gruero_no_toca_el_recojo_ni_el_junk_car_ajeno(): void
    {
        $dueno = $this->usuarioConRol('gruero');
        $otro = $this->usuarioConRol('gruero');

        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Comprado)->create(['asignado_a' => $dueno->id]);
        $junk = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create(['asignado_a' => $dueno->id]);
        $junk->desguace()->create(['fecha' => now()->format('Y-m-d'), 'empresa' => 'Chatarra', 'monto_recibido' => 10]);

        Livewire::actingAs($otro)->test(GestorRecojo::class, ['vehiculo' => $auto])->call('guardar')->assertForbidden();
        Livewire::actingAs($otro)->test(GestorJunkCar::class, ['vehiculo' => $junk])->call('guardar')->assertForbidden();
    }

    /** Los botones de estado de cada rol no permiten saltos fuera de su matriz, ni siquiera mandando el valor a mano. */
    #[Group('qa-cobertura')]
    public function test_cambiar_estado_a_mano_respeta_la_matriz_de_cada_rol(): void
    {
        $admin = $this->usuarioConRol('admin');
        $gruero = $this->usuarioConRol('gruero');
        $mecanico = $this->usuarioConRol('mecanico');
        $vendedor = $this->usuarioConRol('vendedor');

        $listo = $this->autoEnVenta(['asignado_a' => $gruero->id]);

        // Gruero: no tiene "cambiar estado". Mecánico: Listo solo vuelve a En reparación. Vendedor: Listo solo a Publicado.
        foreach ([[$gruero, 'publicado'], [$gruero, 'desguace'], [$mecanico, 'publicado'], [$mecanico, 'vendido'], [$vendedor, 'vendido'], [$vendedor, 'desguace'], [$vendedor, 'en_cat']] as [$usuario, $estado]) {
            Livewire::actingAs($usuario)->test(GestorEstado::class, ['vehiculo' => $listo])
                ->call('cambiarEstado', $estado)
                ->assertHasErrors(['estado']);
        }

        // Ni el Admin salta a Vendido, Junk car o En CAT por el selector de estado: eso solo va por sus formularios.
        foreach (['vendido', 'desguace', 'en_cat'] as $estado) {
            Livewire::actingAs($admin)->test(GestorEstado::class, ['vehiculo' => $listo])
                ->call('cambiarEstado', $estado)
                ->assertHasErrors(['estado']);
        }

        $this->assertSame(EstadoVehiculo::Listo, $listo->fresh()->estado);
    }

    /**
     * Livewire serializa el modelo como {class, key} firmado: el navegador no
     * puede cambiar de vehículo ni escribiendo el modelo entero ni uno de sus campos.
     */
    #[Group('qa-cobertura')]
    public function test_el_vehiculo_de_un_componente_no_se_cambia_desde_el_navegador(): void
    {
        $admin = $this->usuarioConRol('admin');
        $vendedor = $this->usuarioConRol('vendedor');

        $mio = $this->autoEnVenta();
        $ajeno = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();

        $casos = [
            [$vendedor, GestorVenta::class],
            [$vendedor, GestorEstado::class],
            [$admin, GestorGastos::class],
            [$admin, GestorCatalizador::class],
            [$admin, GestorDesguace::class],
            [$admin, GestorFotosDocumentos::class],
            [$admin, GestorRecojo::class],
            [$admin, GestorJunkCar::class],
        ];

        foreach ($casos as [$usuario, $clase]) {
            // Asignar un id (o cualquier valor) a "vehiculo" no cambia el modelo.
            $componente = Livewire::actingAs($usuario)->test($clase, ['vehiculo' => $mio])->set('vehiculo', $ajeno->id);
            $this->assertSame($mio->id, $componente->get('vehiculo')->id, "{$clase}: set('vehiculo')");

            // Y tocar un campo del modelo directamente está prohibido.
            try {
                Livewire::actingAs($usuario)->test($clase, ['vehiculo' => $mio])->set('vehiculo.id', $ajeno->id);
                $this->fail("{$clase}: Livewire dejó escribir vehiculo.id");
            } catch (\Throwable $e) {
                $this->assertStringContainsString('model properties', $e->getMessage(), $clase);
            }
        }
    }

    /** Envío masivo a Junk car: los ids que llegan a mano se filtran en el servidor. */
    #[Group('qa-cobertura')]
    public function test_el_envio_masivo_ignora_ids_de_autos_ya_vendidos_o_inexistentes(): void
    {
        $admin = $this->usuarioConRol('admin');
        $vendido = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();
        $listo = $this->autoEnVenta();

        Livewire::actingAs($admin)->test(EnvioJunkCar::class)
            ->set('seleccion', [$vendido->id, 999999, $listo->id])
            ->call('enviar');

        $this->assertSame(EstadoVehiculo::Vendido, $vendido->fresh()->estado);
        $this->assertNull($vendido->desguace);
        $this->assertSame(EstadoVehiculo::Desguace, $listo->fresh()->estado);
    }

    /** Fotos y documentos de OTRO vehículo no se borran usando un id ajeno desde este componente. */
    #[Group('qa-cobertura')]
    public function test_no_se_borra_la_foto_ni_el_documento_de_otro_vehiculo_con_un_id_ajeno(): void
    {
        $admin = $this->usuarioConRol('admin');
        $mio = Vehicle::factory()->create();
        $otro = Vehicle::factory()->create();

        $fotoAjena = $this->foto($otro);
        $gastoAjeno = $this->foto($otro, deGasto: true);
        Storage::disk('privado')->put('vehiculos/doc-ajeno.pdf', '%PDF');
        $documentoAjeno = $otro->documentos()->create(['ruta' => 'vehiculos/doc-ajeno.pdf', 'nombre_original' => 'x.pdf']);
        $gasto = $this->gastoDe($otro);

        $fotos = Livewire::actingAs($admin)->test(GestorFotosDocumentos::class, ['vehiculo' => $mio]);
        $gastos = Livewire::actingAs($admin)->test(GestorGastos::class, ['vehiculo' => $mio]);

        foreach ([
            fn () => $fotos->call('eliminarFoto', $fotoAjena->id),
            fn () => $fotos->call('eliminarDocumento', $documentoAjeno->id),
            fn () => $fotos->call('marcarPortada', $fotoAjena->id),
            fn () => $gastos->call('eliminarFoto', $gastoAjeno->id),
            fn () => $gastos->call('eliminar', $gasto->id),
            fn () => $gastos->call('editar', $gasto->id),
        ] as $accion) {
            try {
                $accion();
                $this->fail('La acción sobre un id de otro vehículo no debería funcionar');
            } catch (\Throwable $e) {
                $this->assertStringContainsString('No query results', $e->getMessage());
            }
        }

        $this->assertDatabaseHas('vehicle_photos', ['id' => $fotoAjena->id]);
        $this->assertDatabaseHas('vehicle_documents', ['id' => $documentoAjeno->id]);
        $this->assertDatabaseHas('expenses', ['id' => $gasto->id]);
    }

    /** Un mecánico no edita ni borra los gastos de otra persona, aunque el auto siga en el taller. */
    #[Group('qa-cobertura')]
    public function test_un_mecanico_no_edita_ni_borra_el_gasto_de_otro_usuario(): void
    {
        $mecanico = $this->usuarioConRol('mecanico');
        $otroMecanico = $this->usuarioConRol('mecanico');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();
        $gasto = $this->gastoDe($auto, $otroMecanico);

        $this->montar($mecanico, GestorGastos::class, $auto)->call('editar', $gasto->id)->assertForbidden();
        $this->montar($mecanico, GestorGastos::class, $auto)->call('eliminar', $gasto->id)->assertForbidden();

        $this->assertDatabaseHas('expenses', ['id' => $gasto->id]);
    }

    /* ------------------------------------------------------------------ */
    /* Bugs (fallan hoy)                                                  */
    /* ------------------------------------------------------------------ */

    /**
     * SEG-07: AsignarRecojo dice "solo enlaces de Google Maps" pero la
     * expresión regular no está anclada al final del dominio: cualquier dominio
     * que EMPIECE con google.<algo>/maps o maps.app.goo.gl pasa, y el enlace se
     * muestra como botón "Ir a la ubicación" al gruero.
     */
    #[Group('qa-cobertura')]
    public function test_la_ubicacion_del_recojo_solo_acepta_dominios_de_google_maps(): void
    {
        $gruero = $this->usuarioConRol('gruero');
        $aceptadas = [];

        foreach (['https://google.com.evil.example/maps', 'https://maps.app.goo.gl.evil.example/x', 'https://google.evil.example/maps'] as $enlace) {
            $componente = Livewire::actingAs($this->usuarioConRol('admin'))->test(AsignarRecojo::class)
                ->set('marca', 'Ford')->set('modelo', 'Focus')->set('anio', '2013')
                ->set('vin', VehicleFactory::vinAleatorio())
                ->set('ubicacion_origen_url', $enlace)
                ->set('asignado_a', $gruero->id)
                ->call('guardar');

            if (! array_key_exists('ubicacion_origen_url', $componente->errors()->toArray())) {
                $aceptadas[] = $enlace;
            }
        }

        $this->assertSame(
            [],
            $aceptadas,
            'Esperado: rechazar enlaces cuyo dominio real no es de Google. Obtenido: se aceptaron '.implode(', ', $aceptadas),
        );
    }

    /**
     * SEG-14: GestorEstado::cambiarEstado usa EstadoVehiculo::from() con el
     * texto que manda el navegador: un valor inventado lanza ValueError (500)
     * en vez de un error de validación o un 404 (GestorCatalizador y
     * ListaCatalizadores sí usan tryFrom + 404).
     */
    #[Group('qa-cobertura')]
    public function test_un_estado_inventado_no_provoca_un_error_de_servidor(): void
    {
        $admin = $this->usuarioConRol('admin');
        $auto = $this->autoEnVenta();

        try {
            Livewire::actingAs($admin)->test(GestorEstado::class, ['vehiculo' => $auto])->call('cambiarEstado', 'estado-inventado');
        } catch (\ValueError $e) {
            $this->fail('Esperado: error de validación o 404. Obtenido: ValueError sin manejar (500): '.$e->getMessage());
        } catch (\Throwable $e) {
            // Un 404/422 controlado es lo esperado.
            $this->assertNotInstanceOf(\ValueError::class, $e);
        }

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
    }

    /**
     * SEG-12: GestorFotosDocumentos exige esVisiblePara en cada acción, pero
     * GestorGastos solo mira el permiso y que el auto no esté vendido. Un
     * mecánico con la ficha abierta puede seguir registrando gastos cuando el
     * Admin ya pasó el auto a En CAT o a "Vendido (publicado)", estados que el
     * mecánico no puede ver.
     */
    #[Group('qa-cobertura')]
    public function test_un_mecanico_no_registra_gastos_en_un_auto_que_ya_no_ve(): void
    {
        $mecanico = $this->usuarioConRol('mecanico');
        $registrados = [];

        foreach ([EstadoVehiculo::EnCat, EstadoVehiculo::Publicado] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create();
            $this->assertFalse($auto->esVisiblePara($mecanico), 'precondición: el mecánico no ve este estado');

            // Un 403 en cualquier paso corta la cadena: es el resultado esperado.
            try {
                Livewire::actingAs($mecanico)->test(GestorGastos::class, ['vehiculo' => $auto])
                    ->call('nuevo')
                    ->set('categoria', 'piezas')->set('descripcion', 'Repuesto')->set('monto', '10')
                    ->set('fecha', now()->format('Y-m-d'))
                    ->call('guardar');
            } catch (\Throwable) {
            }

            if ($auto->gastos()->count() > 0) {
                $registrados[] = $estado->value;
            }
        }

        $this->assertSame(
            [],
            $registrados,
            'Esperado: 403 (el mecánico no ve ese auto). Obtenido: se registró un gasto en autos en estado '.implode(', ', $registrados).'.',
        );
    }
}
