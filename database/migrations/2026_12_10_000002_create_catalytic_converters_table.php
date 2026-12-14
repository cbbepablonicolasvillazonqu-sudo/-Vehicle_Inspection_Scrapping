<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalizadores que se le sacan a los autos ("Enviar a CAT"). Varios
        // por auto: un V6 o un V8 tiene dos.
        Schema::create('catalytic_converters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('modelo', 80);
            $table->string('lugar', 30)->index();
            $table->date('fecha')->index();
            $table->string('estado', 20)->default('guardado')->index();
            $table->string('foto_ruta')->nullable();
            $table->string('foto_miniatura')->nullable();
            $table->string('foto_nombre')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalytic_converters');
    }
};
