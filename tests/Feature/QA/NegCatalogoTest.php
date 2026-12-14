<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorDesguace;
use App\Livewire\Vehiculos\GestorVenta;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * QA agente B: qué estados entran al catálogo y qué pasa con el auto al
 * venderlo, borrarlo, mandarlo a CAT o a Junk car; orden y paginación.
 */
#[Group('qa')]
class NegCatalogoTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = $this->usuarioConRol('admin');
    }

    public static function estados(): array
    {
        $casos = [];

        foreach (EstadoVehiculo::cases() as $estado) {
            $casos[$estado->value] = [$estado];
        }

        return $casos;
    }

    /** @return list<int> */
    private function idsDeLaPagina(?int $pagina = null, array $query = []): array
    {
        $c = Livewire::withQueryParams($query)->test(CatalogoPublico::class);

        if ($pagina) {
            $c->call('gotoPage', $pagina);
        }

        return $c->viewData('vehiculos')->getCollection()->pluck('id')->all();
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    #[DataProvider('estados')]
    public function test_solo_listo_entra_en_lista_ficha_y_foto_publicas(EstadoVehiculo $estado): void
    {
        $auto = Vehicle::factory()->enEstado($estado)->create();
        $foto = $this->foto($auto);
        $entra = $estado === EstadoVehiculo::Listo;

        $this->assertSame($entra, in_array($auto->id, $this->idsDeLaPagina(), true), 'lista');
        $this->get("/autos/{$auto->id}")->assertStatus($entra ? 200 : 404);
        $this->get("/catalogo/fotos/{$foto->id}")->assertStatus($entra ? 200 : 404);
    }

    #[Group('qa-cobertura')]
    public function test_vender_borrar_cat_y_junk_sacan_el_auto_y_revertir_lo_devuelve(): void
    {
        $vendedor = $this->usuarioConRol('vendedor');

        // Venta y su reversión.
        $a = $this->autoEnVenta();
        Livewire::actingAs($vendedor)->test(GestorVenta::class, ['vehiculo' => $a])->set('precio_venta', '100')->call('registrar');
        $this->assertNotContains($a->id, $this->idsDeLaPagina());
        Livewire::actingAs($this->admin)->test(GestorVenta::class, ['vehiculo' => $a->fresh()])->call('eliminarVenta');
        $this->assertContains($a->id, $this->idsDeLaPagina());

        // CAT.
        $b = $this->autoEnVenta();
        Livewire::actingAs($this->admin)->test(GestorCatalizador::class, ['vehiculo' => $b])
            ->set('modelo', 'M')->set('lugar', 'casa_hugo')->set('fecha', now()->toDateString())->call('registrar');
        $this->assertNotContains($b->id, $this->idsDeLaPagina());
        $this->get("/autos/{$b->id}")->assertNotFound();

        // Junk car y su reversión.
        $c = $this->autoEnVenta();
        $junk = Livewire::actingAs($this->admin)->test(GestorDesguace::class, ['vehiculo' => $c])
            ->set('fecha', now()->toDateString())->set('monto_recibido', '1')->set('empresa', 'J')->call('registrar');
        $this->assertNotContains($c->id, $this->idsDeLaPagina());
        $junk->call('eliminarDesguace');
        $this->assertContains($c->id, $this->idsDeLaPagina());

        // Borrado.
        $d = $this->autoEnVenta();
        $d->delete();
        $this->assertNotContains($d->id, $this->idsDeLaPagina());
        $this->get("/autos/{$d->id}")->assertNotFound();
    }

    #[Group('qa-cobertura')]
    public function test_la_paginacion_no_repite_ni_pierde_autos_en_ningun_orden_con_nulos(): void
    {
        $todos = [];

        foreach (range(1, 14) as $i) {
            $todos[] = $this->autoEnVenta([
                'precio_sugerido' => $i % 3 === 0 ? null : 1000 + ($i % 4) * 100,   // empates y nulos
                'millas' => $i % 5 === 0 ? null : 50000 + ($i % 3) * 1000,
            ])->id;
        }

        foreach (['recientes', 'precio_asc', 'precio_desc', 'millas_asc'] as $orden) {
            $uno = $this->idsDeLaPagina(null, ['orden' => $orden]);
            $dos = $this->idsDeLaPagina(2, ['orden' => $orden]);

            $this->assertCount(12, $uno, $orden);
            $this->assertCount(2, $dos, $orden);
            $this->assertEqualsCanonicalizing($todos, array_merge($uno, $dos), "Orden {$orden}: cada auto exactamente una vez");
        }

        // Orden por defecto: el último cargado primero.
        $recientes = $this->idsDeLaPagina();
        $this->assertSame($recientes, collect($recientes)->sortDesc()->values()->all());
    }

    #[Group('qa-cobertura')]
    public function test_sin_precio_y_sin_millas_el_catalogo_lo_dice_y_los_manda_al_final(): void
    {
        $caro = $this->autoEnVenta(['precio_sugerido' => 9000, 'millas' => 90000]);
        $barato = $this->autoEnVenta(['precio_sugerido' => 3000, 'millas' => 10000]);
        $sin = $this->autoEnVenta(['precio_sugerido' => null, 'millas' => null]);

        $this->assertSame([$barato->id, $caro->id, $sin->id], $this->idsDeLaPagina(null, ['orden' => 'precio_asc']));
        $this->assertSame([$caro->id, $barato->id, $sin->id], $this->idsDeLaPagina(null, ['orden' => 'precio_desc']));
        $this->assertSame([$barato->id, $caro->id, $sin->id], $this->idsDeLaPagina(null, ['orden' => 'millas_asc']));

        $html = Livewire::test(CatalogoPublico::class)->html();
        $this->assertStringContainsString('Consultar precio', $html);
        $this->assertStringContainsString('Millas no disponibles', $html);
    }

    #[Group('qa-cobertura')]
    public function test_el_catalogo_no_expone_precio_de_compra_vin_ni_notas(): void
    {
        $this->autoEnVenta([
            'precio_compra' => 4321.98, 'vin' => '1HGCM82633A004352', 'notas' => 'nota-secreta-del-taller',
            'precio_sugerido' => 8000,
        ]);

        $html = Livewire::test(CatalogoPublico::class)->html();

        foreach (['4321', '1HGCM82633A004352', 'nota-secreta-del-taller'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $html);
        }
    }
}
