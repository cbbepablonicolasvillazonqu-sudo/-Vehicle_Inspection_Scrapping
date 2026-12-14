<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\FiltrosEnLaUrl;
use App\Services\ServicioRentabilidad;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Reporte de rentabilidad (solo Admin): ganancia por vehículo del mes
 * seleccionado, total del mes y acumulada. Exportable a Excel.
 */
#[Layout('layouts.app')]
#[Title('Reporte de ganancias')]
class ReporteGanancias extends Component
{
    use FiltrosEnLaUrl;

    /**
     * Mes seleccionado en formato YYYY-MM. Sin tipo a propósito: ver
     * FiltrosEnLaUrl ("?mes[]=x" daba error 500).
     */
    #[Url(as: 'mes')]
    public $mes = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('ver ganancias'), 403);

        $this->sanearFiltros();
        $this->normalizarMes();
    }

    /**
     * Al borrar el campo de mes el navegador manda '' y el reporte daba error
     * 500: antes el mes solo se revisaba al abrir la página.
     */
    public function updatedMes(): void
    {
        $this->normalizarMes();
    }

    /** Un mes vacío o inválido (2026-13, texto) pasa a ser el mes actual. */
    private function normalizarMes(): void
    {
        $valido = preg_match('/^(\d{4})-(\d{2})$/', $this->mes, $partes)
            && checkdate((int) $partes[2], 1, (int) $partes[1]);

        if (! $valido) {
            $this->mes = now()->format('Y-m');
        }
    }

    public function render()
    {
        $rentabilidad = app(ServicioRentabilidad::class);

        $inicio = Carbon::createFromFormat('!Y-m', $this->mes)->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();

        // Solo las salidas valoradas suman: las que esperan el monto del Junk car
        // o el precio de compra se listan aparte para que el Admin las complete.
        $salidas = $rentabilidad->salidasValoradas($inicio, $fin);
        $pendientes = $rentabilidad->salidasPendientes($inicio, $fin);

        return view('livewire.admin.reporte-ganancias', [
            'salidas' => $salidas,
            'pendientes' => $pendientes,
            'totalMes' => round($salidas->sum('ganancia'), 2),
            'totalRecuperado' => round($salidas->sum('recuperado'), 2),
            'totalInvertidoMes' => round($salidas->sum(fn ($s) => $s['compra'] + $s['gastos']), 2),
            'acumulada' => $rentabilidad->gananciaAcumulada(),
            'invertidoInventario' => $rentabilidad->totalInvertidoInventario(),
            'nombreMes' => $inicio->translatedFormat('F Y'),
        ]);
    }
}
