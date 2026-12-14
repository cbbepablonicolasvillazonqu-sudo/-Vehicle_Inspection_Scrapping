<?php

namespace App\Enums;

/**
 * Dónde se guarda un catalizador. Lista fija, como "Dónde está" del vehículo.
 *
 * PROVISIONAL: el cliente todavía no mandó su lista de lugares. Antes de
 * usarlo en producción hay que reemplazar estos casos por los suyos: una vez
 * que haya catalizadores guardados, cambiar un valor exige migrar los datos.
 * Sumar un lugar nuevo, en cambio, es solo agregar un caso.
 */
enum LugarCatalizador: string
{
    case Oficina1Aldi = 'oficina_1_aldi';
    case CasaHugo = 'casa_hugo';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return __(match ($this) {
            self::Oficina1Aldi => 'OFICINA 1 ALDI',
            self::CasaHugo => 'CASA HUGO',
            self::Otro => 'Otro lugar',
        });
    }

    /** @return array<string, string> */
    public static function opciones(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $caso) => [$caso->value => $caso->etiqueta()])
            ->all();
    }
}
