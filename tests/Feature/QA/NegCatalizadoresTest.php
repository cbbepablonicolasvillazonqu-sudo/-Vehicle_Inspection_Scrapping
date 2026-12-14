<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorEstado;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: "Enviar a CAT" - registrar, editar, borrar y volver atrás con
 * ServicioEstadoVehiculo::estadoAntesDe (ciclos, sin historial, Junk car).
 */
#[Group('qa')]
class NegCatalizadoresTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    private function gestor(Vehicle $auto): Testable
    {
        return Livewire::actingAs($this->admin)->test(GestorCatalizador::class, ['vehiculo' => $auto->fresh()]);
    }

    private function enviar(Vehicle $auto, string $modelo = 'AB-1'): void
    {
        $this->gestor($auto)
            ->set('modelo', $modelo)->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())
            ->call('registrar')->assertHasNoErrors();
    }

    private function cat(Vehicle $auto, string $modelo): CatalyticConverter
    {
        return $auto->catalizadores()->where('modelo', $modelo)->firstOrFail();
    }

    private function aJunk(Vehicle $auto, ?string $monto = '300'): Testable
    {
        return Livewire::actingAs($this->admin)
            ->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->set('fecha', now()->toDateString())
            ->set('monto_recibido', (string) $monto)
            ->set('empresa', 'Junkyard')
            ->call('registrar')
            ->assertHasNoErrors();
    }

    /* ------------------------------- BUGS --------------------------------- */

    /**
     * El servicio dice (comentario de ServicioCatalizadores y de
     * ServicioEstadoVehiculo) que no debe quedar "un auto En CAT sin ningún
     * catalizador anotado". Camino: Listo → CAT → Junk car → se borra el
     * catalizador (el auto sigue en Junk car, no se toca) → se borra el Junk car
     * → estadoAntesDe(Desguace) devuelve EnCat.
     *
     * OJO: CatalizadoresTest::test_de_en_cat_a_junk_car_y_de_vuelta_al_borrar_el_junk_car
     * deja el catalizador y por eso no lo ve; el caso con el catalizador borrado
     * en medio no está cubierto.
     */
    #[Group('qa-bug')]
    public function test_borrar_el_junk_car_no_deja_un_auto_en_cat_sin_catalizadores(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();
        $this->enviar($auto, 'UNICO');
        $desguace = $this->aJunk($auto);

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'UNICO')->id);
        $this->assertSame(0, $auto->catalizadores()->count(), 'Precondición');
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado, 'Precondición: sigue en Junk car');

        $desguace->call('eliminarDesguace');

        $auto->refresh();
        $this->assertFalse(
            $auto->estado === EstadoVehiculo::EnCat && $auto->catalizadores()->count() === 0,
            'El auto quedó En CAT sin ningún catalizador registrado (debería volver a su estado anterior a CAT, p. ej. Listo).'
        );
    }

    /**
     * Mismo hueco por el envío masivo a Junk car (la otra puerta de entrada).
     */
    #[Group('qa-bug')]
    public function test_envio_masivo_a_junk_y_borrar_el_junk_car_no_deja_en_cat_sin_catalizadores(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();
        $this->enviar($auto, 'UNICO');

        Livewire::actingAs($this->admin)->test(EnvioJunkCar::class)->set('seleccion', [$auto->id])->call('enviar');
        $this->assertSame(EstadoVehiculo::Desguace, $auto->fresh()->estado);

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'UNICO')->id);

        Livewire::actingAs($this->admin)
            ->test(GestorDesguace::class, ['vehiculo' => $auto->fresh()])
            ->call('eliminarDesguace');

        $auto->refresh();
        $this->assertFalse(
            $auto->estado === EstadoVehiculo::EnCat && $auto->catalizadores()->count() === 0,
            'El auto quedó En CAT sin ningún catalizador registrado.'
        );
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    public function test_varios_ciclos_de_ida_y_vuelta_restauran_estado_y_dato_de_catalizador_cada_vez(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['tiene_catalizador' => true]);

        foreach (range(1, 3) as $vuelta) {
            $this->enviar($auto, "C{$vuelta}");
            $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado, "ida {$vuelta}");
            $this->assertFalse($auto->fresh()->tiene_catalizador, "ida {$vuelta}: ya no tiene catalizador");

            $this->gestor($auto)->call('eliminar', $this->cat($auto, "C{$vuelta}")->id);
            $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado, "vuelta {$vuelta}");
            $this->assertTrue($auto->fresh()->tiene_catalizador, "vuelta {$vuelta}: vuelve el dato original");
        }

        $this->assertSame(3, $auto->historialEstados()->where('estado_nuevo', 'en_cat')->count());
        $this->assertSame(3, $auto->historialEstados()->where('estado_anterior', 'en_cat')->count());
    }

    #[Group('qa-cobertura')]
    public function test_borrar_el_ultimo_catalizador_sin_historial_devuelve_a_comprado(): void
    {
        // Dato viejo: auto En CAT creado sin pasar por el servicio, sin historial.
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnCat)->create();
        $cat = CatalyticConverter::factory()->create(['vehicle_id' => $auto->id]);
        $this->assertSame(0, $auto->historialEstados()->count());

        $this->gestor($auto)->call('eliminar', $cat->id);

        $this->assertSame(EstadoVehiculo::Comprado, $auto->fresh()->estado);
    }

    #[Group('qa-cobertura')]
    public function test_borrar_el_ultimo_catalizador_cuando_el_admin_ya_movio_el_auto_no_cambia_el_estado(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();
        $this->enviar($auto, 'X');

        Livewire::actingAs($this->admin)
            ->test(GestorEstado::class, ['vehiculo' => $auto->fresh()])
            ->call('cambiarEstado', 'listo');

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'X')->id);

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
    }

    #[Group('qa-cobertura')]
    public function test_cat_dos_veces_con_salida_intermedia_vuelve_al_estado_de_la_ultima_ida(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Comprado)->create();
        $this->enviar($auto, 'A');

        // El admin lo saca de CAT a Listo y lo vuelve a mandar.
        Livewire::actingAs($this->admin)->test(GestorEstado::class, ['vehiculo' => $auto->fresh()])->call('cambiarEstado', 'listo');
        $this->enviar($auto, 'B');

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'B')->id);
        $this->assertSame(EstadoVehiculo::EnCat, $auto->fresh()->estado, 'Queda A: sigue En CAT');

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'A')->id);
        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado, 'Vuelve al estado de la ÚLTIMA ida (Listo), no al de la primera');
    }

    #[Group('qa-cobertura')]
    public function test_editar_y_borrar_quedan_en_la_auditoria_con_el_usuario(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();
        $this->enviar($auto, 'ORIG');
        $cat = $this->cat($auto, 'ORIG');

        $this->gestor($auto)->call('editar', $cat->id)->set('modelo', 'NUEVO')->call('actualizar')->assertHasNoErrors();
        $this->gestor($auto)->call('eliminar', $cat->id);

        foreach (['enviado_a_cat', 'catalizador_editado', 'catalizador_eliminado'] as $accion) {
            $this->assertDatabaseHas('audit_logs', ['vehicle_id' => $auto->id, 'accion' => $accion, 'user_id' => $this->admin->id]);
        }
        $this->assertSame(
            $auto->historialEstados()->count(),
            $auto->auditoria()->where('accion', 'cambio_estado')->count(),
            'Cada fila del historial de estados tiene su fila de auditoría'
        );
    }

    #[Group('qa-cobertura')]
    public function test_no_se_envia_a_cat_un_auto_vendido_en_junk_borrado_ni_publicado(): void
    {
        foreach ([EstadoVehiculo::Vendido, EstadoVehiculo::Desguace, EstadoVehiculo::Publicado] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create();

            Livewire::actingAs($this->admin)
                ->test(GestorCatalizador::class, ['vehiculo' => $auto])
                ->set('modelo', 'X')->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())
                ->call('registrar')
                ->assertForbidden();

            $this->assertSame($estado, $auto->fresh()->estado);
            $this->assertSame(0, $auto->catalizadores()->count());
        }

        $borrado = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();
        $borrado->delete();
        Livewire::actingAs($this->admin)
            ->test(GestorCatalizador::class, ['vehiculo' => $borrado])
            ->set('modelo', 'X')->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())
            ->call('registrar')
            ->assertForbidden();
    }

    #[Group('qa-cobertura')]
    public function test_el_auto_en_cat_sale_del_catalogo_y_vuelve_al_borrar_el_ultimo_catalizador(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();
        $this->assertTrue(Vehicle::enCatalogo()->whereKey($auto->id)->exists());

        $this->enviar($auto, 'Z');
        $this->assertFalse(Vehicle::enCatalogo()->whereKey($auto->id)->exists());

        $this->gestor($auto)->call('eliminar', $this->cat($auto, 'Z')->id);
        $this->assertTrue(Vehicle::enCatalogo()->whereKey($auto->id)->exists());
    }
}
