<?php

namespace Tests\Feature\QA;

use App\Enums\EstadoVehiculo;
use App\Models\User;
use App\Models\Vehicle;
use Composer\InstalledVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): configuración, cabeceras, dependencias y los
 * puntos abiertos del informe de octubre (INFORME-RIESGOS-PARA-CLAUDE.md).
 */
#[Group('qa')]
class SegConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesYPermisosSeeder::class);
    }

    private function leer(string $ruta): string
    {
        return (string) file_get_contents(base_path($ruta));
    }

    /* ------------------------------------------------------------------ */
    /* Cobertura (pasan hoy)                                              */
    /* ------------------------------------------------------------------ */

    /** La plantilla de producción no deja nada peligroso encendido. */
    #[Group('qa-cobertura')]
    public function test_la_plantilla_de_produccion_deja_lo_peligroso_apagado(): void
    {
        $env = $this->leer('.env.production.example');

        foreach (['APP_DEBUG=false', 'APP_ENV=production', 'SESSION_SECURE_COOKIE=true', 'SEED_DEMO_DATA=false', 'RESET_PASSWORD_HABILITADO=false'] as $linea) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($linea, '/').'\s*$/m', $env, "Falta {$linea} en .env.production.example");
        }

        $this->assertMatchesRegularExpression('/^HOSTS_CONFIABLES=\S+/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^APP_KEY=base64:/m', $env, 'La plantilla no debe traer una APP_KEY real');
    }

    /** El service worker no guarda archivos de usuarios ni HTML con sesión. */
    #[Group('qa-cobertura')]
    public function test_el_service_worker_no_guarda_html_ni_archivos_de_usuarios(): void
    {
        $sw = $this->leer('public/sw.js');

        // Las rutas privadas y las de fotos públicas salen antes que cualquier regla de caché.
        $posicionExclusion = strpos($sw, "url.pathname.startsWith('/archivos/')");
        $posicionAssets = strpos($sw, '// Assets estáticos: caché primero');

        $this->assertNotFalse($posicionExclusion);
        $this->assertNotFalse($posicionAssets);
        $this->assertLessThan($posicionAssets, $posicionExclusion);

        foreach (["'/storage/'", "'/catalogo/fotos/'", "'/livewire'"] as $ruta) {
            $this->assertStringContainsString($ruta, $sw);
        }

        // La rama de navegación (HTML) no escribe en la caché.
        $navegacion = substr($sw, strpos($sw, "peticion.mode === 'navigate'"), 400);
        $this->assertStringNotContainsString('cache.put', $navegacion);
    }

    /** Ninguna vista imprime sin escapar datos de la base: solo el SVG fijo de los íconos. */
    #[Group('qa-cobertura')]
    public function test_las_vistas_no_usan_html_sin_escapar_con_datos_de_usuarios(): void
    {
        $permitidos = ['components/icono.blade.php'];
        $encontrados = [];

        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterador as $archivo) {
            if (! $archivo->isFile() || ! str_ends_with($archivo->getFilename(), '.blade.php')) {
                continue;
            }

            $relativo = str_replace('\\', '/', substr($archivo->getPathname(), strlen(resource_path('views')) + 1));
            $contenido = file_get_contents($archivo->getPathname());

            if (in_array($relativo, $permitidos, true)) {
                continue;
            }

            // {!! !!} solo con frases fijas de traducción (sin variables); nada de x-html ni innerHTML.
            $conVariable = preg_match_all('/\{!!(.*?)!!\}/s', $contenido, $bloques) && collect($bloques[1])->contains(fn ($b) => str_contains($b, '$'));

            if ($conVariable || preg_match('/x-html|innerHTML|v-html|wire:html/', $contenido)) {
                $encontrados[] = $relativo;
            }
        }

        $this->assertSame([], $encontrados, 'Vistas con HTML sin escapar: '.implode(', ', $encontrados));
    }

    /** El enlace public/storage no expone nada: lo que suben los usuarios va al disco privado. */
    #[Group('qa-cobertura')]
    public function test_public_storage_no_expone_archivos_de_usuarios(): void
    {
        $carpeta = storage_path('app/public');

        if (! is_dir($carpeta)) {
            $this->markTestSkipped('No existe storage/app/public');
        }

        $archivos = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($carpeta, \FilesystemIterator::SKIP_DOTS)) as $archivo) {
            if ($archivo->isFile() && $archivo->getFilename() !== '.gitignore') {
                $archivos[] = $archivo->getPathname();
            }
        }

        $this->assertSame([], $archivos, 'Hay archivos en storage/app/public (servido en /storage): '.implode(', ', $archivos));
        $this->assertSame('privado', \App\Services\ServicioArchivos::DISCO);
    }

    /** Las páginas con sesión y las de archivos llevan las cabeceras básicas. */
    #[Group('qa-cobertura')]
    public function test_las_paginas_autenticadas_llevan_cabeceras_de_seguridad_y_no_se_cachean_en_publico(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $auto = Vehicle::factory()->create();

        foreach (['/panel', '/vehiculos', "/vehiculos/{$auto->id}", '/usuarios'] as $ruta) {
            $respuesta = $this->actingAs($admin)->get($ruta)->assertOk();

            $this->assertSame('nosniff', $respuesta->headers->get('X-Content-Type-Options'), $ruta);
            $this->assertSame('SAMEORIGIN', $respuesta->headers->get('X-Frame-Options'), $ruta);
            $this->assertNotEmpty($respuesta->headers->get('Referrer-Policy'), $ruta);
            $this->assertStringNotContainsString('public', (string) $respuesta->headers->get('Cache-Control'), $ruta);
        }
    }

    /** Los componentes públicos no exponen métodos de escritura: solo filtros. */
    #[Group('qa-cobertura')]
    public function test_los_componentes_publicos_no_tienen_acciones_de_escritura(): void
    {
        foreach ([\App\Livewire\Catalogo\CatalogoPublico::class, \App\Livewire\Catalogo\FichaPublica::class] as $clase) {
            $fuente = file_get_contents((new \ReflectionClass($clase))->getFileName());

            $this->assertDoesNotMatchRegularExpression('/->(save|create|update|delete|forceFill|insert|increment)\s*\(/', $fuente, $clase);
            $this->assertStringNotContainsString('auth()', $fuente, "{$clase} no debería depender de la sesión");
        }
    }

    /* ------------------------------------------------------------------ */
    /* Bugs (fallan hoy)                                                  */
    /* ------------------------------------------------------------------ */

    /** SEG-05 (informe de octubre, punto 6): la plantilla de producción deja la sesión sin cifrar. */
    #[Group('qa-cobertura')]
    public function test_la_plantilla_de_produccion_cifra_la_sesion(): void
    {
        $this->assertSame(
            1,
            preg_match('/^SESSION_ENCRYPT=true\s*$/m', $this->leer('.env.production.example')),
            'Esperado: SESSION_ENCRYPT=true. Obtenido: SESSION_ENCRYPT=false con SESSION_DRIVER=database (la tabla sessions guarda la sesión en claro).',
        );
    }

    /** SEG-09 (informe de octubre, punto 8): no hay Content-Security-Policy. */
    #[Group('qa-cobertura')]
    public function test_las_respuestas_llevan_content_security_policy(): void
    {
        foreach (['/', '/login'] as $ruta) {
            $this->assertNotEmpty(
                $this->get($ruta)->headers->get('Content-Security-Policy'),
                "Esperado: cabecera Content-Security-Policy en {$ruta}. Obtenido: ninguna (CabecerasSeguridad solo pone nosniff, X-Frame-Options y Referrer-Policy).",
            );
        }
    }

    /**
     * SEG-10 (informe de octubre, punto 8): ahora que hay catálogo público, el
     * catálogo debe poder indexarse pero no el panel, el login ni los archivos.
     * Hoy robots.txt dice "Disallow:" (todo permitido) y ninguna página del
     * panel o del login pide noindex.
     */
    #[Group('qa-cobertura')]
    public function test_el_panel_y_el_login_no_se_indexan_pero_el_catalogo_si(): void
    {
        $robots = $this->leer('public/robots.txt');

        foreach (['/panel', '/login', '/vehiculos', '/archivos', '/usuarios'] as $ruta) {
            $this->assertMatchesRegularExpression(
                '#^Disallow:\s*'.preg_quote($ruta, '#').'#mi',
                $robots,
                "Esperado: robots.txt bloquea {$ruta}. Obtenido: robots.txt = «".trim($robots).'»',
            );
        }

        $this->assertDoesNotMatchRegularExpression('#^Disallow:\s*/\s*$#mi', $robots, 'El catálogo (/) tiene que seguir indexable');

        $login = $this->get('/login');
        $this->assertTrue(
            str_contains(strtolower($login->getContent()), 'noindex') || str_contains(strtolower((string) $login->headers->get('X-Robots-Tag')), 'noindex'),
            'Esperado: /login con noindex. Obtenido: sin noindex ni X-Robots-Tag.',
        );

        $admin = User::factory()->create()->assignRole('admin');
        $panel = $this->actingAs($admin)->get('/panel');
        $this->assertTrue(
            str_contains(strtolower($panel->getContent()), 'noindex') || str_contains(strtolower((string) $panel->headers->get('X-Robots-Tag')), 'noindex'),
            'Esperado: /panel con noindex. Obtenido: sin noindex ni X-Robots-Tag.',
        );
    }

    /**
     * SEG-11 (informe de octubre, punto 8): Vehicle::esVisiblePara y
     * scopeVisiblePara dejan pasar por defecto (return true / return $query)
     * a cualquier usuario cuyo rol no sea uno de los tres restringidos. Un rol
     * nuevo con "ver vehiculos" vería todo, hasta los Junk car, sin que nadie
     * lo haya decidido.
     */
    #[Group('qa-cobertura')]
    public function test_un_rol_nuevo_no_ve_todos_los_vehiculos_por_defecto(): void
    {
        $rol = Role::findOrCreate('supervisor', 'web');
        $rol->givePermissionTo(['ver vehiculos', 'ver inventario']);

        $usuario = User::factory()->create()->assignRole($rol);
        $junk = Vehicle::factory()->enEstado(EstadoVehiculo::Desguace)->create();

        $this->assertFalse(
            $junk->esVisiblePara($usuario),
            'Esperado: denegar por defecto y permitir al admin de forma explícita. Obtenido: esVisiblePara() devuelve true para un rol que nadie definió.',
        );

        $this->assertSame(0, Vehicle::query()->visiblePara($usuario)->count(), 'scopeVisiblePara también deja pasar todo');
    }

    /**
     * SEG-13: laravel/framework 12.69.3 tiene avisos altos (validación
     * numérica con exponentes extremos y DoS por cuerpo JSON, corregidos en
     * 12.74) y los de TrustProxies/X-Forwarded-Prefix (12.76). Con
     * trustProxies(at: '*') y reglas 'numeric' en varias pantallas, conviene
     * subir a >= 12.76.
     */
    #[Group('qa-cobertura')]
    public function test_laravel_framework_esta_en_una_version_sin_avisos_altos(): void
    {
        $version = InstalledVersions::getVersion('laravel/framework');

        $this->assertTrue(
            version_compare((string) $version, '12.76.0', '>='),
            "Esperado: laravel/framework >= 12.76.0. Obtenido: {$version} (composer audit: 2 avisos altos y más de 20 medios en este paquete).",
        );
    }
}
