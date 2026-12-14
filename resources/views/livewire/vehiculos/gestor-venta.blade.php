<div>
    @if ($venta)
        {{-- Venta cerrada --}}
        <div class="tarjeta p-4 sm:p-6 border-t-4 border-t-marca-morado">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                    <x-icono nombre="dinero" clase="w-5 h-5 text-marca-morado-claro" /> {{ __('Venta') }}
                </h3>

                @if ($this->puedeEditarCerrada() && ! $editando)
                    <div class="flex gap-2">
                        <button wire:click="editar" class="btn-secundario btn-sm">
                            <x-icono nombre="editar" clase="w-4 h-4" /> {{ __('Editar venta (Admin)') }}
                        </button>
                        <button wire:click="eliminarVenta"
                                wire:confirm="{{ __('¿Eliminar la venta? El vehículo volverá a su estado anterior.') }}"
                                class="btn-peligro btn-sm">
                            <x-icono nombre="basura" clase="w-4 h-4" /> {{ __('Eliminar venta') }}
                        </button>
                    </div>
                @endif
            </div>

            @if (! $editando)
                <dl class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-4 text-sm">
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Precio de venta') }}</dt>
                        <dd class="font-bold text-lg tabular {{ $venta->precio_venta === null ? 'text-amber-600' : 'text-slate-900' }}">
                            {{-- Sin precio no se muestra $0.00: seria mentir sobre la venta. --}}
                            {{ $venta->precio_venta === null ? __('Sin precio') : dinero($venta->precio_venta) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Fecha') }}</dt>
                        <dd class="font-semibold text-slate-900">{{ fecha($venta->fecha_venta) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Método de pago') }}</dt>
                        <dd class="font-semibold text-slate-900">{{ $venta->metodo_pago?->etiqueta() ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Comprador') }}</dt>
                        <dd class="font-semibold text-slate-900">{{ $venta->nombre_comprador ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Teléfono') }}</dt>
                        <dd>
                            @if ($venta->telefono_comprador)
                                <a href="tel:{{ $venta->telefono_comprador }}" class="font-semibold text-marca-morado hover:underline inline-flex items-center gap-1">{{ $venta->telefono_comprador }}</a>
                            @else
                                <span class="text-slate-300">—</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Correo electrónico') }}</dt>
                        <dd>
                            @if ($venta->email_comprador)
                                <a href="mailto:{{ $venta->email_comprador }}" class="font-semibold text-marca-morado hover:underline break-all">{{ $venta->email_comprador }}</a>
                            @else
                                <span class="text-slate-300">—</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Contrato') }}</dt>
                        <dd>
                            @if ($venta->contratoUrl())
                                <a href="{{ $venta->contratoUrl() }}" target="_blank" rel="noopener"
                                   class="font-semibold text-marca-morado hover:underline inline-flex items-center gap-1">
                                    <x-icono nombre="archivo" clase="w-4 h-4" />
                                    {{ $venta->contratoEsPdf() ? __('Ver PDF') : __('Ver foto') }}
                                </a>
                            @else
                                <span class="text-slate-300">—</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 text-xs">{{ __('Registrada por') }}</dt>
                        <dd class="font-semibold text-slate-900">{{ $venta->usuario?->name ?? '—' }}</dd>
                    </div>

                    @can('ver ganancias')
                        @if (! is_null($vehiculo->ganancia()))
                            <div class="col-span-2 sm:col-span-3 mt-1 bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                                <span class="text-slate-500 text-sm">{{ __('Ganancia:') }}</span>
                                <span class="font-bold text-lg tabular {{ $vehiculo->ganancia() >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                    {{ dinero($vehiculo->ganancia()) }}
                                </span>
                                <span class="text-xs text-slate-500 block sm:inline sm:ms-2">
                                    {{ __('(venta :venta − compra :compra − gastos :gastos)', ['venta' => dinero($venta->precio_venta), 'compra' => dinero($vehiculo->precio_compra), 'gastos' => dinero($vehiculo->totalGastos())]) }}
                                </span>
                            </div>
                        @endif
                    @endcan
                </dl>

                @if ($venta->notas)
                    <div class="mt-3 bg-slate-50 border border-slate-200 rounded-xl p-3.5 text-sm text-slate-700 whitespace-pre-line">{{ $venta->notas }}</div>
                @endif
            @endif

            {{-- Edición por Admin --}}
            @if ($editando)
                <form wire:submit="actualizar" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 border border-slate-200 rounded-xl p-4">
                    @include('livewire.vehiculos.partials.campos-venta')

                    <div class="sm:col-span-2 flex gap-3 justify-end">
                        <button type="button" wire:click="cancelarEdicion" class="btn-secundario btn-sm">{{ __('Cancelar') }}</button>
                        <button type="submit" class="btn-primario btn-sm">{{ __('Guardar cambios') }}</button>
                    </div>
                </form>
            @endif
        </div>
    @elseif ($this->puedeVender())
        {{-- Formulario de venta. El id es el destino del botón "Vendido" de
             la sección de estados (gestor-estado.blade.php). El margen va en
             línea y no como clase de Tailwind para no tener que recompilar
             los estilos: deja espacio a la barra superior fija al desplazar. --}}
        <div id="formulario-venta" class="tarjeta p-4 sm:p-6 border-t-4 border-t-marca-morado" style="scroll-margin-top: 5rem">
            <h3 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                <x-icono nombre="dinero" clase="w-5 h-5 text-marca-morado-claro" /> {{ __('Registrar venta') }}
            </h3>
            <p class="mt-1 text-sm text-slate-500">
                {!! __('Al guardar, el vehículo pasará a <span class="font-semibold text-marca-morado-claro">Vendido</span> y el registro quedará bloqueado (solo Admin podrá editarlo).') !!}
            </p>

            @if ($vehiculo->precio_sugerido !== null)
                <p class="mt-3 inline-flex items-center gap-2 text-sm bg-marca-dorado/10 border border-marca-dorado/30 text-marca-dorado rounded-xl px-3.5 py-2">
                    <x-icono nombre="etiqueta" clase="w-4 h-4" />
                    {{ __('Precio de catálogo:') }} <span class="font-bold tabular">{{ dinero($vehiculo->precio_sugerido) }}</span>
                </p>
            @endif

            <form wire:submit="registrar" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                @include('livewire.vehiculos.partials.campos-venta')

                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit"
                            wire:confirm="{{ __('¿Confirmar la venta? El registro quedará bloqueado.') }}"
                            class="btn-primario" wire:loading.attr="disabled">
                        <x-icono nombre="check" clase="w-5 h-5" />
                        <span wire:loading.remove wire:target="registrar">{{ __('Marcar como Vendido') }}</span>
                        <span wire:loading wire:target="registrar">{{ __('Guardando…') }}</span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
