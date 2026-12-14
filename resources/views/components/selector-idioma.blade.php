@props(['align' => 'center', 'oscuro' => false])

{{-- Selector de idioma ES | EN. Enlaces GET que vuelven a la página actual.
     Sin aria-label: el nombre accesible es el texto visible (ES/EN) más el
     nombre del idioma, en ese idioma (lang), solo para lectores; hreflang
     le dice al lector de pantalla en qué idioma leerlo. --}}
@php
    $actual = app()->getLocale();
    $idiomas = ['es' => 'ES', 'en' => 'EN'];
@endphp

<div {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full bg-slate-100 p-0.5 text-xs font-bold']) }}>
    @foreach ($idiomas as $codigo => $etiqueta)
        <a href="{{ route('idioma.cambiar', $codigo) }}"
           hreflang="{{ $codigo }}"
           @class([
               'px-2.5 py-1 rounded-full transition',
               'bg-white text-marca-morado shadow-sm' => $actual === $codigo,
               'text-slate-200 hover:text-white' => $actual !== $codigo && $oscuro,
               'text-slate-600 hover:text-slate-800' => $actual !== $codigo && ! $oscuro,
           ])>
            {{ $etiqueta }}<span class="sr-only" lang="{{ $codigo }}"> ({{ $codigo === 'es' ? 'Español' : 'English' }})</span>
        </a>
    @endforeach
</div>
