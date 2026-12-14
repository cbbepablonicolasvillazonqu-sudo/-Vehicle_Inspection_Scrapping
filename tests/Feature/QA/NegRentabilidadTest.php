<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Exports\GananciasExport;
use App\Livewire\Admin\ReporteGanancias;
use App\Livewire\Dashboard;
use App\Livewire\Vehiculos\GestorVenta;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ServicioRentabilidad;
use Carbon\Carbon;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: rentabilidad (ServicioRentabilidad, ReporteGanancias,
 * GananciasExport y tarjetas del Dashboard).
 */
#[Group('qa')]
class NegRentabilidadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vendido(float $compra, ?float $venta, ?string $fecha, float $gasto = 0): Vehicle
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create(['precio_compra' => $compra]);

        if ($gasto > 0) {
            $auto->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'x', 'monto' => $gasto, 'fecha' => '2026-01-01']);
        }

        $auto->venta()->create(['fecha_venta' => $fecha, 'precio_venta' => $venta, 'user_id' => $this->admin->id]);

        return $auto;
    }

    /* ------------------------------- BUGS --------------------------------- */

    /**
     * Carbon::createFromFormat('Y-m', '2026-11') rellena el día con el de HOY.
     * Si hoy es 31, "2026-11-31" desborda a diciembre y el reporte del mes
     * elegido muestra OTRO mes. Idem febrero los días 29 a 31.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function hoyYMesElegido(): array
    {
        return [
            'hoy 31/dic, elige noviembre' => ['2026-12-31 10:00:00', '2026-11', '2026-11-15'],
            'hoy 31/mar, elige febrero' => ['2027-03-31 10:00:00', '2027-02', '2027-02-10'],
            'hoy 30/mar, elige febrero' => ['2027-03-30 10:00:00', '2027-02', '2027-02-10'],
            'hoy 31/oct, elige septiembre' => ['2026-10-31 10:00:00', '2026-09', '2026-09-20'],
        ];
    }

    #[Group('qa-cobertura')]
    #[DataProvider('hoyYMesElegido')]
    public function test_el_reporte_del_mes_elegido_no_salta_de_mes_en_dias_31(string $hoy, string $mes, string $fechaVenta): void
    {
        $auto = $this->vendido(1000, 3000, $fechaVenta);
        Carbon::setTestNow(Carbon::parse($hoy, config('app.timezone')));

        $componente = Livewire::actingAs($this->admin)
            ->test(ReporteGanancias::class)
            ->set('mes', $mes);

        $ids = $componente->viewData('salidas')->map(fn (array $s) => $s['vehiculo']->id)->all();

        $this->assertSame(
            [$auto->id],
            $ids,
            "Con ?mes={$mes} el reporte debe traer las ventas de ese mes aunque hoy sea {$hoy}; se desplazó al mes siguiente."
        );
    }

    #[Group('qa-cobertura')]
    #[DataProvider('hoyYMesElegido')]
    public function test_el_excel_de_ganancias_del_mes_elegido_no_salta_de_mes_en_dias_31(string $hoy, string $mes, string $fechaVenta): void
    {
        $auto = $this->vendido(1000, 3000, $fechaVenta);
        Carbon::setTestNow(Carbon::parse($hoy, config('app.timezone')));

        $filas = (new GananciasExport($mes))->collection();

        $this->assertTrue(
            $filas->contains(fn (array $fila) => $fila[1] === $auto->vin),
            "El Excel de {$mes} debe incluir la venta del {$fechaVenta} aunque hoy sea {$hoy}."
        );
    }

    #[Group('qa-cobertura')]
    public function test_una_venta_valorada_sin_fecha_no_desaparece_de_los_reportes_mensuales(): void
    {
        // Precio y compra completos, pero sin fecha (la fecha es opcional en el formulario).
        $this->vendido(1000, 4000, null);

        $rentabilidad = app(ServicioRentabilidad::class);
        $desde = now()->startOfMonth();
        $hasta = now()->endOfMonth();

        $enAcumulada = $rentabilidad->gananciaAcumulada();
        $enMes = $rentabilidad->salidasValoradas($desde, $hasta)->count();
        $enPendientes = $rentabilidad->salidasPendientes($desde, $hasta)->count();

        $this->assertSame(3000.0, $enAcumulada, 'Precondición: entra en la ganancia acumulada.');
        $this->assertGreaterThan(
            0,
            $enMes + $enPendientes,
            'Una venta con precio pero sin fecha suma en la ganancia acumulada y no aparece en NINGÚN mes ni en la lista de pendientes: el Admin no puede encontrarla para ponerle fecha.'
        );
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    public function test_el_ultimo_dia_del_mes_a_las_2359_cuenta_en_ese_mes_y_no_en_el_siguiente(): void
    {
        $zona = config('app.timezone');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['precio_compra' => 1000]);
        Carbon::setTestNow(Carbon::parse('2026-11-30 23:59:30', $zona));

        // La fecha que propone el formulario es la de "hoy" en la zona de la app.
        Livewire::actingAs(User::factory()->create()->assignRole('vendedor'))
            ->test(GestorVenta::class, ['vehiculo' => $auto])
            ->assertSet('fecha_venta', '2026-11-30')
            ->set('precio_venta', '2500')
            ->call('registrar')
            ->assertHasNoErrors();

        $this->assertSame('2026-11-30', $auto->fresh()->venta->fecha_venta->toDateString());

        $rentabilidad = app(ServicioRentabilidad::class);
        $this->assertSame(1500.0, $rentabilidad->gananciaDelMes(Carbon::parse('2026-11-15')));
        $this->assertSame(0.0, $rentabilidad->gananciaDelMes(Carbon::parse('2026-12-15')));
    }

    #[Group('qa-cobertura')]
    public function test_el_primer_y_ultimo_dia_del_mes_son_inclusivos(): void
    {
        $this->vendido(100, 600, '2026-11-01');
        $this->vendido(100, 700, '2026-11-30');
        $this->vendido(100, 800, '2026-12-01');
        $this->vendido(100, 900, '2026-10-31');

        // (600-100) + (700-100): solo las del 1 y el 30 de noviembre.
        $this->assertSame(1100.0, app(ServicioRentabilidad::class)->gananciaDelMes(Carbon::parse('2026-11-10')));
    }

    #[Group('qa-cobertura')]
    public function test_gasto_borrado_sube_la_ganancia_y_vehiculo_borrado_sigue_en_la_ganancia_pero_no_en_lo_invertido(): void
    {
        $auto = $this->vendido(1000, 3000, now()->toDateString(), gasto: 500);
        $r = app(ServicioRentabilidad::class);

        $this->assertSame(1500.0, $r->gananciaAcumulada());

        $auto->gastos()->delete();
        $this->assertSame(2000.0, $r->gananciaAcumulada());

        // Documenta el comportamiento actual (ver "Preguntas para el dueño"):
        // un vehículo borrado deja de contarse en el panel pero su venta sigue en la ganancia.
        $auto->delete();
        $this->assertSame(2000.0, $r->gananciaAcumulada());
        $this->assertSame(0.0, $r->totalInvertidoInventario());
    }

    #[Group('qa-cobertura')]
    public function test_total_invertido_cuenta_en_cat_y_publicado_pero_no_vendido_ni_junk_ni_borrados(): void
    {
        foreach ([EstadoVehiculo::Comprado, EstadoVehiculo::EnReparacion, EstadoVehiculo::Listo, EstadoVehiculo::Publicado, EstadoVehiculo::EnCat] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create(['precio_compra' => 1000]);
            $auto->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'x', 'monto' => 100, 'fecha' => now()->toDateString()]);
        }
        foreach ([EstadoVehiculo::Vendido, EstadoVehiculo::Desguace] as $estado) {
            $auto = Vehicle::factory()->enEstado($estado)->create(['precio_compra' => 7777]);
            $auto->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'x', 'monto' => 99, 'fecha' => now()->toDateString()]);
        }
        $borrado = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create(['precio_compra' => 5555]);
        $borrado->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'x', 'monto' => 55, 'fecha' => now()->toDateString()]);
        $borrado->delete();

        $this->assertSame(5500.0, app(ServicioRentabilidad::class)->totalInvertidoInventario());
    }

    #[Group('qa-cobertura')]
    public function test_los_catalizadores_no_tienen_valor_y_no_entran_en_la_ganancia(): void
    {
        $auto = $this->vendido(1000, 3000, now()->toDateString());
        CatalyticConverter::factory()->create(['vehicle_id' => $auto->id]);

        $this->assertSame(2000.0, $auto->fresh()->ganancia());
        $this->assertSame(2000.0, app(ServicioRentabilidad::class)->gananciaAcumulada());
        $this->assertFalse(Schema::hasColumn('catalytic_converters', 'precio'), 'No hay columna de valor: ver pregunta al dueño.');
    }

    #[Group('qa-cobertura')]
    public function test_junk_car_sin_monto_y_venta_sin_precio_no_suman_pero_se_cuentan_como_pendientes(): void
    {
        $this->vendido(1000, null, now()->toDateString());
        $junk = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create(['precio_compra' => 800]);
        $junk->desguace()->create(['fecha' => now()->toDateString(), 'monto_recibido' => null, 'user_id' => $this->admin->id]);

        $r = app(ServicioRentabilidad::class);

        $this->assertSame(0.0, $r->gananciaAcumulada());
        $this->assertSame(2, $r->contarPendientesDeValorar());
    }

    #[Group('qa-cobertura')]
    public function test_junk_car_con_monto_cero_es_una_salida_valorada_con_perdida(): void
    {
        $junk = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create(['precio_compra' => 800]);
        $junk->desguace()->create(['fecha' => now()->toDateString(), 'monto_recibido' => 0, 'user_id' => $this->admin->id]);

        $this->assertSame(-800.0, app(ServicioRentabilidad::class)->gananciaAcumulada());
    }

    public static function mesesInvalidos(): array
    {
        return [
            'mes 13' => ['2026-13'],
            'mes 00' => ['2026-00'],
            'texto' => ['abc'],
            'vacío' => [''],
            'con día' => ['2026-11-15'],
            'inyección' => ["2026-11' OR 1=1"],
            'arreglo' => [['x']],
        ];
    }

    #[Group('qa-cobertura')]
    #[DataProvider('mesesInvalidos')]
    public function test_un_mes_invalido_en_la_url_cae_al_mes_actual_en_pantalla_y_en_el_excel(mixed $mes): void
    {
        $this->vendido(100, 600, now()->toDateString());

        Livewire::actingAs($this->admin)
            ->withQueryParams(['mes' => $mes])
            ->test(ReporteGanancias::class)
            ->assertSet('mes', now()->format('Y-m'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get('/exportar/ganancias?'.http_build_query(['mes' => $mes]))
            ->assertOk();
    }

    #[Group('qa-cobertura')]
    public function test_el_panel_y_el_reporte_coinciden_en_ganancia_del_mes_y_acumulada(): void
    {
        $this->vendido(1000, 3000, now()->toDateString());
        $this->vendido(500, 900, now()->subMonths(2)->toDateString());

        $panel = Livewire::actingAs($this->admin)->test(Dashboard::class)->viewData('finanzas');
        $reporte = Livewire::actingAs($this->admin)->test(ReporteGanancias::class);

        $this->assertSame(2000.0, $panel['gananciaMes']);
        $this->assertSame($panel['gananciaMes'], $reporte->viewData('totalMes'));
        $this->assertSame(2400.0, $panel['gananciaAcumulada']);
        $this->assertSame($panel['gananciaAcumulada'], $reporte->viewData('acumulada'));
    }
}
