@php
    // Null si no hay número de WhatsApp cargado: entonces no hay botón.
    $whatsapp = enlaceWhatsappAuto($vehiculo);
@endphp

{{-- pb-24 en el celular deja lugar a la barra fija de WhatsApp --}}
<div @class(['py-6 sm:py-8 px-4 sm:px-6 lg:px-8', 'pb-28 lg:pb-8' => $whatsapp])>
    <div class="max-w-6xl mx-auto space-y-5">

        <a href="{{ route('catalogo') }}" class="enlace inline-flex items-center gap-1.5 text-sm">
            <x-icono nombre="flecha-izq" clase="w-4 h-4" /> {{ __('Volver al catálogo') }}
        </a>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            {{-- Galería --}}
            <div class="lg:col-span-3 space-y-3"
                 x-data="{ actual: 0, fotos: @js($fotos->map(fn ($f) => $f->urlCatalogo())->values()) }">
                <div class="tarjeta overflow-hidden relative aspect-[4/3] bg-black">
                    @if ($fotos->isNotEmpty())
                        <img :src="fotos[actual]" src="{{ $fotos->first()->urlCatalogo() }}"
                             alt="{{ $vehiculo->nombreCompleto() }}" class="absolute inset-0 w-full h-full object-contain bg-black">

                        @if ($fotos->count() > 1)
                            <button type="button" @click="actual = (actual - 1 + fotos.length) % fotos.length"
                                    class="absolute left-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/60 text-white grid place-items-center ring-1 ring-white/10 hover:bg-marca-morado/80"
                                    aria-label="{{ __('Foto anterior') }}">‹</button>
                            <button type="button" @click="actual = (actual + 1) % fotos.length"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/60 text-white grid place-items-center ring-1 ring-white/10 hover:bg-marca-morado/80"
                                    aria-label="{{ __('Foto siguiente') }}">›</button>
                            <span class="absolute bottom-2 right-2 bg-black/70 text-white text-xs font-semibold px-2 py-0.5 rounded-md tabular"
                                  x-text="(actual + 1) + ' / ' + fotos.length"></span>
                        @endif
                    @else
                        <div class="absolute inset-0 grid place-items-center text-marca-borde">
                            <x-icono nombre="sin-foto" clase="w-16 h-16" />
                        </div>
                    @endif
                </div>

                @if ($fotos->count() > 1)
                    <div class="grid grid-cols-5 sm:grid-cols-6 gap-2">
                        @foreach ($fotos as $i => $foto)
                            <button type="button" @click="actual = {{ $i }}"
                                    class="relative aspect-square rounded-lg overflow-hidden bg-black ring-2 transition"
                                    :class="actual === {{ $i }} ? 'ring-marca-morado' : 'ring-transparent hover:ring-marca-borde'"
                                    aria-label="{{ __('Ver foto :n', ['n' => $i + 1]) }}">
                                <img src="{{ $foto->urlMiniaturaCatalogo() }}" alt="" loading="lazy" decoding="async"
                                     class="absolute inset-0 w-full h-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Datos --}}
            <div class="lg:col-span-2">
                <div class="tarjeta p-5 space-y-4">
                    <h1 class="text-2xl font-extrabold tracking-tight text-white">{{ $vehiculo->nombreCompleto() }}</h1>

                    <div class="font-extrabold tabular {{ $vehiculo->precio_sugerido !== null ? 'text-3xl text-marca-dorado' : 'text-xl text-marca-plata' }}">
                        {{ $vehiculo->precio_sugerido !== null ? dinero($vehiculo->precio_sugerido) : __('Consultar precio') }}
                    </div>

                    <dl class="divide-y divide-marca-borde text-sm">
                        <div class="flex justify-between py-2">
                            <dt class="text-marca-plata">{{ __('Año') }}</dt>
                            <dd class="font-semibold tabular">{{ $vehiculo->anio }}</dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-marca-plata">{{ __('Marca') }}</dt>
                            <dd class="font-semibold">{{ $vehiculo->marca }}</dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-marca-plata">{{ __('Modelo') }}</dt>
                            <dd class="font-semibold">{{ $vehiculo->modelo }}</dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-marca-plata">{{ __('Millas') }}</dt>
                            <dd class="font-semibold tabular">{{ $vehiculo->millas !== null ? number_format($vehiculo->millas) : '—' }}</dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-marca-plata">{{ __('Color') }}</dt>
                            <dd class="font-semibold">
                                @if ($vehiculo->color)
                                    @include('livewire.catalogo.partials.color', ['color' => $vehiculo->color])
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    </dl>

                    @if ($whatsapp)
                        {{-- En pantallas grandes va acá; en el celular, fijo abajo. --}}
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn-primario w-full hidden lg:inline-flex">
                            <x-icono nombre="whatsapp" clase="w-5 h-5" /> {{ __('Escribirme por WhatsApp') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($whatsapp)
        <div class="lg:hidden fixed bottom-0 inset-x-0 z-40 border-t border-marca-borde bg-marca-negro/95 backdrop-blur px-4 pt-3"
             style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));">
            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn-primario w-full">
                <x-icono nombre="whatsapp" clase="w-5 h-5" /> {{ __('Escribirme por WhatsApp') }}
            </a>
        </div>
    @endif
</div>
