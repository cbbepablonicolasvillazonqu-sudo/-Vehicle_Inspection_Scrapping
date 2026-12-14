<?php

namespace Tests\Feature;

use App\Enums\EstadoVehiculo;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * Búsqueda, filtros (precio, millas, año), orden y paginación del catálogo.
 *
 * Inventario fijo, con valores elegidos para que cada filtro tenga una
 * respuesta clara:
 *
 *   Corolla  2015  120,000 mi   $4,000
 *   Civic    2019   50,000 mi   $9,000   (justo en el tope de 50,000)
 *   Focus    2021   20,000 mi  $12,000
 *   Altima   2017   sin millas  sin precio ("Consultar precio")
 *   Camry    2019   80,000 mi   $7,000
 */
class CatalogoPublicoFiltrosTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla', 'anio' => 2015, 'millas' => 120000, 'precio_sugerido' => 4000]);
        $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Civic', 'anio' => 2019, 'millas' => 50000, 'precio_sugerido' => 9000]);
        $this->autoEnVenta(['marca' => 'Ford', 'modelo' => 'Focus', 'anio' => 2021, 'millas' => 20000, 'precio_sugerido' => 12000]);
        $this->autoEnVenta(['marca' => 'Nissan', 'modelo' => 'Altima', 'anio' => 2017, 'millas' => null, 'precio_sugerido' => null]);
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Camry', 'anio' => 2019, 'millas' => 80000, 'precio_sugerido' => 7000]);

        // Fuera del catálogo: no debe aparecer ni contar para los años.
        Vehicle::factory()->enEstado(EstadoVehiculo::Vendido)->create([
            'marca' => 'Toyota', 'modelo' => 'Vendido', 'anio' => 2005, 'millas' => 10000, 'precio_sugerido' => 5000,
        ]);
    }

    /** Modelos en el orden en que salen en pantalla. */
    private function modelos(Testable $componente): array
    {
        return $componente->viewData('vehiculos')->pluck('modelo')->all();
    }

    /** El enlace de la tarjeta del auto con ese modelo, tal como sale en el HTML. */
    private function enlaceTarjeta(string $modelo): string
    {
        return 'href="'.route('catalogo.ficha', Vehicle::where('modelo', $modelo)->value('id')).'"';
    }

    private function catalogo(array $filtros = []): Testable
    {
        $componente = Livewire::test(CatalogoPublico::class);

        foreach ($filtros as $propiedad => $valor) {
            $componente->set($propiedad, $valor);
        }

        return $componente;
    }

    /* ---------------------------- Sin filtros ----------------------------- */

    public function test_sin_filtros_salen_todos_los_autos_en_venta_del_ultimo_cargado_al_primero(): void
    {
        $this->assertSame(['Camry', 'Altima', 'Focus', 'Civic', 'Corolla'], $this->modelos($this->catalogo()));
    }

    /* ------------------------------ Búsqueda ------------------------------ */

    public function test_busca_por_marca_modelo_y_anio(): void
    {
        $casos = [
            'toyota' => ['Camry', 'Corolla'],
            'CIVIC' => ['Civic'],
            '2019' => ['Camry', 'Civic'],
            'toyota 2019' => ['Camry'],
            'mazda' => [],
        ];

        foreach ($casos as $termino => $esperado) {
            $this->assertSame($esperado, $this->modelos($this->catalogo(['busqueda' => $termino])), "Búsqueda «{$termino}»");
        }
    }

    /* ------------------------------- Precio ------------------------------- */

    public function test_filtra_por_rango_de_precio(): void
    {
        $casos = [
            [['precioMin' => '5000', 'precioMax' => '10000'], ['Camry', 'Civic']],
            [['precioMin' => '8000'], ['Focus', 'Civic']],
            [['precioMax' => '5000'], ['Corolla']],
            [['precioMin' => '9000', 'precioMax' => '9000'], ['Civic']],
            [['precioMin' => '50000'], []],
        ];

        foreach ($casos as [$filtros, $esperado]) {
            $this->assertSame($esperado, $this->modelos($this->catalogo($filtros)), json_encode($filtros));
        }
    }

    public function test_un_rango_de_precio_al_reves_se_da_vuelta(): void
    {
        $this->assertSame(
            ['Camry', 'Civic'],
            $this->modelos($this->catalogo(['precioMin' => '10000', 'precioMax' => '5000'])),
        );
    }

    public function test_los_autos_sin_precio_salen_sin_filtro_pero_no_con_un_rango(): void
    {
        $this->assertContains('Altima', $this->modelos($this->catalogo()));
        $this->assertNotContains('Altima', $this->modelos($this->catalogo(['precioMin' => '0'])));
    }

    public function test_ordena_por_precio_con_los_sin_precio_al_final(): void
    {
        $this->assertSame(
            ['Corolla', 'Camry', 'Civic', 'Focus', 'Altima'],
            $this->modelos($this->catalogo(['orden' => 'precio_asc'])),
        );

        $this->assertSame(
            ['Focus', 'Civic', 'Camry', 'Corolla', 'Altima'],
            $this->modelos($this->catalogo(['orden' => 'precio_desc'])),
        );
    }

    /* ------------------------------- Millas ------------------------------- */

    public function test_filtra_por_millas_maximas_incluyendo_el_tope(): void
    {
        $casos = [
            '25000' => ['Focus'],
            '50000' => ['Focus', 'Civic'],
            '100000' => ['Camry', 'Focus', 'Civic'],
            '200000' => ['Camry', 'Focus', 'Civic', 'Corolla'],
        ];

        foreach ($casos as $tope => $esperado) {
            $this->assertSame($esperado, $this->modelos($this->catalogo(['millasMax' => $tope])), "Hasta {$tope} millas");
        }
    }

    public function test_un_tope_de_millas_que_no_esta_en_el_desplegable_se_ignora(): void
    {
        $componente = $this->catalogo(['millasMax' => '60000']);

        $componente->assertSet('millasMax', '');
        $this->assertCount(5, $this->modelos($componente));
    }

    public function test_ordena_por_menos_millas_con_los_sin_millas_al_final(): void
    {
        $this->assertSame(
            ['Focus', 'Civic', 'Camry', 'Corolla', 'Altima'],
            $this->modelos($this->catalogo(['orden' => 'millas_asc'])),
        );
    }

    /* -------------------------------- Año --------------------------------- */

    public function test_filtra_por_rango_de_anios(): void
    {
        $casos = [
            [['anioDesde' => '2017', 'anioHasta' => '2019'], ['Camry', 'Altima', 'Civic']],
            [['anioDesde' => '2020'], ['Focus']],
            [['anioHasta' => '2015'], ['Corolla']],
            [['anioDesde' => '2019', 'anioHasta' => '2017'], ['Camry', 'Altima', 'Civic']],
            [['anioDesde' => '2022'], []],
        ];

        foreach ($casos as [$filtros, $esperado]) {
            $this->assertSame($esperado, $this->modelos($this->catalogo($filtros)), json_encode($filtros));
        }
    }

    public function test_los_anios_del_desplegable_salen_del_catalogo_del_mas_nuevo_al_mas_viejo(): void
    {
        // 2005 es del auto vendido: no está en el catálogo, no se ofrece.
        $this->assertSame(
            [2021, 2020, 2019, 2018, 2017, 2016, 2015],
            $this->catalogo()->viewData('anios'),
        );
    }

    public function test_un_anio_elegido_fuera_del_rango_igual_aparece_en_el_desplegable(): void
    {
        $anios = Livewire::withQueryParams(['anio_desde' => '2010'])
            ->test(CatalogoPublico::class)
            ->assertSet('anioDesde', '2010')
            ->viewData('anios');

        $this->assertContains(2010, $anios);
        $this->assertSame(2021, $anios[0]);
    }

    public function test_sin_autos_en_venta_el_desplegable_de_anios_queda_vacio(): void
    {
        Vehicle::query()->update(['estado' => EstadoVehiculo::Vendido]);

        $this->assertSame([], $this->catalogo()->viewData('anios'));
    }

    /* --------------------------- Combinaciones ---------------------------- */

    public function test_los_filtros_se_combinan(): void
    {
        $this->assertSame(['Camry'], $this->modelos($this->catalogo([
            'busqueda' => 'toyota',
            'precioMin' => '5000',
        ])));

        $this->assertSame(['Camry', 'Civic'], $this->modelos($this->catalogo([
            'millasMax' => '100000',
            'anioDesde' => '2019',
            'precioMax' => '10000',
        ])));
    }

    public function test_los_filtros_se_leen_de_la_url(): void
    {
        $componente = Livewire::withQueryParams([
            'buscar' => 'toyota',
            'desde' => '3000',
            'hasta' => '8000',
            'millas' => '150000',
            'anio_desde' => '2015',
            'anio_hasta' => '2019',
            'orden' => 'precio_desc',
        ])->test(CatalogoPublico::class);

        $componente
            ->assertSet('busqueda', 'toyota')
            ->assertSet('precioMin', '3000')
            ->assertSet('precioMax', '8000')
            ->assertSet('millasMax', '150000')
            ->assertSet('anioDesde', '2015')
            ->assertSet('anioHasta', '2019')
            ->assertSet('orden', 'precio_desc');

        $this->assertSame(['Camry', 'Corolla'], $this->modelos($componente));

        // Y la página que llega por un enlace compartido muestra lo mismo. Se
        // mira el enlace de cada tarjeta: el nombre del modelo sale igual en
        // el desplegable de modelos.
        $this->get('/?buscar=toyota&desde=5000')
            ->assertOk()
            ->assertSee($this->enlaceTarjeta('Camry'), false)
            ->assertDontSee($this->enlaceTarjeta('Corolla'), false);
    }

    public function test_limpiar_filtros_vuelve_a_mostrar_todo_y_conserva_el_orden(): void
    {
        $componente = $this->catalogo([
            'busqueda' => 'toyota',
            'precioMin' => '5000',
            'precioMax' => '8000',
            'millasMax' => '100000',
            'anioDesde' => '2019',
            'anioHasta' => '2019',
            'modelo' => 'Camry',
            'color' => 'rojo',
            'orden' => 'precio_asc',
        ]);

        $this->assertTrue($componente->instance()->hayFiltros());

        $componente->call('limpiarFiltros')
            ->assertSet('busqueda', '')
            ->assertSet('precioMin', '')
            ->assertSet('precioMax', '')
            ->assertSet('millasMax', '')
            ->assertSet('anioDesde', '')
            ->assertSet('anioHasta', '')
            ->assertSet('modelo', '')
            ->assertSet('color', '')
            ->assertSet('orden', 'precio_asc');

        $this->assertFalse($componente->instance()->hayFiltros());
        $this->assertCount(5, $this->modelos($componente));
    }

    public function test_el_orden_no_cuenta_como_filtro(): void
    {
        $this->assertFalse($this->catalogo(['orden' => 'millas_asc'])->instance()->hayFiltros());
    }

    /* ----------------------------- Paginación ----------------------------- */

    public function test_muestra_de_a_12_autos_por_pagina(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->autoEnVenta();
        }

        $pagina = $this->catalogo()->viewData('vehiculos');

        $this->assertSame(15, $pagina->total());
        $this->assertCount(12, $pagina->items());

        $this->get('/?page=2')->assertOk()->assertSee('15 autos disponibles');
    }

    public function test_cambiar_cualquier_filtro_vuelve_a_la_primera_pagina(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->autoEnVenta(['precio_sugerido' => 1000 + $i, 'millas' => 10000, 'anio' => 2018]);
        }

        $cambios = [
            'busqueda' => 'o',
            'precioMin' => '1',
            'precioMax' => '99999',
            'millasMax' => '200000',
            'anioDesde' => '2010',
            'anioHasta' => '2025',
            'modelo' => 'Corolla',
            'color' => 'rojo',
            'orden' => 'precio_asc',
        ];

        foreach ($cambios as $propiedad => $valor) {
            $componente = $this->catalogo()->call('nextPage');
            $this->assertSame(2, $componente->instance()->getPage(), 'No pasó a la página 2');

            $componente->set($propiedad, $valor);
            $this->assertSame(1, $componente->instance()->getPage(), "Cambiar {$propiedad} debería volver a la página 1");
        }
    }
}
