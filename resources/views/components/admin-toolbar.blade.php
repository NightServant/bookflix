@props(['search' => null, 'placeholder' => null])

{{--
    The filter row above an admin table (A4): the search first when the page has one (`search` names the Livewire property it fills, debounced,
    kept in the query string by the page), then the page's tabs and dropdowns in the slot. It sits straight on the page, with no card behind it
    (no fill, border or padding), so its edges line up with the table under it.
--}}
<div {{ $attributes->class('flex flex-wrap items-center gap-x-4 gap-y-3') }}>
    @if ($search)
        <flux:input
            class="w-full sm:max-w-xs"
            type="search"
            icon="magnifying-glass"
            icon:variant="outline"
            wire:model.live.debounce.300ms="{{ $search }}"
            :placeholder="$placeholder"
            :aria-label="$placeholder ?? __('Search')"
            data-test="admin-search"
        />
    @endif

    {{ $slot }}
</div>
