<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorEstado;
use App\Livewire\Vehiculos\GestorFotosDocumentos;
use App\Livewire\Vehiculos\GestorGastos;
use App\Livewire\Vehiculos\GestorJunkCar;
use App\Livewire\Vehiculos\GestorVenta;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ServicioRentabilidad;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: bloqueo de Vendido / Junk car (solo Admin puede tocar) y
 * reversión eliminando la venta o el desguace.
 */
#[Group('qa')]
class NegBloqueoTest extends TestCase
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

    public static function rolesYFinales(): array
    {
        $casos = [];

        foreach (['admin', 'mecanico', 'vendedor', 'gruero'] as $rol) {
            foreach ([EstadoVehiculo::Vendido, EstadoVehiculo::Desguace] as $estado) {
                $casos["$rol en {$estado->value}"] = [$rol, $estado];
            }
        }

        return $casos;
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    #[DataProvider('rolesYFinales')]
    public function test_un_auto_bloqueado_solo_se_toca_siendo_admin(string $rol, EstadoVehiculo $estado): void
    {
        $usuario = $this->usuario($rol);
        $esAdmin = $rol === 'admin';
        $auto = Vehicle::factory()->enEstado($estado)->create(['asignado_a' => $usuario->id]);

        // Edición (policy).
        $this->assertSame($esAdmin, $usuario->can('update', $auto));

        // Gastos.
        $gastos = Livewire::actingAs($usuario)->test(GestorGastos::class, ['vehiculo' => $auto]);
        $this->assertSame($esAdmin, $gastos->instance()->puedeRegistrar());

        // Cambio de estado: nadie tiene botones sobre un estado final.
        $this->assertSame(
            [],
            app(\App\Services\ServicioEstadoVehiculo::class)->transicionesPermitidas($usuario, $auto)
        );

        // Corregir VIN / portada / borrar en la sección de fotos: solo Admin si ve el auto.
        if ($auto->esVisiblePara($usuario)) {
            $fotos = Livewire::actingAs($usuario)->test(GestorFotosDocumentos::class, ['vehiculo' => $auto]);
            $this->assertSame($esAdmin, $fotos->instance()->puedeModificar());
            $this->assertSame($esAdmin, $fotos->instance()->puedeBorrar($usuario->id));
        }
    }

    #[Group('qa-cobertura')]
    public function test_nadie_vuelve_a_vender_ni_a_mandar_a_junk_un_auto_ya_cerrado(): void
    {
        $admin = $this->usuario('admin');

        $vendido = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();
        $this->assertFalse($vendido->admiteRegistrarVenta($admin));

        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $vendido])
            ->set('monto_recibido', '1')->set('empresa', 'x')->call('registrar')->assertForbidden();

        $junk = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create();
        $this->assertFalse($junk->admiteRegistrarVenta($admin));
    }

    #[Group('qa-cobertura')]
    #[DataProvider('estadosPrevios')]
    public function test_eliminar_la_venta_vuelve_al_estado_de_donde_se_vendio(EstadoVehiculo $previo): void
    {
        $admin = $this->usuario('admin');
        $vendedor = $this->usuario('vendedor');
        $auto = Vehicle::factory()->enEstado($previo)->create();
        $auto->historialEstados()->create(['estado_anterior' => null, 'estado_nuevo' => $previo->value, 'user_id' => $admin->id]);

        Livewire::actingAs($vendedor)->test(GestorVenta::class, ['vehiculo' => $auto])
            ->set('precio_venta', '5000')->call('registrar')->assertHasNoErrors();
        $this->assertSame(EstadoVehiculo::Vendido, $auto->fresh()->estado);

        Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])->call('eliminarVenta');

        $this->assertSame($previo, $auto->fresh()->estado);
        $this->assertNull($auto->fresh()->venta);
        $this->assertSame(0.0, app(ServicioRentabilidad::class)->gananciaAcumulada(), 'Sin venta no hay ganancia');
    }

    public static function estadosPrevios(): array
    {
        return [
            'desde listo' => [EstadoVehiculo::Listo],
            'desde publicado' => [EstadoVehiculo::Publicado],
        ];
    }

    #[Group('qa-cobertura')]
    #[DataProvider('estadosPreviosJunk')]
    public function test_eliminar_el_desguace_vuelve_al_estado_de_donde_se_envio(EstadoVehiculo $previo): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->enEstado($previo)->create();

        $componente = Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $auto])
            ->set('fecha', now()->toDateString())->set('monto_recibido', '300')->set('empresa', 'J')
            ->call('registrar')->assertHasNoErrors();
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado);

        $componente->call('eliminarDesguace');

        $this->assertSame($previo, $auto->fresh()->estado);
        $this->assertNull($auto->fresh()->desguace);
    }

    public static function estadosPreviosJunk(): array
    {
        return [
            'comprado' => [EstadoVehiculo::Comprado],
            'en reparación' => [EstadoVehiculo::EnReparacion],
            'listo' => [EstadoVehiculo::Listo],
            'publicado' => [EstadoVehiculo::Publicado],
        ];
    }

    #[Group('qa-cobertura')]
    public function test_vender_revertir_y_volver_a_vender_usa_siempre_el_ultimo_cambio(): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        for ($i = 1; $i <= 3; $i++) {
            Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])
                ->set('precio_venta', (string) (1000 * $i))->call('registrar')->assertHasNoErrors();
            Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])->call('eliminarVenta');
            $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado, "ciclo {$i}");
        }

        $this->assertSame(6, $auto->historialEstados()->count());
        $this->assertSame(6, $auto->auditoria()->where('accion', 'cambio_estado')->count());
    }

    #[Group('qa-cobertura')]
    public function test_al_revertir_el_auto_vuelve_a_ser_editable_por_su_rol(): void
    {
        $admin = $this->usuario('admin');
        $mecanico = $this->usuario('mecanico');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto])->set('precio_venta', '900')->call('registrar');
        Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $auto->fresh()])->call('eliminarVenta');

        $this->assertTrue(
            Livewire::actingAs($mecanico)->test(GestorGastos::class, ['vehiculo' => $auto->fresh()])->instance()->puedeRegistrar()
        );
    }

    /**
     * Documenta una asimetría (ver "Preguntas para el dueño"): sin historial,
     * eliminar una venta cae en Publicado y eliminar un desguace cae en Comprado.
     */
    #[Group('qa-cobertura')]
    public function test_sin_historial_los_respaldos_de_reversion_son_distintos_para_venta_y_junk(): void
    {
        $admin = $this->usuario('admin');

        $v = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();
        $v->venta()->create(['precio_venta' => 100, 'user_id' => $admin->id]);
        Livewire::actingAs($admin)->test(GestorVenta::class, ['vehiculo' => $v])->call('eliminarVenta');
        $this->assertSame(EstadoVehiculo::Publicado, $v->fresh()->estado);

        $j = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create();
        $j->desguace()->create(['fecha' => now()->toDateString(), 'monto_recibido' => 100, 'empresa' => 'J', 'user_id' => $admin->id]);
        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $j])->call('eliminarDesguace');
        $this->assertSame(EstadoVehiculo::Comprado, $j->fresh()->estado);
    }

    /**
     * Documenta el comportamiento actual (ver "Preguntas para el dueño"): el
     * gruero asignado puede reescribir el monto de un Junk car ya completado,
     * incluso después de que el Admin lo corrigió, y la ganancia cambia.
     */
    #[Group('qa-cobertura')]
    public function test_el_gruero_puede_reescribir_el_monto_de_un_junk_car_ya_completado_y_corregido_por_el_admin(): void
    {
        $admin = $this->usuario('admin');
        $gruero = $this->usuario('gruero');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Comprado)->create(['asignado_a' => $gruero->id, 'precio_compra' => 100]);

        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $auto])
            ->set('fecha', now()->toDateString())->set('monto_recibido', '500')->set('empresa', 'J')->call('registrar');

        Livewire::actingAs($gruero)->test(GestorJunkCar::class, ['vehiculo' => $auto->fresh()])
            ->set('tiene_catalizador', '1')->set('monto_junk', '400')->call('guardar')->assertHasNoErrors();

        // El Admin corrige a 450...
        Livewire::actingAs($admin)->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->call('editar')->set('monto_recibido', '450')->call('actualizar')->assertHasNoErrors();
        $this->assertSame(350.0, $auto->fresh()->ganancia());

        // ...y el gruero lo vuelve a pisar con 1.
        Livewire::actingAs($gruero)->test(GestorJunkCar::class, ['vehiculo' => $auto->fresh()])
            ->set('tiene_catalizador', '1')->set('monto_junk', '1')->call('guardar')->assertHasNoErrors();

        $this->assertSame(-99.0, $auto->fresh()->ganancia());
    }
}
