<?php

namespace App\Livewire\Vehiculos;

use App\Enums\EstadoCatalizador;
use App\Enums\EstadoVehiculo;
use App\Enums\LugarCatalizador;
use App\Models\CatalyticConverter;
use App\Models\Vehicle;
use App\Services\ServicioCatalizadores;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * "Enviar a CAT" desde la ficha (solo Admin): registra el catalizador que se
 * le sacó al auto y lo pasa a En CAT, con lo que sale del catálogo. Muestra
 * los catalizadores del auto, que se pueden editar, marcar vendidos o
 * eliminar. La lógica está en ServicioCatalizadores.
 */
class GestorCatalizador extends Component
{
    use WithFileUploads;

    public Vehicle $vehiculo;

    /** Catalizador que se está editando; null = el formulario registra uno nuevo. */
    public ?int $editandoId = null;

    public string $modelo = '';

    public string $lugar = '';

    public string $fecha = '';

    public $foto = null;

    public function mount(Vehicle $vehiculo): void
    {
        $this->vehiculo = $vehiculo;
        $this->fecha = now()->format('Y-m-d');
    }

    #[On('vehiculo-actualizado')]
    public function refrescar(): void
    {
        $this->vehiculo->refresh();
    }

    protected function rules(): array
    {
        return [
            'modelo' => ['required', 'string', 'max:80'],
            'lugar' => ['required', Rule::enum(LugarCatalizador::class)],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'foto' => ['nullable', 'image', 'max:10240'], // 10 MB
        ];
    }

    protected function validationAttributes(): array
    {
        return ['modelo' => __('modelo del catalizador')];
    }

    public function puedeGestionar(): bool
    {
        return auth()->user()->can('gestionar catalizadores');
    }

    public function puedeEnviar(): bool
    {
        return app(ServicioCatalizadores::class)->admiteEnviar(auth()->user(), $this->vehiculo);
    }

    public function registrar(): void
    {
        abort_unless($this->puedeEnviar(), 403);

        $datos = $this->datos();
        $primero = $this->vehiculo->estado !== EstadoVehiculo::EnCat;

        app(ServicioCatalizadores::class)->registrar(auth()->user(), $this->vehiculo, $datos, $this->foto);

        $this->limpiarFormulario();
        $this->dispatch('vehiculo-actualizado');
        $this->dispatch('notificar', mensaje: $primero ? __('Vehículo enviado a CAT: sin catalizador') : __('Catalizador agregado'));
    }

    public function editar(int $id): void
    {
        abort_unless($this->puedeGestionar(), 403);

        $catalizador = $this->catalizador($id);

        $this->resetValidation();
        $this->editandoId = $catalizador->id;
        $this->modelo = $catalizador->modelo;
        $this->lugar = $catalizador->lugar->value;
        $this->fecha = $catalizador->fecha->format('Y-m-d');
        $this->foto = null;
    }

    public function actualizar(): void
    {
        abort_unless($this->puedeGestionar() && $this->editandoId, 403);

        $catalizador = $this->catalizador($this->editandoId);

        app(ServicioCatalizadores::class)->actualizar(auth()->user(), $catalizador, $this->datos(), $this->foto);

        $this->limpiarFormulario();
        $this->dispatch('vehiculo-actualizado');
        $this->dispatch('notificar', mensaje: __('Catalizador actualizado'));
    }

    public function cancelarEdicion(): void
    {
        $this->limpiarFormulario();
    }

    public function cambiarEstado(int $id, string $estado): void
    {
        abort_unless($this->puedeGestionar(), 403);

        $nuevo = EstadoCatalizador::tryFrom($estado);
        abort_if($nuevo === null, 404);

        app(ServicioCatalizadores::class)->cambiarEstado(auth()->user(), $this->catalizador($id), $nuevo);

        $this->dispatch('vehiculo-actualizado');
        $this->dispatch('notificar', mensaje: __('Catalizador: :estado', ['estado' => $nuevo->etiqueta()]));
    }

    public function eliminar(int $id): void
    {
        abort_unless($this->puedeGestionar(), 403);

        app(ServicioCatalizadores::class)->eliminar(auth()->user(), $this->catalizador($id));

        if ($this->editandoId === $id) {
            $this->limpiarFormulario();
        }

        $this->vehiculo->refresh();
        $this->dispatch('vehiculo-actualizado');
        $this->dispatch('notificar', mensaje: __('Catalizador eliminado'));
    }

    public function quitarFoto(): void
    {
        $this->foto = null;
    }

    /** Solo catalizadores de este auto: el id llega del navegador. */
    private function catalizador(int $id): CatalyticConverter
    {
        return $this->vehiculo->catalizadores()->findOrFail($id);
    }

    /** @return array{modelo: string, lugar: string, fecha: string} */
    private function datos(): array
    {
        $validados = $this->validate();

        return [
            'modelo' => trim($validados['modelo']),
            'lugar' => $validados['lugar'],
            'fecha' => $validados['fecha'],
        ];
    }

    private function limpiarFormulario(): void
    {
        $this->resetValidation();
        $this->reset('editandoId', 'modelo', 'lugar', 'foto');
        $this->fecha = now()->format('Y-m-d');
    }

    public function render()
    {
        $catalizadores = $this->puedeGestionar()
            ? $this->vehiculo->catalizadores()->with('usuario')->get()
            : collect();

        return view('livewire.vehiculos.gestor-catalizador', [
            'catalizadores' => $catalizadores,
            'lugares' => LugarCatalizador::opciones(),
        ]);
    }
}
