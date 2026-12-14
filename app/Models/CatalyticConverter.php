<?php

namespace App\Models;

use App\Enums\EstadoCatalizador;
use App\Enums\LugarCatalizador;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catalizador que se le sacó a un auto ("Enviar a CAT"): de qué auto salió,
 * su modelo, dónde se guarda, cuándo, una foto y si ya se vendió.
 */
class CatalyticConverter extends Model
{
    use HasFactory;

    protected $fillable = [
        'vehicle_id',
        'modelo',
        'lugar',
        'fecha',
        'estado',
        'foto_ruta',
        'foto_miniatura',
        'foto_nombre',
        'user_id',
    ];

    protected $attributes = [
        'estado' => 'guardado',
    ];

    protected function casts(): array
    {
        return [
            'lugar' => LugarCatalizador::class,
            'estado' => EstadoCatalizador::class,
            'fecha' => 'date',
        ];
    }

    /**
     * El auto de origen, aunque se haya borrado: el registro de catalizadores
     * tiene que seguir diciendo de dónde salió cada uno.
     */
    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** La foto, por la ruta con sesión y permiso (nunca el disco directo). */
    public function urlFoto(): ?string
    {
        return $this->foto_ruta ? route('archivos.catalizador', $this, absolute: false) : null;
    }

    /** La versión chica, para la tabla. Sin miniatura, la foto entera. */
    public function urlMiniatura(): ?string
    {
        if (! $this->foto_ruta) {
            return null;
        }

        return $this->foto_miniatura
            ? route('archivos.catalizador', ['catalizador' => $this, 'tam' => 'mini'], absolute: false)
            : $this->urlFoto();
    }
}
