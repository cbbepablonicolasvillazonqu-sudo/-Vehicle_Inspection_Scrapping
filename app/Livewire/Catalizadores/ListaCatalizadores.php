<?php

namespace App\Livewire\Catalizadores;

use App\Enums\EstadoCatalizador;
use App\Enums\LugarCatalizador;
use App\Livewire\Concerns\FiltrosEnLaUrl;
use App\Models\CatalyticConverter;
use App\Models\Vehicle;
use App\Services\ServicioCatalizadores;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pestaña Catalizadores (solo Admin): todos los catalizadores que se le
 * sacaron a los autos, con su auto de origen, modelo, lugar, fecha, foto y
 * estado. Se marcan vendidos desde acá y se bajan en Excel.
 */
#[Layout('layouts.app')]
#[Title('Catalizadores')]
class ListaCatalizadores extends Component
{
    use FiltrosEnLaUrl, WithPagination;

    // Sin tipo a propósito: ver FiltrosEnLaUrl.
    #[Url(as: 'buscar', except: '')]
    public $busqueda = '';

    #[Url(as: 'estado', except: '')]
    public $filtroEstado = '';

    #[Url(as: 'lugar', except: '')]
    public $filtroLugar = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('gestionar catalizadores'), 403);

        $this->sanearFiltros();
        $this->normalizarFiltros();
    }

    // Uno por propiedad y no updated(): el updated() general corre antes de
    // que FiltrosEnLaUrl limpie un arreglo, y tryFrom() fallaría con él.
    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function updatedFiltroEstado(): void
    {
        $this->normalizarFiltros();
        $this->resetPage();
    }

    public function updatedFiltroLugar(): void
    {
        $this->normalizarFiltros();
        $this->resetPage();
    }

    /** Un estado o lugar que no existe (enlace viejo, URL tocada) no filtra. */
    private function normalizarFiltros(): void
    {
        if (EstadoCatalizador::tryFrom($this->filtroEstado) === null) {
            $this->filtroEstado = '';
        }

        if (LugarCatalizador::tryFrom($this->filtroLugar) === null) {
            $this->filtroLugar = '';
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'filtroEstado', 'filtroLugar');
        $this->resetPage();
    }

    public function cambiarEstado(int $id, string $estado): void
    {
        $nuevo = EstadoCatalizador::tryFrom($estado);
        abort_if($nuevo === null, 404);

        app(ServicioCatalizadores::class)->cambiarEstado(
            auth()->user(),
            CatalyticConverter::findOrFail($id),
            $nuevo,
        );

        $this->dispatch('notificar', mensaje: __('Catalizador: :estado', ['estado' => $nuevo->etiqueta()]));
    }

    public function render()
    {
        $catalizadores = CatalyticConverter::query()
            ->with(['vehiculo', 'usuario'])
            ->when($this->filtroEstado !== '', fn (Builder $q) => $q->where('estado', $this->filtroEstado))
            ->when($this->filtroLugar !== '', fn (Builder $q) => $q->where('lugar', $this->filtroLugar))
            ->tap(fn (Builder $q) => $this->buscar($q))
            ->latest('fecha')
            ->latest('id')
            ->paginate(20);

        return view('livewire.catalizadores.lista-catalizadores', [
            'catalizadores' => $catalizadores,
            'estados' => EstadoCatalizador::opciones(),
            'lugares' => LugarCatalizador::opciones(),
            'guardados' => CatalyticConverter::where('estado', EstadoCatalizador::Guardado)->count(),
        ]);
    }

    /**
     * Cada palabra tiene que aparecer en el modelo del catalizador o en el
     * auto de origen (marca, modelo, VIN o año), igual que el buscador de
     * vehículos.
     */
    private function buscar(Builder $query): void
    {
        $palabras = preg_split('/\s+/', trim((string) $this->busqueda), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($palabras as $palabra) {
            $query->where(function (Builder $q) use ($palabra) {
                $q->where('modelo', 'like', '%'.Vehicle::escaparComodines($palabra).'%')
                    ->orWhereHas('vehiculo', fn (Builder $v) => $v->buscar($palabra));
            });
        }
    }
}
