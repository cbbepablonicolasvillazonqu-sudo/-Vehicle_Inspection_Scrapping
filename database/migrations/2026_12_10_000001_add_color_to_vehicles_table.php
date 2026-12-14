<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Color del vehículo (App\Enums\ColorVehiculo): lo muestra y lo filtra el
 * catálogo público.
 *
 * Opcional: los autos que ya existen no lo tienen, y el recojo del Gruero
 * crea vehículos con pocos datos. Sin color, el auto sigue en el catálogo y
 * solo no aparece al filtrar por un color.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $tabla) {
            $tabla->string('color', 20)->nullable()->after('millas');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $tabla) {
            $tabla->dropColumn('color');
        });
    }
};
