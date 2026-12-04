@props(['id', 'title', 'description' => null])

{{--
    One section of the settings page (A3): a card in the Profile page's surface (`bg-surface-deep` with a hairline) holding an h2, a plain line of
    help, and the section's Livewire component. The page's sticky nav links to it by `id`; `scroll-mt-24` lands it just below that nav. Inside,
    each group of related settings is an <x-settings.group>.
--}}
<section
    id="{{ $id }}"
    data-settings-section
    aria-labelledby="{{ $id }}-title"
    {{ $attributes->class('scroll-mt-24 rounded-card border border-hairline bg-surface-deep p-5 sm:p-6') }}
>
    <header>
        <h2 id="{{ $id }}-title" class="text-section tracking-tight text-ink">{{ $title }}</h2>
        @if ($description)
            <p class="mt-1 max-w-prose text-meta text-ink-subtle text-pretty">{{ $description }}</p>
        @endif
    </header>

    {{ $slot }}
</section>
