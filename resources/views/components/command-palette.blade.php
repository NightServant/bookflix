@props(['label' => null])

{{--
    The search palette: a trigger button, plus ⌘K / Ctrl-K from anywhere on the page, opens a modal dialog (@alpinejs/ui dialog,
    focus trapped, Escape closes) holding a combobox over the Livewire search results (`command-palette-results`).
    The card is one piece: a header row (search icon, borderless field, the 44px close button), a hairline, then the results
    (see `command-palette-results`, which owns the row so the field and its close button share it).
    Escape closes the result list first, then the dialog. Closing returns focus to whatever opened it.
    The app header renders it for every signed-in page.
--}}
<div
    x-data="{ open: false }"
    @keydown.window.prevent.meta.k="open = true"
    @keydown.window.prevent.ctrl.k="open = true"
    @palette-close="open = false"
    {{ $attributes }}
>
    <button
        type="button"
        @click="open = true"
        aria-haspopup="dialog"
        aria-keyshortcuts="Control+K Meta+K"
        aria-label="{{ $label ?? __('Search') }}"
        class="focus-ring inline-flex h-10 items-center gap-2 rounded-control border border-hairline bg-surface-input px-3 text-meta text-ink-subtle hover:border-border-input hover:text-ink"
    >
        <flux:icon name="magnifying-glass" class="size-4" />
        <span class="sr-only md:not-sr-only">{{ $label ?? __('Search') }}</span>
        <kbd x-text="/Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘K' : 'Ctrl K'" class="hidden rounded-control border border-hairline px-1.5 text-legal leading-5 text-ink-subtle sm:inline" aria-hidden="true">⌘K</kbd>
    </button>

    <div
        x-dialog
        x-model="open"
        style="display: none"
        class="fixed inset-0 z-50 flex items-start justify-center p-4 sm:pt-24"
    >
        <div
            x-dialog:overlay
            x-transition:enter="transition-opacity duration-(--motion-base) ease-out-bookflix"
            x-transition:enter-start="opacity-0"
            x-transition:leave="transition-opacity duration-(--motion-fast) ease-out-bookflix"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 bg-canvas/80"
        ></div>

        <div
            x-dialog:panel
            x-transition:enter="transition-[opacity,scale] duration-(--motion-slow) ease-out-bookflix"
            x-transition:enter-start="scale-95 opacity-0"
            x-transition:leave="transition-[opacity,scale] duration-(--motion-fast) ease-out-bookflix"
            x-transition:leave-end="scale-95 opacity-0"
            data-palette-panel
            class="relative w-full max-w-2xl overflow-hidden rounded-card border border-hairline bg-surface-card shadow-overlay"
        >
            <h2 x-dialog:title class="sr-only">{{ __('Search the Library') }}</h2>
            <p x-dialog:description class="sr-only">{{ __('Type to search. Use the arrow keys to choose a result and Enter to open it.') }}</p>

            <livewire:command-palette-results />
        </div>
    </div>
</div>
