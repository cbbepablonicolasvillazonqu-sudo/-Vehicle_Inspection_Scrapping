<?php

namespace App\Livewire\Catalogo;

use App\Enums\ColorVehiculo;
use App\Livewire\Concerns\FiltrosEnLaUrl;
use App\Models\Vehicle;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Catálogo público (portada del sitio, sin sesión): los autos en venta con
 * precio, millas y color; búsqueda, filtros y orden.
 *
 * Solo se leen columnas que se pueden mostrar a cualquiera: el precio de
 * compra, el VIN, las notas o la ubicación nunca llegan a la vista.
 */
#[Layout('layouts.publico')]
class CatalogoPublico extends Component
{
    use FiltrosEnLaUrl, WithPagination;

    /** Columnas públicas del vehículo. Nada que no esté acá llega a la vista. */
    public const COLUMNAS = ['id', 'marca', 'modelo', 'anio', 'millas', 'color', 'precio_sugerido', 'created_at'];

    /** Órdenes permitidos (lista blanca: el valor viene de la URL). */
    public const ORDENES = ['recientes', 'precio_asc', 'precio_desc', 'millas_asc'];

    // Los filtros no tienen tipo a propósito: ver FiltrosEnLaUrl
    // ("?buscar[]=x" daba error 500 en la página pública).

    #[Url(as: 'buscar', except: '')]
    public $busqueda = '';

    #[Url(as: 'orden', except: 'recientes', history: true)]
    public $orden = 'recientes';

    /**
     * Rango de precio. Texto y no int: el campo vacío llega como '' y la URL
     * puede traer cualquier cosa; precio() lo convierte y descarta lo inválido.
     */
    #[Url(as: 'desde', except: '')]
    public $precioMin = '';

    #[Url(as: 'hasta', except: '')]
    public $precioMax = '';

    /** Topes de millas del desplegable (lista blanca: el valor viene de la URL). */
    public const TOPES_MILLAS = [25000, 50000, 75000, 100000, 150000, 200000];

    #[Url(as: 'millas', except: '', history: true)]
    public $millasMax = '';

    /** Rango de años del modelo. Texto por lo mismo que el precio. */
    #[Url(as: 'anio_desde', except: '', history: true)]
    public $anioDesde = '';

    #[Url(as: 'anio_hasta', except: '', history: true)]
    public $anioHasta = '';

    /** Modelo exacto ("Corolla"), elegido del desplegable. */
    #[Url(as: 'modelo', except: '', history: true)]
    public $modelo = '';

    /** Valor de ColorVehiculo; cualquier otra cosa se descarta. */
    #[Url(as: 'color', except: '', history: true)]
    public $color = '';

    public function mount(): void
    {
        $this->sanearFiltros();
        $this->normalizarOrden();
        $this->normalizarMillas();
        $this->normalizarAnios();
        $this->normalizarModelo();
        $this->normalizarColor();
    }

    /**
     * Filtros cuyo cambio vuelve a la página 1. Al usar Atrás/Adelante, Livewire
     * reaplica todos los filtros con historial aunque no cambien: solo un cambio
     * real reinicia la página, para no pisar el ?page que trae el historial.
     */
    private bool $filtroCambiado = false;

    public function updating(string $propiedad, mixed $valor): void
    {
        if ($propiedad === 'paginators' || str_starts_with($propiedad, 'paginators.')) {
            return;
        }

        $actual = $this->{$propiedad} ?? null;

        if (is_array($valor) || is_array($actual) || (string) $actual !== (string) $valor) {
            $this->filtroCambiado = true;
        }
    }

    private function reiniciarPaginaSiCambio(): void
    {
        if ($this->filtroCambiado) {
            $this->resetPage();
        }
    }

    public function updatedModelo(): void
    {
        $this->normalizarModelo();
        $this->reiniciarPaginaSiCambio();
    }

    public function updatedColor(): void
    {
        $this->normalizarColor();
        $this->reiniciarPaginaSiCambio();
    }

    /** El modelo es texto libre en la URL: se recorta al largo de la columna. */
    private function normalizarModelo(): void
    {
        $this->modelo = mb_substr(trim($this->modelo), 0, 60);
    }

    private function normalizarColor(): void
    {
        if (ColorVehiculo::tryFrom($this->color) === null) {
            $this->color = '';
        }
    }

    public function updatedAnioDesde(): void
    {
        $this->normalizarAnios();
        $this->reiniciarPaginaSiCambio();
    }

    public function updatedAnioHasta(): void
    {
        $this->normalizarAnios();
        $this->reiniciarPaginaSiCambio();
    }

    /** Un año que no es un año razonable (texto, 1500, 3000) se descarta. */
    private function normalizarAnios(): void
    {
        foreach (['anioDesde', 'anioHasta'] as $campo) {
            $valor = $this->{$campo};
            $anio = is_string($valor) && ctype_digit($valor) ? (int) $valor : 0;

            if ($anio < 1900 || $anio > (int) date('Y') + 1) {
                $this->{$campo} = '';
            }
        }
    }

    public function updatedMillasMax(): void
    {
        $this->normalizarMillas();
        $this->reiniciarPaginaSiCambio();
    }

    private function normalizarMillas(): void
    {
        if (! in_array((int) $this->millasMax, self::TOPES_MILLAS, true)) {
            $this->millasMax = '';
        }
    }

    public function updatedBusqueda(): void
    {
        $this->reiniciarPaginaSiCambio();
    }

    public function updatedPrecioMin(): void
    {
        $this->reiniciarPaginaSiCambio();
    }

    public function updatedPrecioMax(): void
    {
        $this->reiniciarPaginaSiCambio();
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'precioMin', 'precioMax', 'millasMax', 'anioDesde', 'anioHasta', 'modelo', 'color');
        $this->resetPage();
    }

    /** ¿Hay algún filtro puesto? Cambia el mensaje cuando no hay resultados. */
    public function hayFiltros(): bool
    {
        return trim($this->busqueda) !== ''
            || self::precio($this->precioMin) !== null
            || self::precio($this->precioMax) !== null
            || $this->millasMax !== ''
            || $this->anioDesde !== ''
            || $this->anioHasta !== ''
            || $this->modelo !== ''
            || $this->color !== '';
    }

    /**
     * Modelos del desplegable: los que hay en el catálogo, con la marca
     * delante ("Toyota Corolla") y ordenados por marca. Se suma el elegido
     * aunque ya no haya autos de ese modelo (un enlace viejo), igual que con
     * los años.
     *
     * @return array<string, string> modelo => "Marca Modelo"
     */
    private function modelosDisponibles(): array
    {
        $modelos = [];

        Vehicle::enCatalogo()
            ->select('marca', 'modelo')->distinct()
            ->orderBy('marca')->orderBy('modelo')
            ->get()
            ->each(function (Vehicle $v) use (&$modelos) {
                // Dos marcas con el mismo modelo comparten opción: el filtro
                // es por modelo.
                $modelos[$v->modelo] ??= "{$v->marca} {$v->modelo}";
            });

        if ($this->modelo !== '' && ! array_key_exists($this->modelo, $modelos)) {
            $modelos[$this->modelo] = $this->modelo;
        }

        return $modelos;
    }

    /**
     * Colores del desplegable: solo los que tienen autos en el catálogo, en
     * el orden de la lista, más el elegido.
     *
     * @return list<ColorVehiculo>
     */
    private function coloresDisponibles(): array
    {
        $enCatalogo = Vehicle::enCatalogo()->whereNotNull('color')
            ->distinct()->pluck('color')
            ->map(fn (ColorVehiculo $c) => $c->value)
            ->all();

        return array_values(array_filter(
            ColorVehiculo::cases(),
            fn (ColorVehiculo $c) => in_array($c->value, $enCatalogo, true) || $c->value === $this->color,
        ));
    }

    /**
     * Años para los desplegables: del más viejo al más nuevo del catálogo,
     * del más nuevo hacia atrás. Se suman los años elegidos aunque queden
     * fuera (un enlace viejo con ?anio_desde=2010): si no, el desplegable
     * diría "Año desde" con la lista filtrada.
     */
    private function aniosDisponibles(): array
    {
        $rango = Vehicle::enCatalogo()->whereNotNull('anio')
            ->selectRaw('min(anio) as minimo, max(anio) as maximo')
            ->first();

        $anios = $rango?->minimo ? range((int) $rango->maximo, (int) $rango->minimo) : [];

        foreach ([$this->anioDesde, $this->anioHasta] as $elegido) {
            if ($elegido !== '') {
                $anios[] = (int) $elegido;
            }
        }

        $anios = array_unique($anios);
        rsort($anios);

        return $anios;
    }

    /** Monto válido (número >= 0) o null si está vacío o no es un número. */
    private static function precio(string $valor): ?float
    {
        $valor = trim(str_replace([',', '$'], '', $valor));

        return is_numeric($valor) && (float) $valor >= 0 ? (float) $valor : null;
    }

    public function updatedOrden(): void
    {
        $this->normalizarOrden();
        $this->reiniciarPaginaSiCambio();
    }

    private function normalizarOrden(): void
    {
        if (! in_array($this->orden, self::ORDENES, true)) {
            $this->orden = 'recientes';
        }
    }

    public function render()
    {
        // Red de seguridad: render corre después de mount y de cada cambio,
        // así que la consulta nunca ve un valor que no sea texto.
        $this->sanearFiltros();

        $consulta = Vehicle::query()
            ->enCatalogo()
            ->select(self::COLUMNAS)
            ->buscar($this->busqueda, conVin: false)
            ->with('fotoPortada');

        // Con un rango de precio, los autos sin precio ("Consultar precio")
        // no entran: where sobre un null nunca es verdadero. Si el rango viene
        // al revés (desde 9000 hasta 3000) se da vuelta en vez de dar vacío.
        $min = self::precio($this->precioMin);
        $max = self::precio($this->precioMax);

        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        $consulta
            ->when($min !== null, fn ($q) => $q->where('precio_sugerido', '>=', $min))
            ->when($max !== null, fn ($q) => $q->where('precio_sugerido', '<=', $max))
            // Igual que con el precio: un auto sin millas cargadas no entra.
            ->when($this->millasMax !== '', fn ($q) => $q->where('millas', '<=', (int) $this->millasMax));

        // Años: lo mismo que el precio, si vienen al revés se dan vuelta.
        $anioMin = $this->anioDesde !== '' ? (int) $this->anioDesde : null;
        $anioMax = $this->anioHasta !== '' ? (int) $this->anioHasta : null;

        if ($anioMin !== null && $anioMax !== null && $anioMin > $anioMax) {
            [$anioMin, $anioMax] = [$anioMax, $anioMin];
        }

        $consulta
            ->when($anioMin !== null, fn ($q) => $q->where('anio', '>=', $anioMin))
            ->when($anioMax !== null, fn ($q) => $q->where('anio', '<=', $anioMax))
            ->when($this->modelo !== '', fn ($q) => $q->where('modelo', $this->modelo))
            // Un auto sin color cargado no entra al filtrar por color.
            ->when($this->color !== '', fn ($q) => $q->where('color', $this->color));

        // Los autos sin precio ("Consultar precio") van al final al ordenar
        // por precio, en los dos sentidos; lo mismo los que no tienen millas.
        match ($this->orden) {
            'precio_asc' => $consulta->orderByRaw('precio_sugerido is null')->orderBy('precio_sugerido'),
            'precio_desc' => $consulta->orderByRaw('precio_sugerido is null')->orderByDesc('precio_sugerido'),
            'millas_asc' => $consulta->orderByRaw('millas is null')->orderBy('millas'),
            default => $consulta->latest(),
        };

        return view('livewire.catalogo.catalogo-publico', [
            'vehiculos' => $consulta->orderByDesc('id')->paginate(12),
            'anios' => $this->aniosDisponibles(),
            'modelos' => $this->modelosDisponibles(),
            'colores' => $this->coloresDisponibles(),
        ])->title(__('Autos en venta'));
    }
}
