<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Url;
use ReflectionClass;
use ReflectionProperty;

/**
 * Filtros que Livewire lee de la URL con #[Url], a prueba de valores raros.
 *
 * Livewire copia lo que venga en la URL (o en una petición armada a mano) tal
 * cual en la propiedad. Con "?buscar[]=x" llega un arreglo, y si la propiedad
 * está declarada como "string" PHP la rechaza y la página da error 500.
 *
 * Por eso las propiedades con #[Url] van sin tipo, y este trait las deja
 * siempre como texto:
 *   - al abrir la página: el componente llama a sanearFiltros() al empezar su
 *     mount(), antes de usar ningún filtro;
 *   - en cada cambio desde el navegador: Livewire llama solo a
 *     updatedFiltrosEnLaUrl(), antes que a los updatedXxx() del componente.
 *
 * Un número se convierte a texto; cualquier otra cosa (arreglo, booleano,
 * null) vuelve al valor inicial de la propiedad.
 */
trait FiltrosEnLaUrl
{
    /** @var array<class-string, list<string>> */
    private static array $propiedadesDeUrl = [];

    protected function sanearFiltros(): void
    {
        foreach (self::propiedadesDeUrl() as $propiedad) {
            $valor = $this->{$propiedad};

            if (is_string($valor)) {
                continue;
            }

            if (is_int($valor) || is_float($valor)) {
                $this->{$propiedad} = (string) $valor;
            } else {
                $this->reset($propiedad);
            }
        }
    }

    /** Hook de Livewire para traits: corre después de cada cambio, antes que updatedXxx(). */
    public function updatedFiltrosEnLaUrl(): void
    {
        $this->sanearFiltros();
    }

    /**
     * Las propiedades con #[Url], leídas del propio componente: si mañana se
     * agrega un filtro, queda cubierto sin tener que acordarse de listarlo.
     *
     * @return list<string>
     */
    private static function propiedadesDeUrl(): array
    {
        return self::$propiedadesDeUrl[static::class] ??= array_values(array_map(
            fn (ReflectionProperty $propiedad) => $propiedad->getName(),
            array_filter(
                (new ReflectionClass(static::class))->getProperties(ReflectionProperty::IS_PUBLIC),
                fn (ReflectionProperty $propiedad) => $propiedad->getAttributes(Url::class) !== [],
            ),
        ));
    }
}
