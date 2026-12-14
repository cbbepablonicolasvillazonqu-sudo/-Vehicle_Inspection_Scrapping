<?php

namespace Tests\Feature;

use App\Enums\ColorVehiculo;
use App\Enums\EstadoVehiculo;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Livewire\Vehiculos\FormularioVehiculo;
use App\Models\Vehicle;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * Lo que pidió el cliente para mandar el catálogo por chat: color del auto,
 * filtros por modelo y color, botón de WhatsApp y vista previa del link.
 */
class CatalogoPublicoVentaTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    private const NUMERO = '+1 (571) 533-9619';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesYPermisosSeeder::class);
        config(['forte.whatsapp' => '']);
    }

    /* -------------------------------- Color ------------------------------- */

    public function test_el_formulario_guarda_el_color_y_lo_deja_vacio_si_no_se_elige(): void
    {
        $admin = $this->usuarioConRol('admin');

        $formulario = fn (string $vin, string $color) => Livewire::actingAs($admin)
            ->test(FormularioVehiculo::class)
            ->set('marca', 'Toyota')
            ->set('modelo', 'Corolla')
            ->set('anio', '2015')
            ->set('millas', '120000')
            ->set('vin', $vin)
            ->set('precio_compra', '2500')
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('ubicacion_destino', 'oficina_1_aldi')
            ->set('estado_titulo', 'clean')
            ->set('color', $color)
            ->call('guardar');

        $formulario('1HGBH41JXMN109186', 'rojo')->assertHasNoErrors();
        $formulario('2HGBH41JXMN109187', '')->assertHasNoErrors();
        $formulario('3HGBH41JXMN109188', 'fucsia')->assertHasErrors('color');

        $this->assertSame(ColorVehiculo::Rojo, Vehicle::where('vin', '1HGBH41JXMN109186')->value('color'));
        $this->assertNull(Vehicle::where('vin', '2HGBH41JXMN109187')->first()->color);
        $this->assertSame(2, Vehicle::count());
    }

    public function test_el_color_se_ve_en_la_tarjeta_y_en_la_ficha(): void
    {
        $auto = $this->autoEnVenta(['modelo' => 'Escape', 'millas' => 64250, 'color' => ColorVehiculo::Plata]);

        $this->get('/')->assertSee('Plata');

        $this->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertSeeInOrder(['Millas', '64,250', 'Color', 'Plata']);
    }

    public function test_un_auto_sin_color_muestra_un_guion_como_las_millas(): void
    {
        $auto = $this->autoEnVenta(['color' => null, 'millas' => 1000]);

        $this->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertSeeInOrder(['Millas', '1,000', 'Color', '—'])
            ->assertDontSee('rounded-full ring-1', false);
    }

    /* ----------------------- Filtros de modelo y color -------------------- */

    public function test_filtra_por_modelo_y_por_color_y_se_combinan(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla', 'color' => ColorVehiculo::Rojo]);
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla', 'color' => ColorVehiculo::Negro]);
        $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Civic', 'color' => ColorVehiculo::Rojo]);

        $ids = fn (array $filtros) => collect(
            tap(Livewire::test(CatalogoPublico::class), function ($c) use ($filtros) {
                foreach ($filtros as $propiedad => $valor) {
                    $c->set($propiedad, $valor);
                }
            })->viewData('vehiculos')->items()
        )->map(fn ($v) => "{$v->modelo}-{$v->color->value}")->sort()->values()->all();

        $this->assertSame(['Corolla-negro', 'Corolla-rojo'], $ids(['modelo' => 'Corolla']));
        $this->assertSame(['Civic-rojo', 'Corolla-rojo'], $ids(['color' => 'rojo']));
        $this->assertSame(['Corolla-rojo'], $ids(['modelo' => 'Corolla', 'color' => 'rojo']));
        $this->assertSame([], $ids(['modelo' => 'Civic', 'color' => 'negro']));
    }

    public function test_los_filtros_de_modelo_y_color_se_leen_de_la_url(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla', 'color' => ColorVehiculo::Rojo]);
        $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Civic', 'color' => ColorVehiculo::Azul]);

        Livewire::withQueryParams(['modelo' => 'Civic', 'color' => 'azul'])
            ->test(CatalogoPublico::class)
            ->assertSet('modelo', 'Civic')
            ->assertSet('color', 'azul')
            ->assertViewHas('vehiculos', fn ($pagina) => $pagina->total() === 1
                && $pagina->first()->modelo === 'Civic');
    }

    public function test_los_desplegables_solo_ofrecen_lo_que_hay_en_venta(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla', 'color' => ColorVehiculo::Rojo]);
        $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Civic', 'color' => null]);

        // En el taller: ni su modelo ni su color se ofrecen al público.
        Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create([
            'marca' => 'Ford', 'modelo' => 'Mustang', 'color' => ColorVehiculo::Amarillo,
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<option value="Corolla">Toyota Corolla</option>', $html);
        $this->assertStringContainsString('<option value="Civic">Honda Civic</option>', $html);
        $this->assertStringContainsString('<option value="rojo">', $html);
        $this->assertStringNotContainsString('Mustang', $html);
        $this->assertStringNotContainsString('value="amarillo"', $html);
    }

    public function test_un_modelo_de_un_enlace_viejo_queda_elegido_aunque_no_haya_autos(): void
    {
        $this->autoEnVenta(['marca' => 'Toyota', 'modelo' => 'Corolla']);

        $this->get('/?modelo=Prius')
            ->assertOk()
            ->assertSee('<option value="Prius">Prius</option>', false)
            ->assertSee('Ningún auto coincide con la búsqueda.');
    }

    public function test_un_modelo_muy_largo_en_la_url_se_recorta(): void
    {
        Livewire::withQueryParams(['modelo' => '  '.str_repeat('x', 500).'  '])
            ->test(CatalogoPublico::class)
            ->assertOk()
            ->assertSet('modelo', str_repeat('x', 60));
    }

    /* ------------------------------ WhatsApp ------------------------------ */

    public function test_sin_numero_cargado_no_hay_ningun_boton_de_whatsapp(): void
    {
        $auto = $this->autoEnVenta();

        $this->get('/')->assertOk()->assertDontSee('wa.me');
        $this->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertDontSee('wa.me')
            ->assertDontSee('Escribirme por WhatsApp');
    }

    public function test_con_numero_la_ficha_lleva_el_mensaje_con_auto_color_millas_precio_y_link(): void
    {
        config(['forte.whatsapp' => self::NUMERO]);
        $auto = $this->autoEnVenta([
            'anio' => 2019, 'marca' => 'Honda', 'modelo' => 'Civic', 'precio_sugerido' => 9500,
            'millas' => 50000, 'color' => ColorVehiculo::Negro,
        ]);

        $mensaje = 'Hola, me interesa este auto que vi en '.config('app.name').":\n"
            ."Auto: 2019 Honda Civic\n"
            ."Color: Negro\n"
            ."Millas: 50,000\n"
            .'Precio: $9,500.00'."\n"
            .route('catalogo.ficha', $auto);

        // El número del negocio, solo con dígitos, y el mensaje listo para enviar.
        $this->assertSame('https://wa.me/15715339619?text='.rawurlencode($mensaje), enlaceWhatsappAuto($auto));

        $this->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertSee('Escribirme por WhatsApp')
            ->assertSee('href="'.e(enlaceWhatsappAuto($auto)).'"', false);

        // La tarjeta del catálogo lleva el mismo enlace, y el encabezado uno
        // general sin auto.
        $this->get('/')
            ->assertSee('href="'.e(enlaceWhatsappAuto($auto)).'"', false)
            ->assertSee('href="'.e(enlaceWhatsapp()).'"', false);
    }

    public function test_lo_que_el_auto_no_tiene_cargado_no_aparece_en_el_mensaje(): void
    {
        config(['forte.whatsapp' => self::NUMERO]);
        $auto = $this->autoEnVenta([
            'anio' => 2017, 'marca' => 'Nissan', 'modelo' => 'Altima',
            'precio_sugerido' => null, 'millas' => null, 'color' => null,
        ]);

        $texto = rawurldecode(explode('?text=', enlaceWhatsappAuto($auto))[1]);

        $this->assertSame(
            'Hola, me interesa este auto que vi en '.config('app.name').":\nAuto: 2017 Nissan Altima\n".route('catalogo.ficha', $auto),
            $texto,
        );
    }

    public function test_el_mensaje_sale_en_ingles_si_la_pagina_esta_en_ingles(): void
    {
        config(['forte.whatsapp' => self::NUMERO]);
        $auto = $this->autoEnVenta([
            'anio' => 2019, 'marca' => 'Honda', 'modelo' => 'Civic', 'precio_sugerido' => 9500,
            'millas' => 50000, 'color' => ColorVehiculo::Negro,
        ]);

        $html = $this->withSession(['locale' => 'en'])
            ->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertSee('Message us on WhatsApp')
            ->getContent();

        $ingles = "Hi, I'm interested in this car I saw at ".config('app.name').":\nCar: 2019 Honda Civic\nColor: Black\nMileage: 50,000\nPrice: $9,500.00\n";

        $this->assertStringContainsString(e(rawurlencode($ingles)), $html);
    }

    /* --------------------- Vista previa al compartir ---------------------- */

    public function test_la_ficha_tiene_la_vista_previa_con_el_auto_y_su_foto_en_jpeg(): void
    {
        $auto = $this->autoEnVenta(['anio' => 2019, 'marca' => 'Honda', 'modelo' => 'Civic', 'precio_sugerido' => 9500, 'millas' => 50000]);
        $portada = $this->foto($auto, portada: true);

        $this->get(route('catalogo.ficha', $auto))
            ->assertOk()
            ->assertSee('<meta property="og:title" content="2019 Honda Civic · $9,500.00">', false)
            ->assertSee('<meta property="og:description" content="$9,500.00 · 50,000 millas', false)
            ->assertSee('<meta property="og:image" content="'.e(route('catalogo.foto', ['foto' => $portada, 'tam' => 'og'])).'">', false)
            ->assertSee('<meta property="og:url" content="'.route('catalogo.ficha', $auto).'">', false);
    }

    public function test_sin_fotos_la_vista_previa_usa_la_imagen_de_la_marca(): void
    {
        $auto = $this->autoEnVenta();

        $this->get(route('catalogo.ficha', $auto))
            ->assertSee('<meta property="og:image" content="'.asset('marca/logo-og.jpg').'">', false);

        $this->get('/')
            ->assertSee('<meta property="og:image" content="'.asset('marca/logo-og.jpg').'">', false)
            ->assertSee('<meta property="og:title" content="Autos en venta · '.e(config('app.name')).'">', false);
    }

    public function test_la_foto_de_la_vista_previa_sale_en_jpeg(): void
    {
        $auto = $this->autoEnVenta();
        $foto = $this->foto($auto, portada: true);

        // Una foto WebP de verdad (la del ayudante es texto).
        $imagen = imagecreatetruecolor(1600, 900);
        ob_start();
        imagewebp($imagen);
        Storage::disk('privado')->put($foto->ruta, ob_get_clean());

        $respuesta = $this->get(route('catalogo.foto', ['foto' => $foto, 'tam' => 'og']))->assertOk();

        $this->assertSame('image/jpeg', $respuesta->headers->get('Content-Type'));
        [$ancho, $alto] = getimagesizefromstring($respuesta->getContent());
        $this->assertSame([1200, 675], [$ancho, $alto]);
    }

    public function test_si_la_foto_no_se_puede_leer_va_la_original(): void
    {
        $auto = $this->autoEnVenta();
        $foto = $this->foto($auto, portada: true); // contenido "foto-grande", no es una imagen

        $this->get(route('catalogo.foto', ['foto' => $foto, 'tam' => 'og']))
            ->assertOk()
            ->assertStreamedContent('foto-grande');
    }

    public function test_la_vista_previa_jpeg_tampoco_sale_de_un_auto_fuera_del_catalogo(): void
    {
        $auto = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();
        $foto = $this->foto($auto, portada: true);

        $this->get(route('catalogo.foto', ['foto' => $foto, 'tam' => 'og']))->assertNotFound();
    }

    /* ------------------- Link público en la ficha interna ----------------- */

    public function test_la_ficha_interna_ofrece_copiar_el_link_solo_si_el_auto_esta_en_venta(): void
    {
        $admin = $this->usuarioConRol('admin');
        $enVenta = $this->autoEnVenta();
        $enTaller = Vehicle::factory()->enEstado(EstadoVehiculo::EnReparacion)->create();

        $this->actingAs($admin)->get(route('vehiculos.ficha', $enVenta))
            ->assertOk()
            ->assertSee('Link público del catálogo')
            ->assertSee(route('catalogo.ficha', $enVenta));

        $this->actingAs($admin)->get(route('vehiculos.ficha', $enTaller))
            ->assertOk()
            ->assertDontSee('Link público del catálogo');
    }
}
