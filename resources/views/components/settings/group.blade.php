@props(['title', 'description' => null, 'danger' => false])

{{--
    One group of related settings inside a settings section: a hairline above, an h3, a plain line of help, then the controls. `danger` marks the
    destructive group, set apart in a dashed box instead. Pass `id` to make the group itself a link target (Settings › Privacy's `#ai` and `#export`).
--}}
@php($heading = ($attributes->get('id') ?? 'settings-'.Illuminate\Support\Str::slug($title)).'-title')

<section
    aria-labelledby="{{ $heading }}"
    {{ $attributes->class([
        'mt-6 scroll-mt-24',
        'border-t border-hairline pt-6' => ! $danger,
        'rounded-card border border-dashed border-hairline p-5 sm:p-6' => $danger,
    ]) }}
>
    <h3 id="{{ $heading }}" class="text-lead text-ink">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-prose text-meta text-ink-subtle text-pretty">{{ $description }}</p>
    @endif

    <div class="mt-5">{{ $slot }}</div>
</section>
