@props(['title'])

{{--
    A card in the settings page's summary column: the Profile page's surface, an h2 at the lead size, then the slot. Phase 7 adds its storage quota
    card here, and Phase 9 its country field, as further summary cards (pages::settings.summary).
--}}
@php($heading = 'summary-'.Illuminate\Support\Str::slug($title).'-title')

<section aria-labelledby="{{ $heading }}" {{ $attributes->class('rounded-card border border-hairline bg-surface-deep p-5') }}>
    <h2 id="{{ $heading }}" class="text-lead text-ink">{{ $title }}</h2>

    <div class="mt-3">{{ $slot }}</div>
</section>
