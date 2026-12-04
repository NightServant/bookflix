@props(['title', 'description' => null, 'danger' => false, 'plain' => false])

{{--
    One group of related settings: an h3, a plain line of help, then the controls. On its own it is a card in its section's stack
    (<x-settings.cards>): the Profile page's surface (`bg-surface-deep` with a hairline), and `danger` gives the destructive group a dashed edge.
    `plain` is a group inside a section's one card (<x-settings.card>), which draws the surface and the hairlines between groups. Pass `id` to make
    the group itself a link target (Settings › Privacy's `#ai` and `#export`).
--}}
@php($heading = ($attributes->get('id') ?? 'settings-'.Illuminate\Support\Str::slug($title)).'-title')

<section
    aria-labelledby="{{ $heading }}"
    @unless ($plain) data-settings-card @endunless
    {{ $attributes->class([
        'min-w-0 scroll-mt-24',
        'py-5 sm:py-6' => $plain,
        'rounded-card border border-hairline bg-surface-deep p-5 sm:p-6' => ! $plain,
        'border-dashed' => $danger && ! $plain,
    ]) }}
>
    <h3 id="{{ $heading }}" class="text-lead text-ink">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-prose text-meta text-ink-subtle text-pretty">{{ $description }}</p>
    @endif

    <div class="mt-5">{{ $slot }}</div>
</section>
