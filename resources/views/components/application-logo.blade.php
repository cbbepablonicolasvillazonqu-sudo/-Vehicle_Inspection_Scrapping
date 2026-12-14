{{-- La "U" del logo de The Underground Auto, con fondo transparente. Va sobre
     una baldosa oscura: el plateado no se ve sobre blanco. El logo completo
     es public/marca/logo.webp (lo generan scripts/generar-iconos.php). --}}
<img src="{{ asset('marca/u.webp') }}" alt="" {{ $attributes->merge(['class' => 'object-contain']) }}>
