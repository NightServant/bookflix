@props(['title', 'description' => null, 'danger' => false])

{{--
    One group of related settings, as a card in its section's grid (<x-settings.cards>): the Profile page's surface (`bg-surface-deep` with a
    hairline), an h3, a plain line of help, then the controls. `danger` marks the destructive group with a dashed edge. Pass `id` to make the card
    itself a link target (Settings › Privacy's `#ai` and `#export`).
--}}
@php($heading = ($attributes->get('id') ?? 'settings-'.Illuminate\Support\Str::slug($title)).'-title')

<section
    aria-labelledby="{{ $heading }}"
    data-settings-card
    {{ $attributes->class([
        'min-w-0 scroll-mt-24 rounded-card border border-hairline bg-surface-deep p-5 sm:p-6',
        'border-dashed' => $danger,
    ]) }}
>
    <h3 id="{{ $heading }}" class="text-lead text-ink">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-prose text-meta text-ink-subtle text-pretty">{{ $description }}</p>
    @endif

    <div class="mt-5">{{ $slot }}</div>
</section>
