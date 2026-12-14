{{-- Color del auto con su muestra. $color es un App\Enums\ColorVehiculo.
     "Otro color" no tiene muestra: va un degradado. El valor del style sale
     del enum, nunca de lo que escribe un usuario. --}}
<span class="inline-flex items-center gap-1.5">
    @if ($color->muestra())
        <span class="w-3 h-3 rounded-full ring-1 ring-white/30 shrink-0" style="background-color: {{ $color->muestra() }}" aria-hidden="true"></span>
    @else
        <span class="w-3 h-3 rounded-full ring-1 ring-white/30 shrink-0 bg-gradient-to-br from-red-400 via-yellow-300 to-blue-500" aria-hidden="true"></span>
    @endif
    {{ $color->etiqueta() }}
</span>
