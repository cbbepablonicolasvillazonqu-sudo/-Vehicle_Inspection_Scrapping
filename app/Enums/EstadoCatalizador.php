<?php

namespace App\Enums;

/**
 * Qué pasó con un catalizador que se le sacó a un auto: sigue guardado o ya
 * se vendió.
 */
enum EstadoCatalizador: string
{
    case Guardado = 'guardado';
    case Vendido = 'vendido';

    public function etiqueta(): string
    {
        return __(match ($this) {
            self::Guardado => 'Guardado',
            self::Vendido => 'Vendido',
        });
    }

    /** Clases Tailwind para la insignia. */
    public function colorBadge(): string
    {
        return match ($this) {
            self::Guardado => 'bg-teal-100 text-teal-800 ring-1 ring-teal-300',
            self::Vendido => 'bg-blue-100 text-blue-800 ring-1 ring-blue-300',
        };
    }

    /** @return array<string, string> */
    public static function opciones(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $caso) => [$caso->value => $caso->etiqueta()])
            ->all();
    }
}
