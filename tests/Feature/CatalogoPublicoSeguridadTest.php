<?php

namespace Tests\Feature;

use App\Enums\EstadoVehiculo;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Livewire\Catalogo\FichaPublica;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * Catálogo público: qué se puede ver sin sesión y qué no.
 *
 * Es la única parte del sistema abierta a internet. Lo que se prueba acá:
 * que solo salgan los autos en venta, que ningún dato interno (precio de
 * compra, VIN, notas, venta, gastos) llegue a la página, que las fotos
 * públicas no abran ninguna otra foto, y que la URL no se pueda manipular.
 */
class CatalogoPublicoSeguridadTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
    }

    /* ------------------------- Qué autos se ven -------------------------- */

    public function test_el_catalogo_y_la_ficha_se_ven_sin_sesion(): void
    {
        $auto = $this->autoEnVenta();

        $this->get('/')->assertOk()->assertSee($auto->nombreCompleto());
        $this->get("/autos/{$auto->id}")->assertOk()->assertSee($auto->nombreCompleto());
        $this->assertGuest();
    }

    public function test_solo_aparecen_los_autos_listos_para_la_venta(): void
    {
        foreach (EstadoVehiculo::cases() as $estado) {
            Vehicle::factory()->enEstado($estado)->create(['modelo' => "Modelo-{$estado->value}"]);
        }

        $this->autoEnVenta(['modelo' => 'Modelo-borrado'])->delete();

        $respuesta = $this->get('/')->assertOk()->assertSee('Modelo-listo');

        foreach (EstadoVehiculo::cases() as $estado) {
            if ($estado !== EstadoVehiculo::Listo) {
                $respuesta->assertDontSee("Modelo-{$estado->value}");
            }
        }

        $respuesta->assertDontSee('Modelo-borrado');
    }

    public function test_la_ficha_de_un_auto_que_no_esta_en_venta_da_404(): void
    {
        foreach (EstadoVehiculo::cases() as $estado) {
            if ($estado === EstadoVehiculo::Listo) {
                continue;
            }

            $auto = Vehicle::factory()->enEstado($estado)->create();

            $this->assertSame(
                404,
                $this->get("/autos/{$auto->id}")->getStatusCode(),
                "La ficha pública de un auto en estado {$estado->value} no debería abrirse",
            );
        }

        $borrado = $this->autoEnVenta();
        $borrado->delete();

        $this->get("/autos/{$borrado->id}")->assertNotFound();
        $this->get('/autos/999999')->assertNotFound();
        $this->get('/autos/abc')->assertNotFound();
    }

    public function test_un_auto_que_se_vende_sale_del_catalogo_en_el_momento(): void
    {
        $auto = $this->autoEnVenta(['modelo' => 'Modelo-unico']);
        $ficha = Livewire::test(FichaPublica::class, ['vehiculo' => $auto->id])->assertOk();

        $this->get('/')->assertSee('Modelo-unico');

        $auto->forceFill(['estado' => EstadoVehiculo::Vendido])->save();

        $this->get('/')->assertDontSee('Modelo-unico');
        $this->get("/autos/{$auto->id}")->assertNotFound();

        // Una ficha que ya estaba abierta tampoco sigue mostrándolo: en una
        // petición real esto es un 404; en la prueba llega como excepción.
        $this->expectException(ModelNotFoundException::class);
        $ficha->call('$refresh');
    }

    /* ------------------------- Datos que no salen ------------------------- */

    /**
     * El catálogo es igual para todos: ni el visitante ni el personal con
     * sesión (aunque sea admin) ven ahí datos internos.
     */
    public function test_ningun_dato_interno_llega_a_las_paginas_publicas(): void
    {
        $auto = $this->autoEnVenta([
            'vin' => 'VINSECRETO1234567',
            'precio_compra' => 1234.56,
            'precio_sugerido' => 8000,
            'notas' => 'Nota-interna-secreta',
            'ubicacion_origen_url' => 'https://maps.example.com/origen-secreto',
        ]);

        $auto->gastos()->create([
            'categoria' => 'piezas', 'descripcion' => 'Gasto-secreto', 'monto' => 321.09, 'fecha' => now()->format('Y-m-d'),
        ]);

        $auto->venta()->create([
            'fecha_venta' => now()->format('Y-m-d'),
            'precio_venta' => 7777.77,
            'nombre_comprador' => 'Comprador-secreto',
            'metodo_pago' => 'zelle',
        ]);

        $privados = [
            'VINSECRETO1234567', '1,234.56', '1234.56', 'Nota-interna-secreta', 'origen-secreto',
            'Gasto-secreto', '321.09', '7,777.77', '7777.77', 'Comprador-secreto',
        ];

        $visitantes = [
            'visitante' => null,
            'admin' => $this->usuarioConRol('admin'),
            'vendedor' => $this->usuarioConRol('vendedor'),
        ];

        foreach ($visitantes as $quien => $usuario) {
            if ($usuario) {
                $this->actingAs($usuario);
            }

            foreach (['/', "/autos/{$auto->id}"] as $pagina) {
                $html = $this->get($pagina)->assertOk()->assertSee('$8,000.00')->getContent();

                foreach ($privados as $dato) {
                    $this->assertStringNotContainsString($dato, $html, "{$quien} ve «{$dato}» en {$pagina}");
                }
            }
        }
    }

    /**
     * El VIN no se muestra, pero si se pudiera buscar, probando pedazos se lo
     * podría adivinar mirando si el auto aparece o no.
     */
    public function test_la_busqueda_publica_no_encuentra_autos_por_vin(): void
    {
        $auto = $this->autoEnVenta(['vin' => '1HGCM82633A004352', 'marca' => 'Honda', 'modelo' => 'Accord']);

        // Se mira el enlace de la tarjeta: "Honda Accord" sale igual en el
        // desplegable de modelos, que lista todo el catálogo.
        $tarjeta = 'href="'.route('catalogo.ficha', $auto).'"';

        foreach (['1HGCM82633A004352', 'CM826', '004352'] as $pedazo) {
            $this->get('/?buscar='.$pedazo)->assertOk()->assertDontSee($tarjeta, false);

            Livewire::test(CatalogoPublico::class)
                ->set('busqueda', $pedazo)
                ->assertViewHas('vehiculos', fn ($vehiculos) => $vehiculos->isEmpty());
        }

        $this->get('/?buscar=honda')->assertSee($tarjeta, false);
    }

    public function test_un_comodin_en_la_busqueda_no_trae_todo_el_catalogo(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota']);

        foreach (['%', '_', '%%'] as $comodin) {
            $this->get('/?buscar='.urlencode($comodin))
                ->assertOk()
                ->assertSee('Ningún auto coincide con la búsqueda.');
        }
    }

    /* -------------------------------- Fotos ------------------------------- */

    public function test_las_fotos_de_la_galeria_de_un_auto_en_venta_se_ven_sin_sesion(): void
    {
        $foto = $this->foto($this->autoEnVenta(), conMiniatura: true);

        $this->assertStringStartsWith('/catalogo/fotos/', $foto->urlCatalogo());

        $grande = $this->get($foto->urlCatalogo())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame('foto-grande', $grande->baseResponse->getFile()->getContent());

        $chica = $this->get($foto->urlMiniaturaCatalogo())->assertOk();
        $this->assertSame('foto-chica', $chica->baseResponse->getFile()->getContent());
    }

    public function test_ninguna_otra_foto_se_entrega_por_la_ruta_publica(): void
    {
        $fotos = ['un gasto de un auto en venta' => $this->foto($this->autoEnVenta(), deGasto: true)];

        foreach (EstadoVehiculo::cases() as $estado) {
            if ($estado !== EstadoVehiculo::Listo) {
                $fotos["un auto en estado {$estado->value}"] = $this->foto(Vehicle::factory()->enEstado($estado)->create());
            }
        }

        $borrado = $this->autoEnVenta();
        $fotos['un auto borrado'] = $this->foto($borrado);
        $borrado->delete();

        foreach ($fotos as $caso => $foto) {
            $this->assertSame(
                404,
                $this->get($foto->urlCatalogo())->getStatusCode(),
                "La foto de {$caso} no debería ser pública",
            );
        }

        $this->get('/catalogo/fotos/999999')->assertNotFound();
        $this->get('/catalogo/fotos/abc')->assertNotFound();
    }

    public function test_la_ruta_privada_de_fotos_sigue_pidiendo_sesion(): void
    {
        $foto = $this->foto($this->autoEnVenta());

        $this->get($foto->url())->assertRedirect(route('login'));
    }

    public function test_las_paginas_publicas_solo_enlazan_las_fotos_publicas_de_la_galeria(): void
    {
        $auto = $this->autoEnVenta();
        $galeria = $this->foto($auto, portada: true);
        $otra = $this->foto($auto);
        $deGasto = $this->foto($auto, deGasto: true);

        $lista = $this->get('/')->assertOk()->getContent();
        $ficha = $this->get("/autos/{$auto->id}")->assertOk()->getContent();

        $this->assertTrue($this->enlazaFoto($lista, $galeria), 'La tarjeta debería mostrar la portada');
        $this->assertTrue($this->enlazaFoto($ficha, $galeria));
        $this->assertTrue($this->enlazaFoto($ficha, $otra), 'La galería debería tener todas las fotos del auto');

        foreach (['lista' => $lista, 'ficha' => $ficha] as $pagina => $html) {
            $this->assertFalse($this->enlazaFoto($html, $deGasto), "La {$pagina} enlaza una foto de un gasto");
            $this->assertStringNotContainsString('/archivos/', $html, "La {$pagina} enlaza la ruta privada");
        }
    }

    public function test_la_ruta_de_fotos_publicas_tiene_limite_de_peticiones(): void
    {
        $middleware = Route::getRoutes()->getByName('catalogo.foto')->gatherMiddleware();

        $this->assertContains('throttle:240,1', $middleware);
        $this->assertNotContains('auth', $middleware);
    }

    public function test_el_service_worker_no_guarda_las_fotos_del_catalogo(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("url.pathname.startsWith('/catalogo/fotos/')", $sw);
    }

    /* ------------------------ Manipular la petición ----------------------- */

    public function test_la_ficha_publica_no_deja_cambiar_de_auto_desde_el_navegador(): void
    {
        $enVenta = $this->autoEnVenta();
        $enTaller = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(FichaPublica::class, ['vehiculo' => $enVenta->id])
            ->set('vehiculoId', $enTaller->id);
    }

    public function test_valores_raros_en_la_url_se_ignoran(): void
    {
        $this->autoEnVenta(['precio_sugerido' => 5000, 'millas' => 40000, 'anio' => 2018]);

        Livewire::withQueryParams([
            'orden' => 'id; drop table vehicles',
            'desde' => '1 or 1=1',
            'hasta' => '-5',
            'millas' => '12345',
            'anio_desde' => '1500',
            'anio_hasta' => 'abc',
            'color' => 'fucsia',
        ])
            ->test(CatalogoPublico::class)
            ->assertSet('orden', 'recientes')
            ->assertSet('color', '')
            ->assertSet('millasMax', '')
            ->assertSet('anioDesde', '')
            ->assertSet('anioHasta', '')
            ->assertViewHas('vehiculos', fn ($pagina) => $pagina->total() === 1);

        $this->assertSame(1, Vehicle::count());
    }

    /**
     * Livewire copia la URL tal cual en las propiedades: "?buscar[]=x" mandaba
     * un arreglo donde se esperaba texto y la página daba error 500.
     */
    public function test_arreglos_en_la_url_no_rompen_la_pagina(): void
    {
        $this->autoEnVenta(['modelo' => 'Modelo-visible']);

        foreach (['buscar', 'orden', 'desde', 'hasta', 'millas', 'anio_desde', 'anio_hasta', 'modelo', 'color'] as $parametro) {
            $this->get("/?{$parametro}[]=x&{$parametro}[]=y")
                ->assertOk()
                ->assertSee('Modelo-visible');
        }

        $this->get('/?buscar[a][b]=c')->assertOk();
    }

    public function test_arreglos_enviados_por_livewire_no_rompen_la_pagina(): void
    {
        $this->autoEnVenta(['modelo' => 'Modelo-visible']);

        $componente = Livewire::test(CatalogoPublico::class);

        foreach (['busqueda', 'orden', 'precioMin', 'precioMax', 'millasMax', 'anioDesde', 'anioHasta', 'modelo', 'color'] as $propiedad) {
            $componente->set($propiedad, ['x', 'y'])
                ->assertOk()
                ->assertSee('Modelo-visible');
        }

        $componente->assertSet('busqueda', '')->assertSet('orden', 'recientes');
    }

    /* ------------------------------ Cabeceras ----------------------------- */

    public function test_las_paginas_publicas_llevan_las_cabeceras_de_seguridad(): void
    {
        $auto = $this->autoEnVenta();
        $foto = $this->foto($auto);

        foreach (['/', "/autos/{$auto->id}", $foto->urlCatalogo()] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    /* --------------------------- Entrar y salir --------------------------- */

    public function test_el_visitante_ve_el_boton_de_iniciar_sesion(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('Iniciar sesión')
            ->assertDontSee('Ir al panel');
    }

    public function test_cada_rol_con_sesion_ve_ir_al_panel(): void
    {
        foreach (['admin', 'vendedor', 'mecanico', 'gruero'] as $rol) {
            $this->actingAs($this->usuarioConRol($rol))
                ->get('/')
                ->assertOk()
                ->assertSee('href="'.route('dashboard').'"', false)
                ->assertSee('Ir al panel')
                ->assertDontSee('Iniciar sesión');
        }
    }

    public function test_al_iniciar_sesion_se_llega_al_panel(): void
    {
        $usuario = $this->usuarioConRol('vendedor');

        $this->post('/login', ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_al_cerrar_sesion_se_vuelve_al_catalogo(): void
    {
        $this->actingAs($this->usuarioConRol('admin'))
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->get('/')->assertOk()->assertSee('Iniciar sesión');
    }

    public function test_el_panel_sigue_cerrado_para_el_visitante(): void
    {
        $auto = $this->autoEnVenta();

        foreach (['/panel', '/vehiculos', "/vehiculos/{$auto->id}"] as $ruta) {
            $this->get($ruta)->assertRedirect('/login');
        }
    }
}
