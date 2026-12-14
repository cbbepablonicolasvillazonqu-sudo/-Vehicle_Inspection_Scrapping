<?php

namespace App\Enums;

/**
 * Color del vehículo. Lista fija (no texto libre) para que el filtro del
 * catálogo funcione siempre: con texto libre aparecerían "negro", "Black" y
 * "negro mate" como colores distintos.
 */
enum ColorVehiculo: string
{
    case Negro = 'negro';
    case Blanco = 'blanco';
    case Gris = 'gris';
    case Plata = 'plata';
    case Rojo = 'rojo';
    case Azul = 'azul';
    case Verde = 'verde';
    case Beige = 'beige';
    case Marron = 'marron';
    case Dorado = 'dorado';
    case Amarillo = 'amarillo';
    case Naranja = 'naranja';
    case Morado = 'morado';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return __(match ($this) {
            self::Negro => 'Negro',
            self::Blanco => 'Blanco',
            self::Gris => 'Gris',
            self::Plata => 'Plata',
            self::Rojo => 'Rojo',
            self::Azul => 'Azul',
            self::Verde => 'Verde',
            self::Beige => 'Beige',
            self::Marron => 'Marrón',
            self::Dorado => 'Dorado',
            self::Amarillo => 'Amarillo',
            self::Naranja => 'Naranja',
            self::Morado => 'Morado',
            self::Otro => 'Otro color',
        });
    }

    /** Muestra para el punto de color de la tarjeta; null: sin muestra. */
    public function muestra(): ?string
    {
        return match ($this) {
            self::Negro => '#111111',
            self::Blanco => '#F5F5F5',
            self::Gris => '#8A8A8A',
            self::Plata => '#C3C2C5',
            self::Rojo => '#C62828',
            self::Azul => '#1E50A2',
            self::Verde => '#2E7D32',
            self::Beige => '#D8C3A5',
            self::Marron => '#6D4C41',
            self::Dorado => '#C9A227',
            self::Amarillo => '#F2C230',
            self::Naranja => '#EF6C00',
            self::Morado => '#6A1B9A',
            self::Otro => null,
        };
    }

    /** @return array<string, string> valor => etiqueta (para selects). */
    public static function opciones(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $caso) => [$caso->value => $caso->etiqueta()])
            ->all();
    }
}
