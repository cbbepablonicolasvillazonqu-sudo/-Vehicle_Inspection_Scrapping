{{-- Paginación del catálogo público, con los colores del tema oscuro.
     La de Livewire es clara. Anterior / Página X de Y / Siguiente: cómoda en
     el celular, que es donde más se abre el link. --}}
@php
    $subir = "(\$el.closest('body') || document.querySelector('body')).scrollIntoView()";
@endphp

<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="{{ __('Paginación') }}" class="flex items-center justify-between gap-3">
            @if ($paginator->onFirstPage())
                <span class="btn-secundario btn-sm opacity-40 cursor-default" aria-disabled="true">‹ {{ __('Anterior') }}</span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $subir }}"
                        wire:loading.attr="disabled" class="btn-secundario btn-sm">
                    ‹ {{ __('Anterior') }}
                </button>
            @endif

            <span class="text-sm text-marca-plata tabular">
                {{ __('Página :actual de :total', ['actual' => $paginator->currentPage(), 'total' => $paginator->lastPage()]) }}
            </span>

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $subir }}"
                        wire:loading.attr="disabled" class="btn-secundario btn-sm">
                    {{ __('Siguiente') }} ›
                </button>
            @else
                <span class="btn-secundario btn-sm opacity-40 cursor-default" aria-disabled="true">{{ __('Siguiente') }} ›</span>
            @endif
        </nav>
    @endif
</div>
