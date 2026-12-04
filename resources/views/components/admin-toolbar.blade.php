@props(['search' => null, 'placeholder' => null, 'filters' => null])

{{--
    The filter rows above an admin table (A4, P5-R41). The first row holds the search when the page has one (`search` names the Livewire
    property it fills, debounced, kept in the query string by the page) and, after it from the left, the page's dropdowns and checkboxes
    (`filters`). The second row holds its status tabs (the slot). It sits straight on the page, with no card behind it (no fill, border or
    padding), so its edges line up with the table under it.
--}}
<div {{ $attributes->class('flex flex-col gap-3') }}>
    @if ($search || $filters?->isNotEmpty())
        <div data-test="admin-toolbar-main" class="flex flex-wrap items-center gap-x-4 gap-y-3">
            @if ($search)
                <flux:input
                    class="w-full sm:w-auto sm:max-w-72 sm:min-w-48 sm:flex-1"
                    type="search"
                    icon="magnifying-glass"
                    icon:variant="outline"
                    wire:model.live.debounce.300ms="{{ $search }}"
                    :placeholder="$placeholder"
                    :aria-label="$placeholder ?? __('Search')"
                    data-test="admin-search"
                />
            @endif

            @if ($filters?->isNotEmpty())
                <div data-test="admin-filters" class="flex w-full flex-wrap items-center justify-start gap-x-4 gap-y-3 sm:w-auto">
                    {{ $filters }}
                </div>
            @endif
        </div>
    @endif

    @if ($slot->isNotEmpty())
        <div data-test="admin-toolbar-tabs" class="flex flex-wrap items-center gap-x-4 gap-y-3">
            {{ $slot }}
        </div>
    @endif
</div>
