<?php

namespace Tests\Feature\QA;

use App\Livewire\Vehiculos\FormularioVehiculo;
use App\Livewire\Vehiculos\GestorCatalizador;
use App\Livewire\Vehiculos\GestorFotosDocumentos;
use App\Livewire\Vehiculos\GestorGastos;
use App\Livewire\Vehiculos\GestorVenta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): subidas de archivos con contenido real.
 *
 * Los UploadedFile::fake() de las pruebas existentes deciden el tipo por el
 * NOMBRE del archivo, no por su contenido, así que no sirven para probar un
 * SVG con script renombrado a .png o un HTML con extensión .pdf. Acá se
 * escriben archivos de verdad y se validan con las reglas reales de cada
 * componente (leídas por reflexión), que miran el contenido con finfo.
 */
#[Group('qa')]
#[Group('qa-cobertura')]
class SegSubidasTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';

    private const HTML = '<html><body><script>alert(1)</script></body></html>';

    /** @var list<string> */
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $ruta) {
            @unlink($ruta);
        }

        parent::tearDown();
    }

    private function archivo(string $nombre, string $contenido): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($ruta, $contenido);
        $this->temporales[] = $ruta;

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    private function reglas(string $clase, string $metodo, string $campo): array
    {
        $metodo = new \ReflectionMethod($clase, $metodo);
        $metodo->setAccessible(true);

        return $metodo->invoke(new $clase)[$campo];
    }

    /** @return array<string, array{0: string, 1: array}> campo => [nombre, reglas] */
    private function campos(): array
    {
        return [
            'foto de la ficha' => ['fotos', $this->reglas(GestorFotosDocumentos::class, 'reglasFotos', 'nuevasFotos.*')],
            'documento' => ['documentos', $this->reglas(GestorFotosDocumentos::class, 'reglasDocumentos', 'nuevosDocumentos.*')],
            'foto de gasto' => ['fotos', $this->reglas(GestorGastos::class, 'rules', 'fotos.*')],
            'foto de catalizador' => ['fotos', $this->reglas(GestorCatalizador::class, 'rules', 'foto')],
            'contrato' => ['documentos', $this->reglas(GestorVenta::class, 'rules', 'contrato')],
            'foto del formulario' => ['fotos', $this->reglas(FormularioVehiculo::class, 'rules', 'foto')],
        ];
    }

    private function acepta(array $reglas, UploadedFile $archivo): bool
    {
        return ! Validator::make(['f' => $archivo], ['f' => $reglas])->fails();
    }

    /** SVG con script, HTML y PHP disfrazados de imagen o PDF: se rechazan en todas las subidas. */
    public function test_svg_html_y_php_disfrazados_se_rechazan_en_todas_las_subidas(): void
    {
        $maliciosos = [
            'SVG con script como .png' => ['a.png', self::SVG],
            'SVG con script como .svg' => ['a.svg', self::SVG],
            'SVG con script como .pdf' => ['a.pdf', self::SVG],
            'HTML con script como .pdf' => ['a.pdf', self::HTML],
            'HTML con script como .jpg' => ['a.jpg', self::HTML],
            'PHP como .jpg' => ['a.jpg', '<?php system($_GET[0]); ?>'],
            'ejecutable como .pdf' => ['a.pdf', "MZ\x90\x00\x03\x00\x00\x00"],
            'HTML como .html' => ['a.html', self::HTML],
        ];

        foreach ($this->campos() as $campo => [, $reglas]) {
            foreach ($maliciosos as $caso => [$nombre, $contenido]) {
                $this->assertFalse($this->acepta($reglas, $this->archivo($nombre, $contenido)), "{$campo} aceptó: {$caso}");
            }
        }
    }

    /** Los archivos legítimos siguen pasando (la regla no se volvió inútil): PNG real en todos, PDF real en documentos y contrato. */
    public function test_los_archivos_legitimos_siguen_pasando(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

        foreach ($this->campos() as $campo => [$tipo, $reglas]) {
            $this->assertTrue($this->acepta($reglas, $this->archivo('foto.png', base64_decode(self::PNG))), "{$campo} rechazó un PNG real");

            if ($tipo === 'documentos') {
                $this->assertTrue($this->acepta($reglas, $this->archivo('titulo.pdf', $pdf)), "{$campo} rechazó un PDF real");
            } else {
                $this->assertFalse($this->acepta($reglas, $this->archivo('titulo.pdf', $pdf)), "{$campo} aceptó un PDF como foto");
            }
        }
    }

    /**
     * Un GIF "mágico" con HTML dentro pasa como imagen (el tipo es GIF), pero
     * se entrega con Content-Type de imagen y nosniff, así que el navegador
     * no lo ejecuta; y las fotos que GD puede leer se recodifican a WebP. Se
     * documenta para que un cambio en esa entrega salte aquí.
     */
    public function test_un_gif_con_html_no_se_acepta_como_documento_ni_contrato(): void
    {
        $poliglota = $this->archivo('a.gif', 'GIF89a<script>alert(1)</script>');

        foreach (['documento', 'contrato'] as $campo) {
            $this->assertFalse($this->acepta($this->campos()[$campo][1], $poliglota), "{$campo} aceptó un GIF");
        }
    }

    /** El tope de 10 MB y de 5 archivos por subida se mantiene en cada regla. */
    public function test_los_topes_de_tamano_y_cantidad_se_mantienen(): void
    {
        foreach ($this->campos() as $campo => [$tipo, $reglas]) {
            $limite = collect($reglas)->first(fn ($regla) => is_string($regla) && str_starts_with($regla, 'max:'));

            $this->assertSame('max:10240', $limite, "{$campo}: tope de tamaño distinto de 10 MB");
        }

        foreach ([
            [GestorFotosDocumentos::class, 'reglasFotos', 'nuevasFotos'],
            [GestorFotosDocumentos::class, 'reglasDocumentos', 'nuevosDocumentos'],
            [GestorGastos::class, 'rules', 'fotos'],
        ] as [$clase, $metodo, $campo]) {
            $this->assertContains('max:5', $this->reglas($clase, $metodo, $campo), "{$clase}::{$campo}: tope de 5 archivos");
        }
    }
}
