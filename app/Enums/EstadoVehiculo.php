<?php

namespace App\Enums;

/**
 * Estados del ciclo de vida de un vehículo.
 *
 * Colores acordados con el cliente:
 * amarillo = reparación, verde = listo, azul = vendido, gris = desguace.
 * En CAT (se le sacó el catalizador) va en turquesa, que no choca con ninguno.
 */
enum EstadoVehiculo: string
{
    case Comprado = 'comprado';
    case EnReparacion = 'en_reparacion';
    case Listo = 'listo';
    case Publicado = 'publicado';
    case Vendido = 'vendido';
    case Desguace = 'desguace';
    // Se le sacó el catalizador ("Enviar a CAT"). Sale del catálogo, pero no
    // es final: después puede ir a Junk car. Solo se llega desde el botón
    // Enviar a CAT, que registra el catalizador (ver GestorCatalizador).
    case EnCat = 'en_cat';

    public function etiqueta(): string
    {
        return __(match ($this) {
            self::Comprado => 'Comprado / pendiente de revisión',
            self::EnReparacion => 'En reparación',
            self::Listo => 'Listo para la venta',
            // Pedido del cliente: se muestra como "Vendido", igual que el estado
            // final. El valor interno sigue siendo 'publicado', así que no hay
            // que tocar ningún dato. Su botón ya no cambia el estado: lleva al
            // formulario de venta (ver gestor-estado.blade.php).
            self::Publicado => 'Vendido',
            self::Vendido => 'Vendido',
            self::Desguace => 'Junk car',
            self::EnCat => 'En CAT',
        });
    }

    public function etiquetaCorta(): string
    {
        return __(match ($this) {
            self::Comprado => 'Comprado',
            self::EnReparacion => 'En reparación',
            self::Listo => 'Listo',
            self::Publicado => 'Vendido',
            self::Vendido => 'Vendido',
            self::Desguace => 'Junk car',
            self::EnCat => 'En CAT',
        });
    }

    /** Clases Tailwind para la insignia del estado. */
    public function colorBadge(): string
    {
        return match ($this) {
            self::Comprado => 'bg-orange-100 text-orange-800 ring-1 ring-orange-300',
            self::EnReparacion => 'bg-yellow-100 text-yellow-800 ring-1 ring-yellow-300',
            self::Listo => 'bg-green-100 text-green-800 ring-1 ring-green-300',
            self::Publicado => 'bg-marca-dorado/15 text-marca-dorado ring-1 ring-marca-dorado/40',
            self::Vendido => 'bg-marca-morado/20 text-marca-morado-claro ring-1 ring-marca-morado/50',
            self::Desguace => 'bg-gray-200 text-gray-700 ring-1 ring-gray-400',
            self::EnCat => 'bg-teal-100 text-teal-800 ring-1 ring-teal-300',
        };
    }

    /** Clases Tailwind para botones de acción hacia este estado. */
    public function colorBoton(): string
    {
        return match ($this) {
            self::Comprado => 'bg-orange-700 hover:bg-orange-800',
            self::EnReparacion => 'bg-yellow-700 hover:bg-yellow-800',
            self::Listo => 'bg-green-700 hover:bg-green-800',
            self::Publicado => 'bg-marca-dorado-oscuro hover:bg-[#6E4800]',
            self::Vendido => 'bg-marca-morado hover:bg-marca-morado-hover',
            self::Desguace => 'bg-gray-600 hover:bg-gray-700',
            self::EnCat => 'bg-teal-700 hover:bg-teal-800',
        };
    }

    /** Punto de color para tarjetas y listas. */
    public function colorPunto(): string
    {
        return match ($this) {
            self::Comprado => 'bg-orange-500',
            self::EnReparacion => 'bg-yellow-400',
            self::Listo => 'bg-green-500',
            self::Publicado => 'bg-marca-dorado',
            self::Vendido => 'bg-marca-morado',
            self::Desguace => 'bg-gray-500',
            self::EnCat => 'bg-teal-500',
        };
    }

    /** Estados finales: el registro queda bloqueado para todos menos Admin. */
    public function esFinal(): bool
    {
        return in_array($this, [self::Vendido, self::Desguace], true);
    }

    /** @return array<string, string> valor => etiqueta (para selects). */
    public static function opciones(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $estado) => [$estado->value => $estado->etiqueta()])
            ->all();
    }

    /**
     * Opciones del filtro por estado: valor => etiqueta.
     *
     * Publicado y Vendido se muestran los dos como "Vendido", así que en el
     * filtro van juntos bajo una sola opción. Con una opción por estado, el
     * desplegable mostraba "Vendido" dos veces y no había forma de saber cuál
     * era cuál.
     *
     * @return array<string, string>
     */
    public static function opcionesFiltro(): array
    {
        return collect(self::cases())
            ->reject(fn (self $estado) => $estado === self::Publicado)
            ->mapWithKeys(fn (self $estado) => [$estado->value => $estado->etiqueta()])
            ->all();
    }

    /**
     * Estados que trae una opción del filtro: "Vendido" trae también los
     * Publicado (ver opcionesFiltro). Un valor desconocido no trae ninguno.
     *
     * @return list<self>
     */
    public static function delFiltro(string $valor): array
    {
        $estado = self::tryFrom($valor);

        return match ($estado) {
            null => [],
            self::Publicado, self::Vendido => [self::Publicado, self::Vendido],
            default => [$estado],
        };
    }
}
