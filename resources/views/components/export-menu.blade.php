{{-- Export button for a Livewire screen that uses the ExportsTable trait: Excel, CSV and PDF of the current filtered list. --}}
@props(['formats' => ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV', 'pdf' => 'PDF'], 'label' => null])
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" class="btn-secondary" @click="open = !open" :aria-expanded="open" aria-haspopup="true" wire:loading.attr="disabled" wire:target="export">
        <x-icon name="download" class="size-4" />
        <span wire:loading.remove wire:target="export">{{ $label ?? __('Export') }}</span>
        <span wire:loading wire:target="export">{{ __('Preparing...') }}</span>
        <x-icon name="chevron-down" class="size-4 text-slate-400" />
    </button>
    <div x-show="open" x-cloak x-transition.origin.top class="absolute end-0 z-30 mt-2 w-48 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl">
        @foreach ($formats as $fmt => $name)
            <button type="button" class="menu-item" wire:click="export('{{ $fmt }}')" @click="open = false">
                <x-icon name="{{ $fmt === 'pdf' ? 'document' : 'table' }}" class="size-5 text-slate-400" /> {{ $name }}
            </button>
        @endforeach
    </div>
</div>
