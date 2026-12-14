<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Exports\CatalizadoresExport;
use App\Exports\VehiculosExport;
use App\Livewire\Catalizadores\ListaCatalizadores;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\ListaVehiculos;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: ListaVehiculos, EnvioJunkCar y VehiculosExport tienen que traer
 * el mismo conjunto para los mismos filtros y el mismo rol; CatalizadoresExport
 * vs ListaCatalizadores; y que el Excel no filtre datos que la pantalla oculta.
 */
#[Group('qa')]
class NegFiltrosTest extends TestCase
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

    /** Un auto de cada estado (menos de 12: sin paginar), con textos para buscar. */
    private function inventario(): void
    {
        $datos = [
            [EstadoVehiculo::Comprado, 'Toyota', 'Corolla', 2019],
            [EstadoVehiculo::EnReparacion, 'Toyota', 'Camry', 2015],
            [EstadoVehiculo::Listo, 'Honda', 'Civic', 2019],
            [EstadoVehiculo::Listo, 'Toyota', 'Corolla', 2012],
            [EstadoVehiculo::Publicado, 'Honda', 'Accord', 2018],
            [EstadoVehiculo::Vendido, 'Ford', 'Focus', 2010],
            [EstadoVehiculo::Desguace, 'Nissan', 'Sentra', 2008],
            [EstadoVehiculo::EnCat, 'Toyota', 'Corolla', 2019],
            [EstadoVehiculo::EnCat, 'Chevrolet', 'Malibu_5', 2011],
        ];

        foreach ($datos as [$estado, $marca, $modelo, $anio]) {
            Vehicle::factory()->enEstado($estado)->create(['marca' => $marca, 'modelo' => $modelo, 'anio' => $anio]);
        }
    }

    /** @return array<int, array{string, string}> */
    public static function filtros(): array
    {
        $buscar = ['', 'toyota', 'toyota corolla', '2019', 'civic 2019', '%', '_', 'ZZZ', '  honda  ', 'malibu_'];
        $estado = ['', 'comprado', 'en_reparacion', 'listo', 'publicado', 'vendido', 'desguace', 'en_cat', 'inventado'];

        $casos = [];
        foreach ($buscar as $b) {
            foreach ($estado as $e) {
                $casos["buscar='{$b}' estado='{$e}'"] = [$b, $e];
            }
        }

        return $casos;
    }

    /** @return list<int> */
    private function idsLista(User $usuario, string $b, string $e): array
    {
        return Livewire::actingAs($usuario)
            ->withQueryParams(['buscar' => $b, 'estado' => $e])
            ->test(ListaVehiculos::class)
            ->viewData('vehiculos')->getCollection()->pluck('id')->sort()->values()->all();
    }

    /** @return list<int> */
    private function idsExport(User $usuario, string $b, string $e): array
    {
        return (new VehiculosExport($usuario, $b, $e))->collection()->pluck('id')->sort()->values()->all();
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    #[DataProvider('filtros')]
    public function test_lista_y_excel_traen_lo_mismo_para_admin_y_vendedor_y_la_lista_para_mecanico(string $b, string $e): void
    {
        $this->inventario();

        foreach (['admin', 'vendedor'] as $rol) {
            $u = $this->usuario($rol);
            $this->assertSame(
                $this->idsLista($u, $b, $e),
                $this->idsExport($u, $b, $e),
                "Lista y Excel difieren para {$rol} con buscar='{$b}' estado='{$e}'"
            );
        }

        // Mecánico: no exporta, pero su lista nunca trae EnCat/Publicado/Vendido/Junk.
        $mecanico = $this->idsLista($this->usuario('mecanico'), $b, $e);
        $visibles = Vehicle::visiblePara($this->usuario('mecanico'))->pluck('id')->all();
        $this->assertEmpty(array_diff($mecanico, $visibles));
    }

    #[Group('qa-cobertura')]
    #[DataProvider('filtros')]
    public function test_el_envio_masivo_a_junk_trae_lo_mismo_que_la_lista_menos_los_finales(string $b, string $e): void
    {
        $this->inventario();
        $admin = $this->usuario('admin');

        $junk = Livewire::actingAs($admin)
            ->withQueryParams(['q' => $b, 'estado' => $e])
            ->test(EnvioJunkCar::class)
            ->viewData('vehiculos')->getCollection()->pluck('id')->sort()->values()->all();

        $esperados = Vehicle::query()
            ->whereIn('id', $this->idsLista($admin, $b, $e))
            ->whereNotIn('estado', [EstadoVehiculo::Vendido, EstadoVehiculo::Desguace])
            ->pluck('id')->sort()->values()->all();

        $this->assertSame($esperados, $junk, "Envío masivo difiere con q='{$b}' estado='{$e}'");
    }

    #[Group('qa-cobertura')]
    public function test_los_filtros_incluyen_a_los_en_cat_en_las_tres_pantallas(): void
    {
        $this->inventario();
        $admin = $this->usuario('admin');
        $enCat = Vehicle::where('estado', EstadoVehiculo::EnCat)->pluck('id')->sort()->values()->all();

        $this->assertCount(2, $enCat);
        $this->assertSame($enCat, $this->idsLista($admin, '', 'en_cat'));
        $this->assertSame($enCat, $this->idsExport($admin, '', 'en_cat'));
        $this->assertSame(
            $enCat,
            Livewire::actingAs($admin)->withQueryParams(['estado' => 'en_cat'])->test(EnvioJunkCar::class)
                ->viewData('vehiculos')->getCollection()->pluck('id')->sort()->values()->all()
        );
    }

    #[Group('qa-cobertura')]
    public function test_el_excel_del_vendedor_no_trae_compra_gastos_ni_ganancia_pero_el_del_admin_si(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create(['precio_compra' => 12345.67]);
        $auto->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'x', 'monto' => 777.77, 'fecha' => now()->toDateString()]);
        $auto->venta()->create(['fecha_venta' => now()->toDateString(), 'precio_venta' => 20000]);

        $vendedor = $this->usuario('vendedor');
        $export = new VehiculosExport($vendedor);
        $cabeceras = $export->headings();

        foreach (['Precio de compra', 'Gastos', 'Ganancia'] as $prohibida) {
            $this->assertNotContains(__($prohibida), $cabeceras, "El vendedor no debe ver la columna {$prohibida}");
        }

        $fila = $export->map($auto->fresh()->load(['venta', 'desguace'])->loadSum('gastos as gastos_total', 'monto'));
        $this->assertCount(count($cabeceras), $fila);
        $this->assertNotContains(12345.67, $fila);
        $this->assertNotContains(777.77, $fila);

        // Por la ruta real, el contenido del CSV tampoco tiene esas cifras.
        $respuesta = $this->actingAs($vendedor)->get('/exportar/vehiculos/csv')->assertOk();
        $csv = file_get_contents($respuesta->baseResponse->getFile()->getPathname());
        $this->assertStringNotContainsString('12345', $csv);
        $this->assertStringNotContainsString('777.77', $csv);

        $admin = $this->usuario('admin');
        $exportAdmin = new VehiculosExport($admin);
        $this->assertContains(__('Precio de compra'), $exportAdmin->headings());
        $this->assertContains(__('Ganancia'), $exportAdmin->headings());
    }

    #[Group('qa-cobertura')]
    public function test_el_excel_de_catalizadores_coincide_con_la_pestana_sin_filtros_y_con_su_orden(): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->create(['marca' => 'Kia', 'modelo' => 'Rio']);
        CatalyticConverter::factory()->count(4)->create(['vehicle_id' => $auto->id]);
        $borrado = Vehicle::factory()->create();
        CatalyticConverter::factory()->count(2)->create(['vehicle_id' => $borrado->id]);
        $borrado->delete();

        $pantalla = Livewire::actingAs($admin)->test(ListaCatalizadores::class)
            ->viewData('catalizadores')->getCollection()->pluck('id')->all();
        $excel = (new CatalizadoresExport)->collection()->pluck('id')->all();

        $this->assertCount(6, $pantalla);
        $this->assertSame($pantalla, $excel);
    }

    #[Group('qa-cobertura')]
    public function test_la_pestana_catalizadores_encuentra_por_el_auto_aunque_este_borrado(): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->create(['marca' => 'Kia', 'modelo' => 'Rio', 'anio' => 2014]);
        $cat = CatalyticConverter::factory()->create(['vehicle_id' => $auto->id, 'modelo' => 'ZX-9']);
        $auto->delete();

        foreach (['kia rio', '2014', 'ZX-9', $auto->vin, 'kia zx-9'] as $termino) {
            $ids = Livewire::actingAs($admin)->withQueryParams(['buscar' => $termino])->test(ListaCatalizadores::class)
                ->viewData('catalizadores')->getCollection()->pluck('id')->all();
            $this->assertSame([$cat->id], $ids, "buscar='{$termino}'");
        }
    }

    #[Group('qa-cobertura')]
    public function test_publicado_se_filtra_como_vendido_en_lista_y_excel(): void
    {
        $admin = $this->usuario('admin');
        $p = Vehicle::factory()->enEstado(EstadoVehiculo::Publicado)->create();
        $v = Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create();
        Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        $esperados = collect([$p->id, $v->id])->sort()->values()->all();

        foreach (['publicado', 'vendido'] as $valor) {
            $this->assertSame($esperados, $this->idsLista($admin, '', $valor), "lista {$valor}");
            $this->assertSame($esperados, $this->idsExport($admin, '', $valor), "excel {$valor}");
        }
    }

    #[Group('qa-cobertura')]
    public function test_ni_mecanico_ni_gruero_exportan(): void
    {
        foreach (['mecanico', 'gruero'] as $rol) {
            $this->actingAs($this->usuario($rol))->get('/exportar/vehiculos/csv')->assertForbidden();
        }
        foreach (['mecanico', 'vendedor', 'gruero'] as $rol) {
            $this->actingAs($this->usuario($rol))->get('/exportar/catalizadores')->assertForbidden();
            $this->actingAs($this->usuario($rol))->get('/catalizadores')->assertForbidden();
        }
    }
}
