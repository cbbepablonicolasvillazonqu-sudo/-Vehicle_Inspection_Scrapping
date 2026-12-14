<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\AutosDeCatalogo;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): catálogo público sin sesión.
 *
 * Complementa CatalogoPublicoSeguridadTest: aquí solo va lo que esa clase no
 * cubre (snapshot de Livewire, XSS, valores extremos, abuso sin sesión).
 */
#[Group('qa')]
class SegCatalogoPublicoTest extends TestCase
{
    use AutosDeCatalogo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesYPermisosSeeder::class);
    }

    /** Todos los snapshots de Livewire (wire:snapshot) de una página, ya decodificados. */
    private function snapshots(string $html): array
    {
        preg_match_all('/wire:snapshot="([^"]*)"/', $html, $coincidencias);

        return array_map(
            fn (string $crudo) => json_decode(html_entity_decode($crudo, ENT_QUOTES), true),
            $coincidencias[1],
        );
    }

    /* ------------------------------------------------------------------ */
    /* Cobertura (pasan hoy)                                              */
    /* ------------------------------------------------------------------ */

    /**
     * El HTML ya se revisa en CatalogoPublicoSeguridadTest; esto mira el
     * snapshot de Livewire (lo que viaja de ida y vuelta al navegador) con más
     * datos internos: gruero asignado, catalizador, nombre original de las
     * fotos, ubicación, monto pagado al gruero y datos del comprador.
     */
    #[Group('qa-cobertura')]
    public function test_el_snapshot_de_livewire_no_lleva_datos_internos(): void
    {
        $gruero = User::factory()->create(['name' => 'Gruero-Secreto-Pedro'])->assignRole('gruero');

        $auto = $this->autoEnVenta([
            'vin' => 'VINSECRETO7654321',
            'precio_compra' => 1234.56,
            'monto_pagado' => 987.65,
            'precio_sugerido' => 8000,
            'notas' => 'Nota-interna-secreta',
            'ubicacion_origen_url' => 'https://maps.example.com/origen-secreto',
            'ubicacion_destino' => 'casa_hugo',
            'asignado_a' => $gruero->id,
        ]);
        $foto = $this->foto($auto, portada: true);
        $foto->update(['nombre_original' => 'nombre-original-secreto.jpg']);
        $auto->gastos()->create(['categoria' => 'piezas', 'descripcion' => 'Gasto-secreto', 'monto' => 321.09, 'fecha' => now()->format('Y-m-d')]);
        $auto->documentos()->create(['ruta' => 'vehiculos/1/documentos/x.pdf', 'nombre_original' => 'titulo-secreto.pdf']);
        $auto->venta()->create(['fecha_venta' => now()->format('Y-m-d'), 'precio_venta' => 7777.77, 'nombre_comprador' => 'Comprador-secreto', 'telefono_comprador' => '555-0199-secreto']);
        CatalyticConverter::factory()->create(['vehicle_id' => $auto->id, 'modelo' => 'CAT-SECRETO-99']);

        $privados = [
            'VINSECRETO7654321', '1,234.56', '1234.56', '987.65', 'Nota-interna-secreta', 'origen-secreto', 'casa_hugo',
            'Gruero-Secreto-Pedro', 'nombre-original-secreto', 'Gasto-secreto', '321.09', 'titulo-secreto', '7777.77',
            'Comprador-secreto', '555-0199-secreto', 'CAT-SECRETO-99',
        ];

        foreach (['/', "/autos/{$auto->id}"] as $pagina) {
            $html = $this->get($pagina)->assertOk()->getContent();
            $snapshots = $this->snapshots($html);

            $this->assertNotEmpty($snapshots, "{$pagina} debería tener al menos un componente Livewire");

            $json = json_encode($snapshots, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            foreach ($privados as $dato) {
                $this->assertStringNotContainsString($dato, $json, "El snapshot de {$pagina} lleva «{$dato}»");
            }

            // Ningún valor del snapshot es un modelo Eloquent (solo ids o filtros).
            $this->assertStringNotContainsString('"mdl"', $json, "El snapshot de {$pagina} serializa un modelo Eloquent");
        }

        // La ficha pública solo debe cargar el id (bloqueado), nada más.
        $datos = $this->snapshots($this->get("/autos/{$auto->id}")->getContent())[0]['data'];
        $this->assertSame(['vehiculoId'], array_keys($datos));
    }

    /**
     * Texto con HTML puesto por un usuario interno (marca, modelo) sale
     * escapado en la lista, la ficha, el título, las metaetiquetas y el
     * atributo x-data de la galería.
     */
    #[Group('qa-cobertura')]
    public function test_marca_y_modelo_con_html_salen_escapados_en_toda_la_pagina_publica(): void
    {
        $auto = $this->autoEnVenta(['marca' => '"><script>alert(1)</script>', 'modelo' => "M'<img src=x onerror=alert(2)>", 'precio_sugerido' => 5000]);
        $this->foto($auto, portada: true);

        foreach (['/', "/autos/{$auto->id}"] as $pagina) {
            $html = $this->get($pagina)->assertOk()->getContent();

            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, "XSS en {$pagina}");
            $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $html, "XSS en {$pagina}");
            $this->assertStringNotContainsString('"><script', $html, "XSS en atributo de {$pagina}");

            // Ninguna etiqueta <script> fuera de las del propio layout (livewire/vite/sw).
            preg_match_all('/<script\b[^>]*>(.*?)<\/script>/is', $html, $scripts);
            foreach ($scripts[1] as $cuerpo) {
                $this->assertStringNotContainsString('alert(', $cuerpo);
            }
        }

        // Metaetiquetas: el payload tiene que aparecer escapado.
        $ficha = $this->get("/autos/{$auto->id}")->getContent();
        $this->assertMatchesRegularExpression('/<meta property="og:title" content="[^"]*&quot;&gt;&lt;script&gt;/', $ficha);
        $this->assertMatchesRegularExpression('/<title>[^<]*&lt;script&gt;/', $ficha);
    }

    /** Lo que llega por la URL y se refleja (buscar, modelo) tampoco inyecta HTML. */
    #[Group('qa-cobertura')]
    public function test_los_filtros_de_la_url_se_reflejan_escapados(): void
    {
        $this->autoEnVenta();

        $consulta = http_build_query([
            'buscar' => '"><script>alert(1)</script>',
            'modelo' => '<img src=x onerror=alert(2)>',
        ]);

        $html = $this->get("/?{$consulta}")->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $html);
    }

    /** Enteros fuera de rango y cadenas raras en la ruta de fotos y en la paginación no dan 500. */
    #[Group('qa-cobertura')]
    public function test_valores_extremos_en_fotos_y_paginacion_no_dan_error_de_servidor(): void
    {
        $auto = $this->autoEnVenta(['precio_sugerido' => 5000]);
        $foto = $this->foto($auto);

        foreach (['/catalogo/fotos/99999999999999999999', '/catalogo/fotos/0', '/catalogo/fotos/-1', '/catalogo/fotos/1.5'] as $url) {
            $this->assertSame(404, $this->get($url)->getStatusCode(), $url);
        }

        // Parámetros de consulta raros en la foto: se ignoran, no rompen.
        foreach (['?tam[]=og', '?tam=%FF', '?tam=mini&tam=og', '?tam='.str_repeat('x', 5000)] as $consulta) {
            $this->assertSame(200, $this->get($foto->urlCatalogo().$consulta)->getStatusCode(), $consulta);
        }

        foreach (['?page=abc', '?page[]=1', '?page=99999999999999999999', '?page=1e30', '?page=-5', '?desde=1e999&hasta=1e999', '?desde=NAN', '?millas=1e999', '?anio_hasta=99999999999999999999', '?buscar=%FF%FE', '?orden[]=x'] as $consulta) {
            $this->assertSame(200, $this->get("/{$consulta}")->getStatusCode(), "/{$consulta}");
        }
    }

    /** ?tam=og no se salta la regla del catálogo: un auto fuera del catálogo da 404 también con ese parámetro. */
    #[Group('qa-cobertura')]
    public function test_tam_og_y_mini_respetan_la_regla_del_catalogo(): void
    {
        foreach ([EstadoVehiculo::EnCat, EstadoVehiculo::Publicado, EstadoVehiculo::Desguace] as $estado) {
            $foto = $this->foto(Vehicle::factory()->enEstado($estado)->create(), conMiniatura: true);

            foreach (['', '?tam=og', '?tam=mini'] as $consulta) {
                $this->assertSame(404, $this->get($foto->urlCatalogo().$consulta)->getStatusCode(), "{$estado->value}{$consulta}");
            }
        }
    }

    /** El catálogo se puede indexar: ninguna página pública lleva noindex. */
    #[Group('qa-cobertura')]
    public function test_el_catalogo_y_la_ficha_publica_no_piden_noindex(): void
    {
        $auto = $this->autoEnVenta();

        foreach (['/', "/autos/{$auto->id}"] as $pagina) {
            $respuesta = $this->get($pagina)->assertOk();

            $this->assertStringNotContainsStringIgnoringCase('noindex', $respuesta->getContent());
            $this->assertStringNotContainsStringIgnoringCase('noindex', (string) $respuesta->headers->get('X-Robots-Tag'));
        }
    }

    /* ------------------------------------------------------------------ */
    /* Bugs (fallan hoy)                                                  */
    /* ------------------------------------------------------------------ */

    /** SEG-06: un id de ficha fuera del rango de enteros da 500 sin sesión. */
    #[Group('qa-cobertura')]
    public function test_una_ficha_publica_con_un_id_gigante_da_404_y_no_500(): void
    {
        $respuesta = $this->get('/autos/99999999999999999999');

        $this->assertSame(
            404,
            $respuesta->getStatusCode(),
            'Esperado: 404 (el auto no existe), igual que /autos/0 o /catalogo/fotos/99999999999999999999. '
            .'Obtenido: '.$respuesta->getStatusCode().' (el id no cabe en el int de FichaPublica::mount).',
        );
    }

    /**
     * SEG-03: el buscador público arma una condición por palabra, sin tope de
     * palabras ni de largo. Por Livewire (POST sin límite práctico) una búsqueda
     * de miles de palabras genera una consulta enorme y mucho CPU, sin sesión.
     */
    #[Group('qa-cobertura')]
    public function test_la_busqueda_publica_tiene_un_tope_de_palabras(): void
    {
        $this->autoEnVenta(['marca' => 'Honda', 'modelo' => 'Civic']);

        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas) {
            $consultas[] = $consulta->sql;
        });

        Livewire::test(CatalogoPublico::class)->set('busqueda', str_repeat('a ', 3000));

        $likes = 0;
        foreach ($consultas as $sql) {
            $likes = max($likes, substr_count($sql, ' like ?'));
        }

        $this->assertLessThanOrEqual(
            100,
            $likes,
            "Esperado: un tope razonable de condiciones LIKE por búsqueda (unas decenas). Obtenido: {$likes} condiciones en una sola consulta pública.",
        );
    }

    /**
     * SEG-04: el límite de 240/min de las fotos públicas cuenta por IP, y la IP
     * sale de X-Forwarded-For porque trustProxies(at: '*'). Cambiando la
     * cabecera en cada petición el límite nunca se llena (cada foto con
     * ?tam=og se recodifica con GD: amplifica el CPU).
     */
    #[Group('qa-bug')]
    public function test_el_limite_de_fotos_publicas_no_se_evita_cambiando_x_forwarded_for(): void
    {
        $foto = $this->foto($this->autoEnVenta());

        $limitadas = 0;

        for ($i = 1; $i <= 260; $i++) {
            $codigo = $this->withHeaders(['X-Forwarded-For' => '10.9.'.intdiv($i, 250).'.'.($i % 250)])
                ->get($foto->urlCatalogo())
                ->getStatusCode();

            if ($codigo === 429) {
                $limitadas++;
            }
        }

        $this->assertGreaterThan(
            0,
            $limitadas,
            'Esperado: 429 pasadas las 240 peticiones/min desde el mismo cliente, aunque cambie X-Forwarded-For. Obtenido: ninguna fue limitada.',
        );
    }

    /**
     * SEG-01: laravel/framework 12.69.3 (<12.76) acepta valores que no son una
     * ruta en X-Forwarded-Prefix y los mete en asset(), route() y @vite. Con
     * trustProxies(at: '*') cualquiera puede mandar la cabecera.
     */
    #[Group('qa-cobertura')]
    public function test_x_forwarded_prefix_no_cambia_el_host_de_las_urls_de_la_pagina_publica(): void
    {
        $auto = $this->autoEnVenta();
        $this->foto($auto, portada: true);

        foreach (['/', "/autos/{$auto->id}"] as $pagina) {
            $html = $this->withHeaders(['X-Forwarded-Prefix' => '@evil.example'])->get($pagina)->getContent();

            $this->assertFalse(
                str_contains($html, 'evil.example'),
                "Esperado: ignorar un X-Forwarded-Prefix que no es una ruta. Obtenido: {$pagina} genera URLs hacia evil.example (og:image, manifest, scripts).",
            );
        }
    }
}
