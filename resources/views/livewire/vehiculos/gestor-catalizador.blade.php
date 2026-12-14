{{-- "Enviar a CAT" y catalizadores del auto (solo Admin). El botón del
     encabezado de la ficha manda el evento abrir-cat y baja hasta acá. --}}
<div>
    @if ($this->puedeGestionar() && ($catalizadores->isNotEmpty() || $this->puedeEnviar()))
        <div id="formulario-cat" class="tarjeta p-4 sm:p-6 border-t-4 border-t-teal-600" style="scroll-margin-top: 5rem"
             x-data="{ abierto: false }"
             x-on:abrir-cat.window="abierto = true; $nextTick(() => $el.querySelector('#cat_modelo')?.focus({ preventScroll: true }))">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                    <x-icono nombre="catalizador" clase="w-5 h-5 text-teal-600" /> {{ __('Catalizadores (CAT)') }}
                </h3>
                @if ($catalizadores->isNotEmpty())
                    <a href="{{ route('catalizadores.index') }}" class="text-sm font-semibold text-marca-morado hover:underline">
                        {{ __('Ver todos los catalizadores') }}
                    </a>
                @endif
            </div>

            {{-- Ya se sabe que no tiene catalizador: lo natural es mandarlo a Junk car. --}}
            @if ($vehiculo->estado === \App\Enums\EstadoVehiculo::EnCat && auth()->user()->can('registrar desguace') && ! $vehiculo->desguace)
                <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-slate-300 bg-slate-50 p-3.5">
                    <p class="flex-1 min-w-[12rem] text-sm text-slate-700">
                        <strong>{{ __('Sin catalizador.') }}</strong> {{ __('Este vehículo ya no lo tiene: puedes enviarlo a Junk car.') }}
                    </p>
                    <button type="button" data-lleva-a="formulario-junk"
                            x-on:click="$dispatch('abrir-junk'); document.getElementById('formulario-junk')?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                            class="btn bg-slate-700 text-white hover:bg-slate-800 focus:ring-slate-500 btn-sm">
                        <x-icono nombre="engranaje" clase="w-4 h-4" /> {{ __('Enviar a Junk car') }}
                    </button>
                </div>
            @endif

            {{-- Catalizadores ya registrados --}}
            @if ($catalizadores->isNotEmpty())
                <ul class="mt-4 divide-y divide-slate-100">
                    @foreach ($catalizadores as $cat)
                        <li class="py-3 flex flex-wrap items-start gap-3" wire:key="cat-{{ $cat->id }}">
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

                            <div class="flex-1 min-w-[10rem] text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-slate-900">{{ $cat->modelo }}</span>
                                    <span class="chip {{ $cat->estado->colorBadge() }}">{{ $cat->estado->etiqueta() }}</span>
                                </div>
                                <div class="text-slate-500 mt-0.5">
                                    {{ $cat->lugar->etiqueta() }} · {{ $cat->fecha->format('d/m/Y') }}
                                </div>
                                <div class="text-xs text-slate-500 mt-0.5">
                                    {{ __('Registrado por') }} {{ $cat->usuario?->name ?? __('Sistema') }}
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                @if ($cat->estado === \App\Enums\EstadoCatalizador::Guardado)
                                    <button type="button" wire:click="cambiarEstado({{ $cat->id }}, 'vendido')"
                                            wire:confirm="{{ __('¿Marcar este catalizador como vendido?') }}"
                                            class="btn-secundario btn-sm">{{ __('Marcar vendido') }}</button>
                                @else
                                    <button type="button" wire:click="cambiarEstado({{ $cat->id }}, 'guardado')"
                                            wire:confirm="{{ __('¿Volver a marcar este catalizador como guardado?') }}"
                                            class="btn-secundario btn-sm">{{ __('Volver a guardado') }}</button>
                                @endif
                                <button type="button" wire:click="editar({{ $cat->id }})"
                                        x-on:click="abierto = true"
                                        class="btn-secundario btn-sm" aria-label="{{ __('Editar') }}">
                                    <x-icono nombre="editar" clase="w-4 h-4" />
                                </button>
                                <button type="button" wire:click="eliminar({{ $cat->id }})"
                                        wire:confirm="{{ $catalizadores->count() === 1 && $vehiculo->estado === \App\Enums\EstadoVehiculo::EnCat
                                            ? __('¿Eliminar este catalizador? Es el único: el vehículo volverá a su estado anterior.')
                                            : __('¿Eliminar este catalizador?') }}"
                                        class="btn-peligro btn-sm" aria-label="{{ __('Eliminar') }}">
                                    <x-icono nombre="basura" clase="w-4 h-4" />
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            {{-- Formulario: editar uno, o registrar uno nuevo --}}
            @if ($editandoId || $this->puedeEnviar())
                <div class="mt-4">
                    @unless ($editandoId)
                        <button type="button" @click="abierto = !abierto"
                                class="w-full flex items-center justify-between text-left rounded-xl px-3 py-2.5 bg-teal-50 text-teal-900 font-semibold hover:bg-teal-100 transition">
                            <span class="flex items-center gap-2">
                                <x-icono nombre="mas" clase="w-4 h-4" />
                                {{ $vehiculo->estado === \App\Enums\EstadoVehiculo::EnCat ? __('Agregar otro catalizador') : __('Enviar a CAT') }}
                            </span>
                            <span class="transition" :class="abierto && 'rotate-180'">▾</span>
                        </button>
                    @endunless

                    <form wire:submit="{{ $editandoId ? 'actualizar' : 'registrar' }}"
                          @if (! $editandoId) x-show="abierto" x-collapse.duration.200ms style="display: none;" @endif
                          class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 border border-slate-200 rounded-xl p-4">

                        @if ($editandoId)
                            <p class="sm:col-span-2 text-sm font-semibold text-slate-700">{{ __('Editar catalizador') }}</p>
                        @elseif ($vehiculo->estado !== \App\Enums\EstadoVehiculo::EnCat)
                            <p class="sm:col-span-2 text-sm text-slate-600">
                                {{ __('El vehículo pasa a «En CAT» y sale del catálogo de venta.') }}
                            </p>
                        @endif

                        <div>
                            <x-input-label for="cat_modelo" :value="__('Modelo del catalizador *')" />
                            <x-text-input id="cat_modelo" type="text" maxlength="80" class="mt-1 block w-full" wire:model="modelo" />
                            <x-input-error :messages="$errors->get('modelo')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="cat_lugar" :value="__('Lugar donde se guarda *')" />
                            <select id="cat_lugar" wire:model="lugar" class="campo mt-1">
                                <option value="">{{ __('— Elegir —') }}</option>
                                @foreach ($lugares as $valor => $etiqueta)
                                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('lugar')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="cat_fecha" :value="__('Fecha *')" />
                            <x-text-input id="cat_fecha" type="date" class="mt-1 block w-full" wire:model="fecha" max="{{ now()->format('Y-m-d') }}" />
                            <x-input-error :messages="$errors->get('fecha')" class="mt-2" />
                        </div>

                        <div>
                            <span class="etiqueta-campo block font-medium text-sm">{{ $editandoId ? __('Cambiar foto') : __('Foto') }}</span>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <label class="btn-secundario btn-sm cursor-pointer">
                                    <input type="file" wire:model="foto" accept="image/*" capture="environment" class="sr-only">
                                    <x-icono nombre="camara" clase="w-4 h-4" /> {{ __('Tomar foto') }}
                                </label>
                                <label class="btn-secundario btn-sm cursor-pointer">
                                    <input type="file" wire:model="foto" accept="image/*" class="sr-only">
                                    <x-icono nombre="mas" clase="w-4 h-4" /> {{ __('Elegir de la galería') }}
                                </label>
                            </div>
                            <p class="text-sm text-marca-morado font-medium mt-2" wire:loading wire:target="foto">{{ __('Cargando archivo…') }}</p>
                            @if ($foto && ! $errors->has('foto'))
                                <p class="mt-2 text-sm text-slate-600 flex items-center gap-2">
                                    <span class="truncate max-w-[14rem]">{{ $foto->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="quitarFoto" class="text-red-600 font-semibold hover:underline">{{ __('Quitar') }}</button>
                                </p>
                            @endif
                            <x-input-error :messages="$errors->get('foto')" class="mt-2" />
                        </div>

                        <div class="sm:col-span-2 flex flex-wrap gap-3 justify-end">
                            @if ($editandoId)
                                <button type="button" wire:click="cancelarEdicion" class="btn-secundario btn-sm">{{ __('Cancelar') }}</button>
                                <button type="submit" wire:loading.attr="disabled" class="btn-primario btn-sm">{{ __('Guardar cambios') }}</button>
                            @elseif ($vehiculo->estado === \App\Enums\EstadoVehiculo::EnCat)
                                <button type="submit" wire:loading.attr="disabled" class="btn bg-teal-700 text-white hover:bg-teal-800 focus:ring-teal-500">
                                    <x-icono nombre="catalizador" clase="w-5 h-5" /> {{ __('Agregar catalizador') }}
                                </button>
                            @else
                                <button type="submit" wire:loading.attr="disabled"
                                        wire:confirm="{{ __('¿Enviar este vehículo a CAT? Saldrá del catálogo de venta.') }}"
                                        class="btn bg-teal-700 text-white hover:bg-teal-800 focus:ring-teal-500">
                                    <x-icono nombre="catalizador" clase="w-5 h-5" /> {{ __('Confirmar envío a CAT') }}
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @endif
</div>
