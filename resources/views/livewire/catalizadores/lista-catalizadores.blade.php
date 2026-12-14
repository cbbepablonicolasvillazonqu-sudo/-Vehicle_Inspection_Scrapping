<div class="py-6 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto space-y-4">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2">
                    <x-icono nombre="catalizador" clase="w-5 h-5 text-teal-600" /> {{ __('Catalizadores') }}
                </h2>
                <p class="text-sm text-slate-500">
                    {{ trans_choice(':n catalizador guardado|:n catalizadores guardados', $guardados, ['n' => $guardados]) }}
                </p>
            </div>

            {{-- El Excel trae todo el registro, sin los filtros de la pantalla. --}}
            <a href="{{ route('exportar.catalizadores') }}"
               class="btn-secundario btn-sm text-green-700 border-green-200 hover:bg-green-50">
                <x-icono nombre="descargar" clase="w-4 h-4" /> {{ __('Descargar Excel') }}
            </a>
        </div>

        {{-- Búsqueda y filtros --}}
        <div class="tarjeta p-3 grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="sm:col-span-2 relative">
                <x-icono nombre="buscar" clase="w-5 h-5 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="search"
                       wire:model.live.debounce.250ms="busqueda"
                       placeholder="{{ __('Buscar por modelo del catalizador o por el auto…') }}"
                       aria-label="{{ __('Buscar por modelo del catalizador o por el auto…') }}"
                       class="campo pl-10">
            </div>
            <select wire:model.live="filtroEstado" class="campo" aria-label="{{ __('Estado') }}">
                <option value="">{{ __('Todos los estados') }}</option>
                @foreach ($estados as $valor => $etiqueta)
                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                @endforeach
            </select>
            <select wire:model.live="filtroLugar" class="campo" aria-label="{{ __('Lugar') }}">
                <option value="">{{ __('Todos los lugares') }}</option>
                @foreach ($lugares as $valor => $etiqueta)
                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>

        {{-- Registro --}}
        <div class="tarjeta overflow-hidden">
            @if ($catalizadores->isEmpty())
                <div class="p-8 text-center text-sm text-slate-500">
                    @if ($busqueda !== '' || $filtroEstado !== '' || $filtroLugar !== '')
                        {{ __('Ningún catalizador coincide con la búsqueda.') }}
                        <button type="button" wire:click="limpiarFiltros" class="ms-1 font-semibold text-marca-morado hover:underline">{{ __('Limpiar filtros') }}</button>
                    @else
                        {{ __('Todavía no hay catalizadores. Se registran desde la ficha del vehículo, con «Enviar a CAT».') }}
                    @endif
                </div>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($catalizadores as $cat)
                        <li class="p-3 sm:p-4 flex flex-wrap items-center gap-3 sm:gap-4" wire:key="cat-{{ $cat->id }}">
                            @if ($cat->urlMiniatura())
                                <a href="{{ $cat->urlFoto() }}" target="_blank" rel="noopener" class="shrink-0">
                                    <img src="{{ $cat->urlMiniatura() }}" alt="{{ __('Foto del catalizador') }}"
                                         class="w-16 h-16 rounded-lg object-cover ring-1 ring-slate-200" loading="lazy">
                                </a>
                            @else
                                <span class="shrink-0 grid place-items-center w-16 h-16 rounded-lg bg-slate-100 text-slate-300">
                                    <x-icono nombre="catalizador" clase="w-7 h-7" />
                                </span>
                            @endif

                            <div class="flex-1 min-w-[12rem]">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-slate-900">{{ $cat->modelo }}</span>
                                    <span class="chip {{ $cat->estado->colorBadge() }}">{{ $cat->estado->etiqueta() }}</span>
                                </div>
                                <div class="text-sm text-slate-600 mt-0.5">
                                    {{ __('De:') }}
                                    @if ($cat->vehiculo && ! $cat->vehiculo->trashed())
                                        <a href="{{ route('vehiculos.ficha', $cat->vehiculo) }}" class="font-semibold text-marca-morado hover:underline">{{ $cat->vehiculo->nombreCompleto() }}</a>
                                    @else
                                        <span class="font-semibold">{{ $cat->vehiculo?->nombreCompleto() ?? '—' }}</span>
                                        <span class="text-xs text-slate-500">({{ __('vehículo eliminado') }})</span>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 mt-0.5">
                                    {{ $cat->lugar->etiqueta() }} · {{ $cat->fecha->format('d/m/Y') }} · {{ $cat->usuario?->name ?? __('Sistema') }}
                                </div>
                            </div>

                            @if ($cat->estado === \App\Enums\EstadoCatalizador::Guardado)
                                <button type="button" wire:click="cambiarEstado({{ $cat->id }}, 'vendido')"
                                        wire:confirm="{{ __('¿Marcar este catalizador como vendido?') }}"
                                        class="btn-secundario btn-sm">{{ __('Marcar vendido') }}</button>
                            @else
                                <button type="button" wire:click="cambiarEstado({{ $cat->id }}, 'guardado')"
                                        wire:confirm="{{ __('¿Volver a marcar este catalizador como guardado?') }}"
                                        class="btn-secundario btn-sm">{{ __('Volver a guardado') }}</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div>{{ $catalizadores->links() }}</div>
    </div>
</div>
