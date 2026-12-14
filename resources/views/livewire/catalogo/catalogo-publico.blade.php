@php
    // Enlace general (sin auto): null si no hay número de WhatsApp cargado.
    $whatsapp = enlaceWhatsapp();
@endphp

<div class="py-6 sm:py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto space-y-5">

        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">{{ __('Autos en venta') }}</h1>
            <p class="mt-1 text-marca-plata">
                {{ __('Precios y millas actualizados.') }}
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="enlace inline-flex items-center gap-1">
                        <x-icono nombre="whatsapp" clase="w-4 h-4" /> {{ __('Escríbenos para más información.') }}
                    </a>
                @else
                    {{ __('Escríbenos para más información.') }}
                @endif
            </p>
        </div>

        {{-- Arriba búsqueda y orden; después modelo, color y millas; abajo
             precio y año. En el celular, precio y año van de a dos por fila (de a
             uno si la pantalla tiene menos de 360 px: no entran). --}}
        <div class="tarjeta p-3 grid grid-cols-1 min-[360px]:grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="min-[360px]:col-span-2 lg:col-span-3 relative">
                <x-icono nombre="buscar" clase="w-5 h-5 text-marca-plata/70 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="search"
                       wire:model.live.debounce.300ms="busqueda"
                       placeholder="{{ __('Buscar marca, modelo o año…') }}"
                       aria-label="{{ __('Buscar marca, modelo o año…') }}"
                       class="campo pl-10 pr-10">
                <span wire:loading wire:target="busqueda"
                      class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-medium text-marca-morado-claro">
                    {{ __('Buscando…') }}
                </span>
            </div>
            <div class="min-[360px]:col-span-2 lg:col-span-1">
                <select wire:model.live="orden" class="campo" aria-label="{{ __('Ordenar') }}">
                    <option value="recientes">{{ __('Más recientes') }}</option>
                    <option value="precio_asc">{{ __('Precio: menor a mayor') }}</option>
                    <option value="precio_desc">{{ __('Precio: mayor a menor') }}</option>
                    <option value="millas_asc">{{ __('Menos millas') }}</option>
                </select>
            </div>

            <div class="min-[360px]:col-span-2">
                <select wire:model.live="modelo" class="campo" aria-label="{{ __('Modelo') }}">
                    <option value="">{{ __('Todos los modelos') }}</option>
                    @foreach ($modelos as $valor => $etiqueta)
                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            {{-- En el celular, color y millas van a lo ancho: de a dos se cortaba
                 "Todos los colores" y "Cualquier millaje". --}}
            <div class="min-[360px]:col-span-2 sm:col-span-1">
                <select wire:model.live="color" class="campo" aria-label="{{ __('Color') }}">
                    <option value="">{{ __('Todos los colores') }}</option>
                    @foreach ($colores as $opcion)
                        <option value="{{ $opcion->value }}">{{ $opcion->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-[360px]:col-span-2 sm:col-span-1">
                <select wire:model.live="millasMax" class="campo" aria-label="{{ __('Millas') }}">
                    <option value="">{{ __('Cualquier millaje') }}</option>
                    @foreach (\App\Livewire\Catalogo\CatalogoPublico::TOPES_MILLAS as $tope)
                        <option value="{{ $tope }}">{{ __('Hasta :n millas', ['n' => number_format($tope)]) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-marca-plata/70 pointer-events-none">$</span>
                <input type="number" min="0" step="100" inputmode="numeric"
                       wire:model.live.debounce.500ms="precioMin"
                       placeholder="{{ __('Precio desde') }}"
                       aria-label="{{ __('Precio desde') }}"
                       class="campo pl-7 tabular">
            </div>
            <div class="relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-marca-plata/70 pointer-events-none">$</span>
                <input type="number" min="0" step="100" inputmode="numeric"
                       wire:model.live.debounce.500ms="precioMax"
                       placeholder="{{ __('Precio hasta') }}"
                       aria-label="{{ __('Precio hasta') }}"
                       class="campo pl-7 tabular">
            </div>
            <div>
                <select wire:model.live="anioDesde" class="campo tabular" aria-label="{{ __('Año desde') }}">
                    <option value="">{{ __('Año desde') }}</option>
                    @foreach ($anios as $anio)
                        <option value="{{ $anio }}">{{ __('Desde :anio', ['anio' => $anio]) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <select wire:model.live="anioHasta" class="campo tabular" aria-label="{{ __('Año hasta') }}">
                    <option value="">{{ __('Año hasta') }}</option>
                    @foreach ($anios as $anio)
                        <option value="{{ $anio }}">{{ __('Hasta :anio', ['anio' => $anio]) }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 -mt-1 text-sm text-marca-plata">
            <span class="tabular">{{ trans_choice(':n auto disponible|:n autos disponibles', $vehiculos->total(), ['n' => $vehiculos->total()]) }}</span>
            @if ($this->hayFiltros())
                <button type="button" wire:click="limpiarFiltros" class="enlace">
                    {{ __('Limpiar filtros') }}
                </button>
            @endif
        </div>

        {{-- Tarjetas. El título es el enlace a la ficha y cubre toda la tarjeta
             (after:inset-0); el botón de WhatsApp queda por encima. Un <a>
             dentro de otro <a> no es HTML válido. --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            @forelse ($vehiculos as $vehiculo)
                <article class="tarjeta-interactiva relative overflow-hidden flex flex-col" wire:key="cat-{{ $vehiculo->id }}">

                    <div class="relative aspect-[4/3] bg-black">
                        @if ($vehiculo->fotoPortada)
                            <img src="{{ $vehiculo->fotoPortada->urlMiniaturaCatalogo() }}" alt="{{ $vehiculo->nombreCompleto() }}"
                                 loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover">
                        @else
                            <div class="absolute inset-0 grid place-items-center text-marca-borde">
                                <x-icono nombre="sin-foto" clase="w-12 h-12" />
                            </div>
                        @endif
                    </div>

                    <div class="p-4 flex-1 flex flex-col">
                        <h2 class="font-bold text-white leading-tight">
                            <a href="{{ route('catalogo.ficha', $vehiculo->id) }}"
                               class="after:absolute after:inset-0 after:rounded-2xl focus:outline-none focus-visible:after:ring-2 focus-visible:after:ring-marca-morado-claro">{{ $vehiculo->nombreCompleto() }}</a>
                        </h2>

                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-marca-plata tabular">
                            <span class="inline-flex items-center gap-1">
                                <x-icono nombre="velocimetro" clase="w-4 h-4" />
                                {{ $vehiculo->millas !== null ? number_format($vehiculo->millas).' '.__('millas') : __('Millas no disponibles') }}
                            </span>
                            @if ($vehiculo->color)
                                @include('livewire.catalogo.partials.color', ['color' => $vehiculo->color])
                            @endif
                        </div>

                        <div class="mt-auto pt-3 flex items-end justify-between gap-2">
                            <div class="font-extrabold tabular {{ $vehiculo->precio_sugerido !== null ? 'text-xl text-marca-dorado' : 'text-base text-marca-plata' }}">
                                {{ $vehiculo->precio_sugerido !== null ? dinero($vehiculo->precio_sugerido) : __('Consultar precio') }}
                            </div>

                            @if ($enlace = enlaceWhatsappAuto($vehiculo))
                                <a href="{{ $enlace }}" target="_blank" rel="noopener"
                                   class="relative z-10 btn-primario btn-sm !px-3 shrink-0"
                                   aria-label="{{ __('Escribirme por WhatsApp sobre el :auto', ['auto' => $vehiculo->nombreCompleto()]) }}">
                                    <x-icono nombre="whatsapp" clase="w-4 h-4" /> WhatsApp
                                </a>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="col-span-full tarjeta p-10 text-center">
                    <x-icono nombre="vehiculo" clase="w-12 h-12 mx-auto text-marca-borde" />
                    <p class="mt-3 text-marca-plata">
                        {{ $this->hayFiltros() ? __('Ningún auto coincide con la búsqueda.') : __('No hay autos disponibles por ahora.') }}
                    </p>
                </div>
            @endforelse
        </div>

        <div>{{ $vehiculos->links('livewire.catalogo.paginacion') }}</div>
    </div>
</div>
