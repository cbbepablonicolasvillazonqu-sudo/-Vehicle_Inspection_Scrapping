@props(['value'])

{{-- .etiqueta-campo (app.css) cambia de color dentro del tema oscuro del login. --}}
<label {{ $attributes->merge(['class' => 'etiqueta-campo']) }}>
    {{ $value ?? $slot }}
</label>
