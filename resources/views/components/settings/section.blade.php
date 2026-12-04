@props(['id', 'title', 'description' => null])

{{--
    One section of the settings page (A3): an h2 and a plain line of help over the section's Livewire component, whose groups are cards in a grid
    (<x-settings.cards>, <x-settings.group>). The page's sticky nav links to it by `id`; `scroll-mt-24` lands it just below that nav.
--}}
<section
    id="{{ $id }}"
    data-settings-section
    aria-labelledby="{{ $id }}-title"
    {{ $attributes->class('min-w-0 scroll-mt-24') }}
>
    <header class="mb-4">
        <h2 id="{{ $id }}-title" class="text-section tracking-tight text-ink">{{ $title }}</h2>
        @if ($description)
            <p class="mt-1 max-w-prose text-meta text-ink-subtle text-pretty">{{ $description }}</p>
        @endif
    </header>

    {{ $slot }}
</section>
