<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Vehiculos\GestorEstado;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ServicioEstadoVehiculo;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA agente B: matriz exhaustiva rol x estado actual x destino contra el
 * README / docblock de ServicioEstadoVehiculo, y los botones de GestorEstado.
 */
#[Group('qa')]
class NegEstadosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
    }

    /**
     * Matriz esperada, escrita a mano desde el README y el docblock del servicio
     * (NO copiada del código):
     * - Admin: cualquier estado salvo los finales (Vendido/Desguace, que van por
     *   su formulario) y En CAT (solo "Enviar a CAT"); desde un final, nada.
     * - Mecánico: Comprado→EnReparacion, EnReparacion⇄Listo.
     * - Vendedor: Listo⇄Publicado.
     * - Gruero: nada.
     *
     * @return array<string, list<string>>  rol => estado => destinos
     */
    private static function esperada(string $rol, EstadoVehiculo $estado): array
    {
        $c = EstadoVehiculo::Comprado->value;
        $r = EstadoVehiculo::EnReparacion->value;
        $l = EstadoVehiculo::Listo->value;
        $p = EstadoVehiculo::Publicado->value;

        $finales = [EstadoVehiculo::Vendido, EstadoVehiculo::Desguace];

        if (in_array($estado, $finales, true)) {
            return [];
        }

        return match ($rol) {
            'admin' => array_values(array_diff([$c, $r, $l, $p], [$estado->value])),
            'mecanico' => match ($estado) {
                EstadoVehiculo::Comprado => [$r],
                EstadoVehiculo::EnReparacion => [$l],
                EstadoVehiculo::Listo => [$r],
                default => [],
            },
            'vendedor' => match ($estado) {
                EstadoVehiculo::Listo => [$p],
                EstadoVehiculo::Publicado => [$l],
                default => [],
            },
            default => [],
        };
    }

    public static function rolesYEstados(): array
    {
        $casos = [];

        foreach (['admin', 'mecanico', 'vendedor', 'gruero'] as $rol) {
            foreach (EstadoVehiculo::cases() as $estado) {
                $casos["$rol en {$estado->value}"] = [$rol, $estado];
            }
        }

        return $casos;
    }

    private function usuario(string $rol): User
    {
        return User::factory()->create()->assignRole($rol);
    }

    /* ----------------------------- COBERTURA ------------------------------ */

    #[Group('qa-cobertura')]
    #[DataProvider('rolesYEstados')]
    public function test_matriz_completa_transicionesPermitidas(string $rol, EstadoVehiculo $estado): void
    {
        $usuario = $this->usuario($rol);
        $auto = Vehicle::factory()->enEstado($estado)->create();

        $obtenidas = collect(app(ServicioEstadoVehiculo::class)->transicionesPermitidas($usuario, $auto))
            ->map->value->sort()->values()->all();

        $esperadas = collect(self::esperada($rol, $estado))->sort()->values()->all();

        $this->assertSame($esperadas, $obtenidas, "Rol {$rol} desde {$estado->value}");
    }

    #[Group('qa-cobertura')]
    #[DataProvider('rolesYEstados')]
    public function test_cambiar_acepta_solo_lo_permitido_y_rechaza_el_resto_sin_dejar_rastro(string $rol, EstadoVehiculo $estado): void
    {
        $usuario = $this->usuario($rol);
        $servicio = app(ServicioEstadoVehiculo::class);
        $permitidas = self::esperada($rol, $estado);

        foreach (EstadoVehiculo::cases() as $destino) {
            // Un auto nuevo por destino: así un cambio aceptado no contamina el siguiente.
            $auto = Vehicle::factory()->enEstado($estado)->create();

            if (in_array($destino->value, $permitidas, true)) {
                $servicio->cambiar($usuario, $auto, $destino, 'qa');
                $this->assertSame($destino, $auto->fresh()->estado);
                $this->assertDatabaseHas('vehicle_status_histories', [
                    'vehicle_id' => $auto->id, 'estado_anterior' => $estado->value,
                    'estado_nuevo' => $destino->value, 'user_id' => $usuario->id,
                ]);
                $this->assertDatabaseHas('audit_logs', [
                    'vehicle_id' => $auto->id, 'accion' => 'cambio_estado', 'user_id' => $usuario->id,
                ]);

                continue;
            }

            try {
                $servicio->cambiar($usuario, $auto, $destino);
                $this->fail("{$rol} no debería pasar {$estado->value} → {$destino->value}");
            } catch (ValidationException) {
                $this->assertSame($estado, $auto->fresh()->estado);
                $this->assertSame(0, $auto->historialEstados()->count(), 'Un rechazo no deja historial');
                $this->assertSame(0, $auto->auditoria()->count(), 'Un rechazo no deja auditoría');
            }
        }
    }

    /**
     * Los botones de la ficha (GestorEstado) tienen que coincidir con lo que el
     * servicio permite: cada destino permitido es un botón wire:click, salvo
     * Publicado que es un enlace al formulario de venta (data-lleva-a) y solo
     * si hay formulario de venta.
     */
    #[Group('qa-cobertura')]
    #[DataProvider('rolesYEstados')]
    public function test_los_botones_de_la_ficha_coinciden_con_la_matriz(string $rol, EstadoVehiculo $estado): void
    {
        $usuario = $this->usuario($rol);
        $auto = Vehicle::factory()->enEstado($estado)->create(['asignado_a' => $usuario->id]);

        if (! $auto->esVisiblePara($usuario)) {
            // Sin acceso a la ficha no hay botones que comparar: la ficha misma da 403.
            $this->actingAs($usuario)->get("/vehiculos/{$auto->id}")->assertForbidden();

            return;
        }

        $html = Livewire::actingAs($usuario)->test(GestorEstado::class, ['vehiculo' => $auto])->html();

        preg_match_all("/cambiarEstado\('([a-z_]+)'\)/", $html, $m);
        $botones = collect($m[1])->sort()->values()->all();
        $llevaAVenta = str_contains($html, 'data-lleva-a="formulario-venta"');

        $esperadas = self::esperada($rol, $estado);
        $esperadosBotones = collect($esperadas)->reject(fn ($v) => $v === 'publicado')->sort()->values()->all();

        $this->assertSame($esperadosBotones, $botones, "Botones de {$rol} en {$estado->value}");

        $hayFormularioVenta = in_array('publicado', $esperadas, true) && $auto->admiteRegistrarVenta($usuario);
        $this->assertSame($hayFormularioVenta, $llevaAVenta, 'El botón "Vendido" solo aparece si hay formulario de venta');
    }

    #[Group('qa-cobertura')]
    public function test_nadie_llega_a_en_cat_vendido_o_desguace_por_el_boton_de_estado(): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        foreach ([EstadoVehiculo::EnCat, EstadoVehiculo::Vendido, EstadoVehiculo::Desguace] as $destino) {
            Livewire::actingAs($admin)
                ->test(GestorEstado::class, ['vehiculo' => $auto])
                ->call('cambiarEstado', $destino->value)
                ->assertHasErrors('estado');
        }

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
    }

    /**
     * GestorEstado::cambiarEstado usa EstadoVehiculo::from(), que lanza ValueError
     * con un valor que no existe: un POST manipulado termina en error 500 en vez
     * de un rechazo controlado.
     */
    #[Group('qa-cobertura')]
    public function test_un_valor_de_estado_inventado_se_rechaza_sin_error_no_controlado(): void
    {
        $admin = $this->usuario('admin');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create();

        try {
            Livewire::actingAs($admin)
                ->test(GestorEstado::class, ['vehiculo' => $auto])
                ->call('cambiarEstado', 'inventado');
        } catch (\ValueError $e) {
            $this->fail('cambiarEstado("inventado") lanzó ValueError (500) en vez de un error de validación/404: '.$e->getMessage());
        }

        $this->assertSame(EstadoVehiculo::Listo, $auto->fresh()->estado);
    }

    #[Group('qa-cobertura')]
    public function test_el_vendedor_puede_devolver_publicado_a_listo_y_el_auto_vuelve_al_catalogo(): void
    {
        // Documenta el comportamiento actual (ver "Preguntas para el dueño"):
        // un auto que se ve "Vendido" (Publicado) puede volver a Listo y reaparece en el catálogo público.
        $vendedor = $this->usuario('vendedor');
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::Publicado)->create();

        $this->assertFalse(Vehicle::enCatalogo()->whereKey($auto->id)->exists());

        Livewire::actingAs($vendedor)
            ->test(GestorEstado::class, ['vehiculo' => $auto])
            ->call('cambiarEstado', 'listo')
            ->assertHasNoErrors();

        $this->assertTrue(Vehicle::enCatalogo()->whereKey($auto->id)->exists());
    }

    #[Group('qa-cobertura')]
    public function test_el_admin_puede_sacar_un_auto_de_en_cat_a_cualquier_estado_y_sus_catalizadores_se_quedan(): void
    {
        $admin = $this->usuario('admin');

        foreach ([EstadoVehiculo::Comprado, EstadoVehiculo::EnReparacion, EstadoVehiculo::Listo, EstadoVehiculo::Publicado] as $destino) {
            $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnCat)->create();
            $cat = CatalyticConverter::factory()->create(['vehicle_id' => $auto->id]);

            Livewire::actingAs($admin)
                ->test(GestorEstado::class, ['vehiculo' => $auto])
                ->call('cambiarEstado', $destino->value)
                ->assertHasNoErrors();

            $this->assertSame($destino, $auto->fresh()->estado);
            $this->assertDatabaseHas('catalytic_converters', ['id' => $cat->id]);
        }
    }

    #[Group('qa-cobertura')]
    public function test_un_auto_en_cat_es_invisible_para_mecanico_y_vendedor_y_su_ficha_da_403(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnCat)->create();

        foreach (['mecanico', 'vendedor'] as $rol) {
            $u = $this->usuario($rol);
            $this->assertFalse(Vehicle::visiblePara($u)->whereKey($auto->id)->exists());
            $this->actingAs($u)->get("/vehiculos/{$auto->id}")->assertForbidden();
        }
    }
}
