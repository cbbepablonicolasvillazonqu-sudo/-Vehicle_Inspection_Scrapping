<?php

namespace Tests\Feature\Concerns;

use App\Enums\EstadoVehiculo;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Illuminate\Support\Facades\Storage;

/**
 * Ayudantes compartidos por las pruebas del catálogo público.
 */
trait AutosDeCatalogo
{
    /** Auto "Listo para la venta": el único estado que se ve en el catálogo. */
    protected function autoEnVenta(array $datos = []): Vehicle
    {
        return Vehicle::factory()->enEstado(EstadoVehiculo::Listo)->create($datos);
    }

    protected function usuarioConRol(string $rol): User
    {
        return User::factory()->create()->assignRole($rol);
    }

    /**
     * Foto guardada de verdad en el disco privado (simulado en TestCase), con
     * un contenido reconocible para comprobar qué archivo se entregó.
     */
    protected function foto(
        Vehicle $vehiculo,
        bool $deGasto = false,
        bool $portada = false,
        bool $conMiniatura = false,
    ): VehiclePhoto {
        $gasto = $deGasto
            ? $vehiculo->gastos()->create([
                'categoria' => 'piezas', 'descripcion' => 'Repuesto', 'monto' => 50, 'fecha' => now()->format('Y-m-d'),
            ])
            : null;

        $carpeta = $deGasto ? 'gasto' : 'vehiculo';
        $ruta = "vehiculos/{$vehiculo->id}/{$carpeta}/".uniqid().'.webp';
        Storage::disk('privado')->put($ruta, 'foto-grande');

        $miniatura = null;

        if ($conMiniatura) {
            $miniatura = "vehiculos/{$vehiculo->id}/{$carpeta}/mini/".uniqid().'.webp';
            Storage::disk('privado')->put($miniatura, 'foto-chica');
        }

        return $vehiculo->fotos()->create([
            'expense_id' => $gasto?->id,
            'etapa' => $carpeta,
            'es_portada' => $portada,
            'ruta' => $ruta,
            'ruta_miniatura' => $miniatura,
            'nombre_original' => 'foto.jpg',
        ]);
    }

    /**
     * ¿La página enlaza esta foto por la ruta pública? Busca también la forma
     * escapada (\/catalogo\/fotos\/7) que deja @js en la galería, y no se deja
     * engañar por otro id que empiece igual (7 dentro de 71).
     */
    protected function enlazaFoto(string $html, VehiclePhoto $foto): bool
    {
        return (bool) preg_match('#catalogo\\\\?/fotos\\\\?/'.$foto->id.'(?!\d)#', $html);
    }
}
