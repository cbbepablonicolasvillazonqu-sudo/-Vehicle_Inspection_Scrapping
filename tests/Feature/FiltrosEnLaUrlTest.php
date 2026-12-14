<?php

namespace Tests\Feature;

use App\Enums\EstadoVehiculo;
use App\Livewire\Admin\ReporteGanancias;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\ListaVehiculos;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Filtros que llegan por la URL en las pantallas del panel y en las
 * exportaciones (el catálogo público tiene sus propias pruebas).
 *
 * Con "?buscar[]=x" llegaba un arreglo donde se esperaba texto: las pantallas
 * con propiedades tipadas y las descargas que hacían (string) $valor daban
 * error 500. Ahora se ignora el valor raro y la página carga normal.
 */
class FiltrosEnLaUrlTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    /* ----------------------- Arreglos en la URL ----------------------- */

    public function test_las_pantallas_del_panel_no_se_rompen_con_arreglos_en_la_url(): void
    {
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['modelo' => 'Modelo-visible']);

        $this->actingAs($this->admin);

        foreach ([
            '/vehiculos?buscar[]=x&estado[]=y',
            '/vehiculos?buscar[a][b]=c',
            '/junk-car?q[]=x&estado[]=y',
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('Modelo-visible');
        }

        $this->get('/reportes/ganancias?mes[]=2026-01')
            ->assertOk()
            ->assertSee(now()->translatedFormat('F Y'));
    }

    public function test_las_descargas_no_se_rompen_con_arreglos_en_la_url(): void
    {
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        $this->actingAs($this->admin);

        $this->get('/exportar/vehiculos/xlsx?buscar[]=x&estado[]=y')->assertOk()->assertDownload();
        $this->get('/exportar/vehiculos/csv?buscar[a]=b')->assertOk()->assertDownload();

        // El mes inválido cae al actual, también en el nombre del archivo.
        $this->get('/exportar/ganancias?mes[]=2026-01')
            ->assertOk()
            ->assertDownload(__('ganancias').'-'.now()->format('Y-m').'.xlsx');
    }

    public function test_arreglos_enviados_desde_el_navegador_vuelven_al_valor_inicial(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ListaVehiculos::class)
            ->set('busqueda', ['x'])
            ->assertOk()
            ->assertSet('busqueda', '')
            ->set('filtroEstado', ['y'])
            ->assertSet('filtroEstado', '');

        Livewire::actingAs($this->admin)
            ->test(EnvioJunkCar::class)
            ->set('buscar', ['x'])
            ->assertOk()
            ->assertSet('buscar', '')
            ->set('estado', ['y'])
            ->assertSet('estado', '');

        Livewire::actingAs($this->admin)
            ->test(ReporteGanancias::class)
            ->set('mes', ['2026-01'])
            ->assertOk()
            ->assertSet('mes', now()->format('Y-m'));
    }

    public function test_un_numero_se_guarda_como_texto(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ListaVehiculos::class)
            ->set('busqueda', 2019)
            ->assertSet('busqueda', '2019');
    }

    public function test_los_filtros_normales_siguen_funcionando(): void
    {
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['marca' => 'Toyota', 'modelo' => 'Corolla']);
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['marca' => 'Honda', 'modelo' => 'Civic']);

        $this->actingAs($this->admin)
            ->get('/vehiculos?buscar=toyota&estado=listo')
            ->assertOk()
            ->assertSee('Corolla')
            ->assertDontSee('Civic');

        Livewire::withQueryParams(['buscar' => 'honda'])
            ->actingAs($this->admin)
            ->test(ListaVehiculos::class)
            ->assertSet('busqueda', 'honda')
            ->assertSee('Civic')
            ->assertDontSee('Corolla');
    }

    /* ------------------------ Mes del reporte ------------------------- */

    /** Borrar el campo de mes mandaba '' y el reporte daba error 500. */
    public function test_borrar_el_mes_del_reporte_vuelve_al_mes_actual(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ReporteGanancias::class, [])
            ->set('mes', '2026-03')
            ->assertSet('mes', '2026-03')
            ->set('mes', '')
            ->assertOk()
            ->assertSet('mes', now()->format('Y-m'));
    }

    public function test_un_mes_que_no_existe_vuelve_al_mes_actual(): void
    {
        foreach (['2026-13', '2026-00', 'abc', '2026-1'] as $mes) {
            Livewire::actingAs($this->admin)
                ->test(ReporteGanancias::class)
                ->set('mes', $mes)
                ->assertSet('mes', now()->format('Y-m'));

            $this->actingAs($this->admin)
                ->get('/reportes/ganancias?mes='.$mes)
                ->assertOk()
                ->assertSee(now()->translatedFormat('F Y'));
        }
    }

    public function test_un_mes_valido_se_respeta_en_la_pantalla_y_en_la_descarga(): void
    {
        Livewire::withQueryParams(['mes' => '2025-07'])
            ->actingAs($this->admin)
            ->test(ReporteGanancias::class)
            ->assertSet('mes', '2025-07');

        $this->actingAs($this->admin)
            ->get('/exportar/ganancias?mes=2025-07')
            ->assertOk()
            ->assertDownload(__('ganancias').'-2025-07.xlsx');
    }
}
