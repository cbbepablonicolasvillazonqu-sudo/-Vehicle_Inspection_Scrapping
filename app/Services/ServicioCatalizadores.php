<?php

namespace App\Services;

use App\Enums\EstadoCatalizador;
use App\Enums\EstadoVehiculo;
use App\Models\CatalyticConverter;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Enviar a CAT": registro de los catalizadores que se le sacan a los autos.
 *
 * Lo usan la ficha del vehículo (GestorCatalizador) y la pestaña
 * Catalizadores, para que las dos hagan lo mismo: mismo historial, misma
 * auditoría y mismo manejo de la foto.
 *
 * - El primer catalizador pasa el auto a En CAT, y con eso sale del catálogo.
 *   Además se sabe que ya no tiene catalizador: se marca "sin catalizador"
 *   (el mismo dato que pide el Junk car), así no hay que volver a cargarlo.
 * - Los siguientes (un V6 tiene dos) se suman sin tocar el estado.
 * - Al eliminar el último, el auto vuelve al estado que tenía, como al
 *   eliminar un Junk car.
 */
class ServicioCatalizadores
{
    /** Desde dónde se puede enviar un auto a CAT (o sumarle otro catalizador). */
    public const ESTADOS_DE_ORIGEN = [
        EstadoVehiculo::Comprado,
        EstadoVehiculo::EnReparacion,
        EstadoVehiculo::Listo,
        EstadoVehiculo::EnCat,
    ];

    public function __construct(
        private ServicioEstadoVehiculo $estados,
        private ServicioAuditoria $auditoria,
        private ServicioFotos $fotos,
        private ServicioArchivos $archivos,
    ) {}

    /**
     * Publicado no: se muestra como "Vendido" y está en plena venta. Vendido
     * y Junk car son finales.
     */
    public function admiteEnviar(User $usuario, Vehicle $vehiculo): bool
    {
        return $usuario->can('gestionar catalizadores')
            && ! $vehiculo->trashed()
            && in_array($vehiculo->estado, self::ESTADOS_DE_ORIGEN, true);
    }

    /**
     * @param  array{modelo: string, lugar: string, fecha: string}  $datos
     */
    public function registrar(User $usuario, Vehicle $vehiculo, array $datos, ?UploadedFile $foto = null): CatalyticConverter
    {
        abort_unless($this->admiteEnviar($usuario, $vehiculo), 403);

        $columnasFoto = $this->guardarFoto($vehiculo, $foto);

        try {
            return DB::transaction(function () use ($usuario, $vehiculo, $datos, $columnasFoto) {
                $catalizador = $vehiculo->catalizadores()->create($datos + $columnasFoto + [
                    'estado' => EstadoCatalizador::Guardado,
                    'user_id' => $usuario->id,
                ]);

                $detalles = ['modelo' => $datos['modelo'], 'lugar' => $datos['lugar']];

                if ($vehiculo->estado !== EstadoVehiculo::EnCat) {
                    // Se guarda lo que había para poder deshacerlo (ver eliminar()).
                    $detalles['tenia_catalizador_antes'] = $vehiculo->tiene_catalizador;
                    $vehiculo->forceFill(['tiene_catalizador' => false])->save();

                    $this->estados->cambiar($usuario, $vehiculo, EstadoVehiculo::EnCat, 'Enviado a CAT', interno: true);
                    $this->auditoria->registrar($vehiculo, 'enviado_a_cat', $detalles, $usuario);
                } else {
                    $this->auditoria->registrar($vehiculo, 'catalizador_registrado', $detalles, $usuario);
                }

                return $catalizador;
            });
        } catch (Throwable $e) {
            // Sin registro, la foto quedaría suelta en el disco.
            $this->archivos->borrar($columnasFoto['foto_ruta'] ?? null);
            $this->archivos->borrar($columnasFoto['foto_miniatura'] ?? null);

            throw $e;
        }
    }

    /**
     * @param  array{modelo: string, lugar: string, fecha: string}  $datos
     */
    public function actualizar(User $usuario, CatalyticConverter $catalizador, array $datos, ?UploadedFile $foto = null): void
    {
        abort_unless($usuario->can('gestionar catalizadores'), 403);

        $vehiculo = $catalizador->vehiculo;
        $original = [
            'modelo' => $catalizador->modelo,
            'lugar' => $catalizador->lugar->value,
            'fecha' => $catalizador->fecha->format('Y-m-d'),
        ];
        $cambios = $this->auditoria->diferencias($original, $datos, ['modelo', 'lugar', 'fecha']);

        $anteriores = [$catalizador->foto_ruta, $catalizador->foto_miniatura];
        $columnasFoto = $foto ? $this->guardarFoto($vehiculo, $foto) : [];

        $catalizador->update($datos + $columnasFoto);

        if ($foto) {
            // La foto nueva reemplaza a la anterior.
            array_map(fn (?string $ruta) => $this->archivos->borrar($ruta), $anteriores);
            // Valores neutros (true/false): se traducen al mostrar la auditoría.
            $cambios['foto'] = ['antes' => filled($anteriores[0]), 'despues' => true];
        }

        if ($cambios !== []) {
            $this->auditoria->registrar($vehiculo, 'catalizador_editado', [
                'modelo' => $catalizador->modelo,
                'cambios' => $cambios,
            ], $usuario);
        }
    }

    public function cambiarEstado(User $usuario, CatalyticConverter $catalizador, EstadoCatalizador $nuevo): void
    {
        abort_unless($usuario->can('gestionar catalizadores'), 403);

        if ($catalizador->estado === $nuevo) {
            return;
        }

        $catalizador->update(['estado' => $nuevo]);

        $this->auditoria->registrar(
            $catalizador->vehiculo,
            $nuevo === EstadoCatalizador::Vendido ? 'catalizador_vendido' : 'catalizador_guardado',
            ['modelo' => $catalizador->modelo, 'lugar' => $catalizador->lugar->value],
            $usuario,
        );
    }

    public function eliminar(User $usuario, CatalyticConverter $catalizador): void
    {
        abort_unless($usuario->can('gestionar catalizadores'), 403);

        $vehiculo = $catalizador->vehiculo;

        DB::transaction(function () use ($usuario, $catalizador, $vehiculo) {
            $this->auditoria->registrar($vehiculo, 'catalizador_eliminado', [
                'modelo' => $catalizador->modelo,
                'lugar' => $catalizador->lugar->value,
                'estado_catalizador' => $catalizador->estado->value,
            ], $usuario);

            $catalizador->delete();

            // Era el último y el auto sigue En CAT: vuelve a donde estaba. Si
            // ya pasó a otro estado (por ejemplo, Junk car), no se toca.
            if ($vehiculo->estado === EstadoVehiculo::EnCat
                && ! $vehiculo->trashed()
                && ! $vehiculo->catalizadores()->exists()) {
                $this->estados->cambiar(
                    $usuario,
                    $vehiculo,
                    $this->estados->estadoAntesDe($vehiculo, EstadoVehiculo::EnCat),
                    'Catalizador eliminado por Admin',
                    interno: true,
                );

                // Ya no hay motivo para dar por hecho que no tiene catalizador:
                // vuelve a como estaba antes de enviarlo a CAT.
                $envio = $vehiculo->auditoria()->where('accion', 'enviado_a_cat')->latest('id')->first();

                if ($envio && is_array($envio->detalles) && array_key_exists('tenia_catalizador_antes', $envio->detalles)) {
                    $vehiculo->forceFill(['tiene_catalizador' => $envio->detalles['tenia_catalizador_antes']])->save();
                }
            }
        });

        $this->archivos->borrar($catalizador->foto_ruta);
        $this->archivos->borrar($catalizador->foto_miniatura);
    }

    /** @return array{foto_ruta?: string, foto_miniatura?: ?string, foto_nombre?: string} */
    private function guardarFoto(Vehicle $vehiculo, ?UploadedFile $foto): array
    {
        if (! $foto) {
            return [];
        }

        $guardada = $this->fotos->guardar($foto, "catalizadores/{$vehiculo->id}");

        return [
            'foto_ruta' => $guardada['ruta'],
            'foto_miniatura' => $guardada['ruta_miniatura'],
            'foto_nombre' => mb_substr($foto->getClientOriginalName(), 0, 255),
        ];
    }
}
