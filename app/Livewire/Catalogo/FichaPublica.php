<?php

namespace App\Livewire\Catalogo;

use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Ficha pública de un auto del catálogo: galería, precio, millas, color y
 * botón de WhatsApp.
 *
 * Un auto que no está en el catálogo (en reparación, vendido, borrado) da
 * 404, igual que un id que no existe.
 */
#[Layout('layouts.publico')]
class FichaPublica extends Component
{
    #[Locked]
    public int $vehiculoId;

    public function mount(int $vehiculo): void
    {
        abort_unless(Vehicle::enCatalogo()->whereKey($vehiculo)->exists(), 404);

        $this->vehiculoId = $vehiculo;
    }

    public function render()
    {
        $vehiculo = Vehicle::query()
            ->enCatalogo()
            ->select(CatalogoPublico::COLUMNAS)
            ->with(['fotosVehiculo' => fn ($q) => $q->orderByDesc('es_portada')->orderBy('id')])
            ->findOrFail($this->vehiculoId);

        $fotos = $vehiculo->fotosVehiculo;

        return view('livewire.catalogo.ficha-publica', [
            'vehiculo' => $vehiculo,
            'fotos' => $fotos,
        ])
            ->title($vehiculo->nombreCompleto())
            ->layoutData($this->vistaPrevia($vehiculo, $fotos->first()));
    }

    /**
     * Lo que muestra WhatsApp (o cualquier red) al compartir el link: el auto
     * con su precio, millas y color, y la foto de portada en JPEG (?tam=og).
     * Sin fotos, el layout usa la imagen de la marca.
     *
     * @return array{descripcion: string, ogTitulo: string, ogImagen: ?string}
     */
    private function vistaPrevia(Vehicle $vehiculo, ?VehiclePhoto $portada): array
    {
        $precio = $vehiculo->precio_sugerido !== null ? dinero($vehiculo->precio_sugerido) : null;

        $datos = array_filter([
            $precio ?? __('Consultar precio'),
            $vehiculo->millas !== null ? number_format($vehiculo->millas).' '.__('millas') : null,
            $vehiculo->color?->etiqueta(),
        ]);

        return [
            'descripcion' => implode(' · ', $datos),
            'ogTitulo' => $vehiculo->nombreCompleto().($precio ? ' · '.$precio : ''),
            // Absoluta: quien arma la vista previa la pide desde otro servidor.
            'ogImagen' => $portada ? route('catalogo.foto', ['foto' => $portada, 'tam' => 'og']) : null,
        ];
    }
}
