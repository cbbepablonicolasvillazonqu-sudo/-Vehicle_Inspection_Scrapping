<?php

namespace App\Http\Controllers;

use App\Exports\CatalizadoresExport;
use App\Exports\GananciasExport;
use App\Exports\VehiculosExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as TipoEscritor;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    /**
     * Lista de vehículos en XLSX o CSV, respetando los filtros activos
     * y los permisos del usuario.
     */
    public function vehiculos(Request $request, string $formato)
    {
        abort_unless(in_array($formato, ['xlsx', 'csv'], true), 404);

        $export = new VehiculosExport(
            $request->user(),
            self::texto($request, 'buscar'),
            self::texto($request, 'estado'),
            $formato,
        );

        $nombre = __('vehiculos').'-'.now()->format('Y-m-d').'.'.$formato;

        return Excel::download(
            $export,
            $nombre,
            $formato === 'csv' ? TipoEscritor::CSV : TipoEscritor::XLSX,
        );
    }

    /**
     * Reporte de ganancias del mes (solo Admin, protegido por ruta).
     */
    public function ganancias(Request $request)
    {
        $mes = self::texto($request, 'mes');

        // Igual que en la pantalla del reporte: vacío o inválido es el mes actual.
        $valido = preg_match('/^(\d{4})-(\d{2})$/', $mes, $partes)
            && checkdate((int) $partes[2], 1, (int) $partes[1]);

        if (! $valido) {
            $mes = now()->format('Y-m');
        }

        return Excel::download(
            new GananciasExport($mes),
            __('ganancias')."-{$mes}.xlsx",
        );
    }

    /**
     * Registro completo de catalizadores (solo Admin, protegido por ruta). El
     * nombre del archivo lo arma el servidor.
     */
    public function catalizadores(Request $request)
    {
        abort_unless($request->user()->can('gestionar catalizadores'), 403);

        return Excel::download(
            new CatalizadoresExport,
            __('catalizadores').'-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    /**
     * Un parámetro de la URL como texto. Antes se hacía (string) $valor, y con
     * "?buscar[]=x" llegaba un arreglo: PHP avisa "Array to string conversion",
     * Laravel lo convierte en excepción y la descarga daba error 500.
     */
    private static function texto(Request $request, string $clave): string
    {
        $valor = $request->query($clave);

        return is_string($valor) ? $valor : '';
    }
}
