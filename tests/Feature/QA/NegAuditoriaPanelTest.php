<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Dashboard;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorEstado;
use App\Livewire\Vehiculos\GestorRecojo;
use App\Livewire\Vehiculos\GestorVenta;
use App\Livewire\Vehiculos\ListaVehiculos;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ServicioEstadoVehiculo;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: auditoría / historial de estados con usuario, gruero y panel.
 */
#[Group('qa')]
class NegAuditoriaPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
    }

    private function usuario(string $rol): User
    {
        return User::factory()->create()->assignRole($rol);
    }

    /* ------------------------------- BUGS --------------------------------- */

    /**
     * Cada tarjeta del panel enlaza a la lista filtrada; el número de la tarjeta
     * tiene que ser el número de filas que se ve al hacer clic.
     * "Vendidos" cuenta solo Publicado y "Vendidos este mes" solo las ventas del
     * mes, pero ambas abren la lista ?estado=vendido que trae Publicado + TODOS
     * los Vendido de la historia; "En inventario" abre la lista sin filtro, con
     * Vendidos y Junk car incluidos.
     */
    #[Group('qa-bug')]
    public function test_el_numero_de_cada_tarjeta_del_panel_es_el_de_filas_de_su_enlace(): void
    {
        $admin = $this->usuario('admin');

        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->count(2)->create();
        Vehicle::factory()->enEstado(EstadoVehiculo::Publicado)->count(1)->create();
        // Un vendido de hace meses y uno de este mes.
        foreach ([now()->subMonths(3), now()] as $fecha) {
            $v = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();
            $v->venta()->create(['fecha_venta' => $fecha->toDateString(), 'precio_venta' => 1000]);
        }
        Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->count(2)->create();

        $tarjetas = Livewire::actingAs($admin)->test(Dashboard::class)->viewData('tarjetas');
        $descuadres = [];

        foreach ($tarjetas as $t) {
            $filas = Livewire::actingAs($admin)
                ->withQueryParams($t['estado'] ? ['estado' => $t['estado']] : [])
                ->test(ListaVehiculos::class)
                ->viewData('vehiculos')->total();

            if ($filas !== $t['n']) {
                $descuadres[] = "«{$t['txt']}» dice {$t['n']} pero su enlace lista {$filas}";
            }
        }

        $this->assertSame([], $descuadres, implode('; ', $descuadres));
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    public function test_tarjetas_de_estado_simple_coinciden_con_su_lista(): void
    {
        $admin = $this->usuario('admin');
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->count(2)->create();
        Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->count(3)->create();
        Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->count(1)->create();
        Vehicle::factory()->enEstado(EstadoVehiculo::EnCat)->count(4)->create();

        $tarjetas = collect(Livewire::actingAs($admin)->test(Dashboard::class)->viewData('tarjetas'))->keyBy('clave');

        foreach (['listos', 'reparacion', 'desguace'] as $clave) {
            $total = Livewire::actingAs($admin)->withQueryParams(['estado' => $tarjetas[$clave]['estado']])
                ->test(ListaVehiculos::class)->viewData('vehiculos')->total();
            $this->assertSame($tarjetas[$clave]['n'], $total, $clave);
        }

        // En inventario incluye En CAT (sigue siendo del negocio).
        $this->assertSame(2 + 3 + 4, $tarjetas['inventario']['n']);
    }

    /**
     * Invariante de auditoría: a lo largo de un ciclo de vida completo con todos
     * los roles, cada fila del historial de estados tiene su fila de auditoría
     * 'cambio_estado' (mismo usuario, mismo de/a) y viceversa, y ninguna sin usuario.
     */
    #[Group('qa-cobertura')]
    public function test_cada_cambio_de_estado_queda_en_historial_y_auditoria_con_su_usuario(): void
    {
        [$admin, $gruero, $mecanico, $vendedor] = array_map(fn ($r) => $this->usuario($r), ['admin', 'gruero', 'mecanico', 'vendedor']);

        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Comprado)->create(['asignado_a' => $gruero->id, 'precio_compra' => null, 'fecha_compra' => null]);
        app(ServicioEstadoVehiculo::class)->registrarEstadoInicial($admin, $auto);

        // Gruero registra el recojo (no cambia estado, sí audita).
        Livewire::actingAs($gruero)->test(GestorRecojo::class, ['vehiculo' => $auto])
            ->set('metodo_pago_gruero', 'zelle')->set('ubicacion_destino', 'casa_hugo')
            ->set('estado_titulo', 'clean')->set('monto_pagado', '450')->call('guardar')->assertHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['vehicle_id' => $auto->id, 'accion' => 'recojo_registrado', 'user_id' => $gruero->id]);

        // Mecánico: Comprado → En reparación → Listo.
        $estado = fn (User $u, string $a) => Livewire::actingAs($u)
            ->test(GestorEstado::class, ['vehiculo' => $auto->fresh()])->call('cambiarEstado', $a)->assertHasNoErrors();
        $estado($mecanico, 'en_reparacion');
        $estado($mecanico, 'listo');

        // Vendedor: venta, y Admin la revierte.
        Livewire::actingAs($vendedor)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])->set('precio_venta', '900')->call('registrar');
        Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])->call('eliminarVenta');

        // Admin: CAT (dos catalizadores), se borran, vuelve a Listo.
        $cat = fn () => Livewire::actingAs($admin)->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()]);
        $cat()->set('modelo', 'A')->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())->call('registrar')->assertHasNoErrors();
        $cat()->set('modelo', 'B')->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())->call('registrar')->assertHasNoErrors();
        foreach ($auto->catalizadores()->pluck('id') as $id) {
            $cat()->call('eliminar', $id);
        }
        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);

        // Admin: Junk car individual y su reversión; después envío masivo.
        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->set('fecha', now()->toDateString())->set('monto_recibido', '10')->set('empresa', 'J')->call('registrar');
        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])->call('eliminarDesguace');
        Livewire::actingAs($admin)->test(EnvioJunkCar::class)->set('seleccion', [$auto->id])->call('enviar');
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado);

        // --- Invariante ---
        $historial = $auto->historialEstados()->whereNotNull('estado_anterior')->orderBy('id')->get();
        $auditoria = $auto->auditoria()->where('accion', 'cambio_estado')->orderBy('id')->get();

        $this->assertCount($historial->count(), $auditoria, 'Mismo número de cambios en historial y auditoría');
        $this->assertNull($auto->historialEstados()->whereNull('user_id')->first(), 'Ningún cambio sin usuario (historial)');
        $this->assertNull($auto->auditoria()->whereNull('user_id')->first(), 'Ninguna auditoría sin usuario');

        foreach ($historial as $i => $h) {
            $a = $auditoria[$i];
            $this->assertSame($h->user_id, $a->user_id, "fila {$i}: mismo usuario");
            $this->assertSame($h->estado_anterior->value, $a->detalles['de'], "fila {$i}: de");
            $this->assertSame($h->estado_nuevo->value, $a->detalles['a'], "fila {$i}: a");
        }

        // El admin puede abrir la ficha con toda esa auditoría sin errores.
        $this->actingAs($admin)->get("/vehiculos/{$auto->id}")->assertOk();
    }

    #[Group('qa-cobertura')]
    public function test_el_gruero_solo_ve_y_abre_lo_asignado_y_su_monto_alimenta_precio_y_fecha(): void
    {
        $g1 = $this->usuario('gruero');
        $g2 = $this->usuario('gruero');
        $mio = Vehicle::factory()->create(['asignado_a' => $g1->id, 'precio_compra' => null, 'fecha_compra' => null]);
        $ajeno = Vehicle::factory()->create(['asignado_a' => $g2->id]);
        $sinAsignar = Vehicle::factory()->create(['asignado_a' => null]);

        $this->assertSame([$mio->id], Vehicle::visiblePara($g1)->pluck('id')->all());
        $this->actingAs($g1)->get("/vehiculos/{$mio->id}")->assertOk();
        $this->actingAs($g1)->get("/vehiculos/{$ajeno->id}")->assertForbidden();
        $this->actingAs($g1)->get("/vehiculos/{$sinAsignar->id}")->assertForbidden();

        Livewire::actingAs($g1)->test(GestorRecojo::class, ['vehiculo' => $mio])
            ->set('metodo_pago_gruero', 'zelle')->set('ubicacion_destino', 'casa_hugo')
            ->set('estado_titulo', 'clean')->set('monto_pagado', '1234.5')->call('guardar')->assertHasNoErrors();

        $mio->refresh();
        $this->assertSame('1234.50', (string) $mio->precio_compra);
        $this->assertSame(now()->toDateString(), $mio->fecha_compra->toDateString());

        Livewire::actingAs($g1)->test(GestorRecojo::class, ['vehiculo' => $ajeno])
            ->set('metodo_pago_gruero', 'zelle')->set('ubicacion_destino', 'casa_hugo')
            ->set('estado_titulo', 'clean')->set('monto_pagado', '1')->call('guardar')->assertForbidden();
    }

    #[Group('qa-cobertura')]
    public function test_un_vin_repetido_avisa_pero_no_bloquea_ni_cuenta_a_los_borrados(): void
    {
        $vin = '1HGCM82633A004352';
        $a = Vehicle::factory()->create(['vin' => $vin]);
        $b = Vehicle::factory()->create(['vin' => $vin]); // la base lo permite
        $borrado = Vehicle::factory()->create(['vin' => $vin]);
        $borrado->delete();

        $admin = $this->usuario('admin');
        $r = Vehicle::conMismoVin($vin, $admin, $a->id);

        $this->assertSame([$b->id], $r['visibles']->pluck('id')->all());
        $this->assertSame(0, $r['ocultos']);

        // Un mecánico no ve nombres de autos que no puede ver, solo cuántos son.
        $b->forceFill(['estado' => EstadoVehiculo::Vendido])->save();
        $m = Vehicle::conMismoVin($vin, $this->usuario('mecanico'), $a->id);
        $this->assertCount(0, $m['visibles']);
        $this->assertSame(1, $m['ocultos']);
    }
}
