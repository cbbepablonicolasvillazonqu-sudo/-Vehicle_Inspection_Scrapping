<?php

namespace App\Exports;

use App\Exports\Concerns\SinFormulas;
use App\Models\CatalyticConverter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * El registro completo de catalizadores en Excel (botón "Descargar Excel" de
 * la pestaña Catalizadores). Trae todo, sin los filtros de la pantalla, y
 * también los de autos que se borraron.
 */
class CatalizadoresExport implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping
{
    use SinFormulas;

    public function collection(): Collection
    {
        return CatalyticConverter::query()
            ->with(['vehiculo', 'usuario'])
            ->latest('fecha')
            ->latest('id')
            ->get();
    }

    public function headings(): array
    {
        return [
            __('N°'),
            __('Fecha'),
            __('Auto de origen'),
            __('VIN'),
            __('Modelo del catalizador'),
            __('Lugar'),
            __('Estado'),
            __('Registrado por'),
            __('Foto'),
        ];
    }

    /** @param  CatalyticConverter  $catalizador */
    public function map($catalizador): array
    {
        $vehiculo = $catalizador->vehiculo;

        return [
            $catalizador->id,
            $catalizador->fecha->format('d/m/Y'),
            $vehiculo?->nombreCompleto(),
            $vehiculo?->vin,
            $catalizador->modelo,
            $catalizador->lugar->etiqueta(),
            $catalizador->estado->etiqueta(),
            $catalizador->usuario?->name,
            // Enlace a la foto: abre con la sesión del Admin, como en la app.
            $catalizador->foto_ruta ? route('archivos.catalizador', $catalizador) : null,
        ];
    }
}
