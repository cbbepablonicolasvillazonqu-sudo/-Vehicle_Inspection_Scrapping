<?php

namespace Tests\Feature;

use App\Livewire\Vehiculos\FichaVehiculo;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * Lo que ve el visitante en el catálogo y en la ficha pública: tarjetas,
 * precios, millas, galería, mensajes, títulos e idioma.
 *
 * El aspecto visual (colores, tamaños, cómo se acomoda en el celular) no se
 * puede verificar desde acá; estas pruebas cuidan que cada pieza esté y diga
 * lo que tiene que decir.
 */
class CatalogoPublicoDisenoTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
    }

    /* ------------------------------ Tarjetas ------------------------------ */

    public function test_la_tarjeta_muestra_nombre_precio_y_millas_y_enlaza_a_la_ficha(): void
    {
        $auto = $this->autoEnVenta([
            'anio' => 2019, 'marca' => 'Honda', 'modelo' => 'Civic', 'millas' => 18500, 'precio_sugerido' => 11200,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('2019 Honda Civic')
            ->assertSee('$11,200.00')
            ->assertSee('18,500 millas')
            ->assertSee('href="'.route('catalogo.ficha', $auto->id).'"', false);
    }

    public function test_sin_precio_dice_consultar_precio_y_sin_millas_lo_avisa(): void
    {
        $auto = $this->autoEnVenta(['precio_sugerido' => null, 'millas' => null]);

        $this->get('/')
            ->assertSee('Consultar precio')
            ->assertSee('Millas no disponibles');

        $this->get("/autos/{$auto->id}")
            ->assertSee('Consultar precio');
    }

    public function test_la_tarjeta_usa_la_portada_y_sin_fotos_un_marcador(): void
    {
        $conFotos = $this->autoEnVenta(['modelo' => 'ConFotos']);
        $this->foto($conFotos);
        $portada = $this->foto($conFotos, portada: true, conMiniatura: true);

        $sinFotos = $this->autoEnVenta(['modelo' => 'SinFotos']);

        $html = $this->get('/')->assertOk()->getContent();

        // La portada, en versión chica y con carga diferida.
        $this->assertStringContainsString('src="'.e($portada->urlMiniaturaCatalogo()).'"', $html);
        $this->assertStringContainsString('alt="'.e($conFotos->nombreCompleto()).'"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);

        // El auto sin fotos no tiene imagen: lleva el marcador.
        $this->assertStringNotContainsString('alt="'.e($sinFotos->nombreCompleto()).'"', $html);
    }

    public function test_cuenta_los_autos_en_singular_y_en_plural(): void
    {
        $this->autoEnVenta();
        $this->get('/')->assertSee('1 auto disponible')->assertDontSee('1 autos disponibles');

        $this->autoEnVenta();
        $this->autoEnVenta();
        $this->get('/')->assertSee('3 autos disponibles');
    }

    /* ------------------------------ Mensajes ------------------------------ */

    public function test_sin_autos_en_venta_lo_dice_y_no_ofrece_limpiar_filtros(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('No hay autos disponibles por ahora.')
            ->assertSee('0 autos disponibles')
            ->assertDontSee('Limpiar filtros');
    }

    public function test_si_un_filtro_no_encuentra_nada_lo_dice_y_ofrece_limpiar(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota']);

        $this->get('/?buscar=mazda')
            ->assertSee('Ningún auto coincide con la búsqueda.')
            ->assertDontSee('No hay autos disponibles por ahora.')
            ->assertSee('Limpiar filtros');
    }

    public function test_la_barra_tiene_todos_los_filtros_y_el_orden(): void
    {
        $this->autoEnVenta(['anio' => 2018]);

        $respuesta = $this->get('/')->assertOk();

        foreach (['busqueda', 'modelo', 'color', 'precioMin', 'precioMax', 'anioDesde', 'anioHasta', 'millasMax', 'orden'] as $propiedad) {
            $respuesta->assertSee('="'.$propiedad.'"', false);
        }

        $respuesta->assertSeeInOrder([
            'Buscar marca, modelo o año…',
            'Más recientes', 'Precio: menor a mayor', 'Precio: mayor a menor', 'Menos millas',
            'Todos los modelos',
            'Todos los colores',
            'Cualquier millaje', 'Hasta 25,000 millas', 'Hasta 200,000 millas',
            'Precio desde', 'Precio hasta',
            'Año desde', 'Desde 2018',
            'Año hasta', 'Hasta 2018',
        ]);
    }

    /* ------------------------------- Ficha -------------------------------- */

    public function test_la_ficha_muestra_los_datos_del_auto(): void
    {
        $auto = $this->autoEnVenta([
            'anio' => 2020, 'marca' => 'Ford', 'modelo' => 'Escape', 'millas' => 64250, 'precio_sugerido' => 9900,
        ]);

        $this->get("/autos/{$auto->id}")
            ->assertOk()
            ->assertSee('2020 Ford Escape')
            ->assertSee('$9,900.00')
            ->assertSeeInOrder(['Año', '2020', 'Marca', 'Ford', 'Modelo', 'Escape', 'Millas', '64,250']);
    }

    public function test_la_galeria_empieza_por_la_portada_y_tiene_flechas_y_miniaturas(): void
    {
        $auto = $this->autoEnVenta();
        $this->foto($auto);
        $this->foto($auto);
        $portada = $this->foto($auto, portada: true);

        $html = $this->get("/autos/{$auto->id}")->assertOk()->getContent();

        $this->assertStringContainsString('src="'.e($portada->urlCatalogo()).'"', $html);
        $this->assertSame(3, substr_count($html, 'aria-label="Ver foto '));
        $this->assertStringContainsString('Foto anterior', $html);
        $this->assertStringContainsString('Foto siguiente', $html);
    }

    public function test_con_una_sola_foto_no_hay_flechas_ni_miniaturas(): void
    {
        $auto = $this->autoEnVenta();
        $this->foto($auto);

        $this->get("/autos/{$auto->id}")
            ->assertOk()
            ->assertDontSee('Foto anterior')
            ->assertDontSee('Ver foto 1');
    }

    public function test_la_ficha_sin_fotos_muestra_el_marcador(): void
    {
        $auto = $this->autoEnVenta();

        $html = $this->get("/autos/{$auto->id}")->assertOk()->getContent();

        $this->assertStringNotContainsString('/catalogo/fotos/', $html);
        $this->assertStringNotContainsString('alt="'.e($auto->nombreCompleto()).'"', $html);
    }

    public function test_la_ficha_tiene_enlace_para_volver_al_catalogo(): void
    {
        $auto = $this->autoEnVenta();

        $this->get("/autos/{$auto->id}")
            ->assertSee('Volver al catálogo')
            ->assertSee('href="'.route('catalogo').'"', false);
    }

    /* ----------------------- Títulos y estructura ------------------------- */

    public function test_cada_pagina_tiene_su_titulo(): void
    {
        $auto = $this->autoEnVenta(['anio' => 2019, 'marca' => 'Honda', 'modelo' => 'Civic']);
        $sitio = config('app.name');

        $this->get('/')->assertSee("<title>Autos en venta · {$sitio}</title>", false);
        $this->get("/autos/{$auto->id}")->assertSee("<title>2019 Honda Civic · {$sitio}</title>", false);
    }

    public function test_las_paginas_estan_listas_para_celular_y_buscadores(): void
    {
        $auto = $this->autoEnVenta();

        foreach (['/', "/autos/{$auto->id}"] as $pagina) {
            $this->get($pagina)
                ->assertSee('name="viewport"', false)
                ->assertSee('name="description"', false)
                ->assertSee('manifest.webmanifest')
                ->assertSee('sw.js')
                ->assertSee(config('app.name'))
                ->assertDontSee('Forte Towing');
        }
    }

    /* -------------------------------- Idioma ------------------------------ */

    public function test_en_ingles_el_catalogo_y_la_ficha_no_mezclan_idiomas(): void
    {
        $auto = $this->autoEnVenta(['precio_sugerido' => null, 'millas' => 30000, 'anio' => 2018]);

        $this->from('/')->get('/idioma/en')->assertRedirect('/');

        $this->get('/')
            ->assertOk()
            ->assertSee(['Cars for sale', 'Log in', 'Call for price', '30,000 miles', 'Price from', 'Year from', 'Any mileage', 'Newest', '1 car available'])
            ->assertDontSee(['Autos en venta', 'Iniciar sesión', 'Consultar precio', 'Precio desde', 'Año desde', 'Cualquier millaje', 'Más recientes']);

        $this->get("/autos/{$auto->id}")
            ->assertOk()
            ->assertSee(['Back to catalog', 'Call for price', 'Year', 'Make', 'Model', 'Miles'])
            ->assertDontSee(['Volver al catálogo', 'Consultar precio', 'Marca', 'Modelo']);
    }

    public function test_todas_las_frases_de_la_interfaz_estan_traducidas(): void
    {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('scripts/verificar-traducciones.php')), $salida, $codigo);

        $this->assertSame(0, $codigo, implode(PHP_EOL, $salida));
    }

    /* ----------------------- Del panel al catálogo ------------------------ */

    public function test_el_precio_que_fija_el_admin_en_el_panel_es_el_que_ve_el_publico(): void
    {
        $auto = $this->autoEnVenta(['precio_sugerido' => null]);
        $admin = $this->usuarioConRol('admin');

        $this->actingAs($admin)
            ->get("/vehiculos/{$auto->id}")
            ->assertSee('Precio de venta en el catálogo (USD)')
            ->assertSee('Es el precio que ve el público en el catálogo');

        $this->fijarPrecioComoAdmin($admin, $auto, '6500');

        $this->get('/')->assertSee('$6,500.00')->assertDontSee('Consultar precio')->assertSee('Iniciar sesión');
        $this->get("/autos/{$auto->id}")->assertSee('$6,500.00');

        // Si lo borra, vuelve a "Consultar precio".
        $this->fijarPrecioComoAdmin($admin, $auto, '');

        $this->get('/')->assertSee('Consultar precio')->assertDontSee('$6,500.00');
    }

    /** Guarda el precio desde la ficha del panel y cierra la sesión, para mirar como visitante. */
    private function fijarPrecioComoAdmin($admin, $auto, string $precio): void
    {
        Livewire::actingAs($admin)
            ->test(FichaVehiculo::class, ['vehiculo' => $auto->fresh()])
            ->set('precioSugerido', $precio)
            ->call('guardarPrecioSugerido')
            ->assertHasNoErrors();

        auth()->logout();
    }
}
