@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm estado-ok']) }}>
        {{ $status }}
    </div>
@endif
