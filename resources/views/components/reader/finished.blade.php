@props(['title', 'backUrl', 'next' => null, 'comic' => false, 'seriesEnd' => false])

@php
    /** @var \App\Reader\NextChapterTarget|null $next */
    $volume = $next?->media;
    $creator = $volume?->creators->sortBy('pivot.position')->first()?->name;
    $meta = collect([$volume !== null && $next->label !== $volume->title ? $volume->title : null, $creator, $volume?->publication_year])->filter()->implode(' · ');
@endphp

{{--
    The end of the book (frame d04): a scrim over the page and one card. A book shows it when an engine's `reader:relocate` says `atEnd` after a
    move; a paged comic only on a forward move from its last page (Task 7.4). The story is marked completed by the progress save, not by this card.
    "Next in the series" (NextChapter) shows the volume's series label; its button is the red "Start reading" (a book) or "Next volume" (a comic)
    straight into the file the reader will get, when they can open one, else a quiet "See the story". The last volume of a series says so.
--}}
<div
    data-reader="finished"
    x-show="finished"
    x-trap="finished"
    x-cloak
    style="display: none"
    role="dialog"
    aria-modal="true"
    aria-labelledby="reader-finished-title"
    @keydown.escape.window="finished = false"
    {{ $attributes->class('fixed inset-x-0 top-16 bottom-22 z-30 flex items-center justify-center bg-canvas/60 p-4') }}
>
    <div class="w-full max-w-140 rounded-card border border-hairline bg-surface-card p-8">
        <p class="text-meta text-ink-subtle">{{ __('You finished') }}</p>
        <h2 id="reader-finished-title" class="mt-4 text-section text-ink text-balance">{{ $title }}</h2>
        <p class="mt-6 text-body text-ink-subtle">{{ __('Marked as completed in your library.') }}</p>

        @if ($volume)
            <hr class="my-5 border-hairline">

            <div class="flex items-center gap-4">
                <span class="relative block h-24 w-16 shrink-0 overflow-hidden rounded-control bg-surface-input">
                    @if ($volume->cover_url)
                        <img src="{{ $volume->cover_url }}" alt="" width="64" height="96" loading="lazy" decoding="async" class="size-full object-cover">
                    @else
                        <span class="flex size-full items-center justify-center text-ink"><flux:icon name="book-open" variant="outline" class="size-6" /></span>
                    @endif
                </span>
                <div class="min-w-0">
                    <p class="text-legal text-ink-subtle">{{ __('Next in the series') }}</p>
                    <p data-reader="next-label" class="text-lead text-ink">{{ $next->label }}</p>
                    @if ($meta !== '')
                        <p class="text-meta text-ink-subtle">{{ $meta }}</p>
                    @endif
                </div>
            </div>
        @elseif ($seriesEnd)
            <p data-reader="series-end" class="mt-2 text-body text-ink-subtle">{{ __('This is the last one in the series so far.') }}</p>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <x-cta variant="secondary" :href="$backUrl">{{ __('Back to the story') }}</x-cta>

            @if ($next?->readable)
                <x-cta :href="$next->url" data-reader="next-link">{{ $comic ? __('Next volume') : __('Start reading') }}</x-cta>
            @elseif ($next)
                <x-cta variant="secondary" :href="$next->url" data-reader="next-story">{{ __('See the story') }}</x-cta>
            @endif
        </div>
    </div>
</div>
