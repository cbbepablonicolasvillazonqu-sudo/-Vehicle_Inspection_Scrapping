<?php

namespace Database\Factories;

use App\Enums\EstadoCatalizador;
use App\Enums\LugarCatalizador;
use App\Models\CatalyticConverter;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalyticConverter>
 */
class CatalyticConverterFactory extends Factory
{
    protected $model = CatalyticConverter::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'modelo' => strtoupper($this->faker->bothify('??-####')),
            'lugar' => $this->faker->randomElement(LugarCatalizador::cases()),
            'fecha' => $this->faker->dateTimeBetween('-60 days')->format('Y-m-d'),
            'estado' => EstadoCatalizador::Guardado,
        ];
    }
}
