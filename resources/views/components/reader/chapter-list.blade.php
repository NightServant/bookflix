@props(['percent' => 0, 'format' => 'epub', 'canMark' => false])

@php
    // A book (EPUB) has more than its chapters here: search, and a signed-in reader's bookmarks and notes, as tabs (`sheet` in the page's state).
    $sheets = $format !== 'epub' ? [] : array_filter([
        'contents' => __('Contents'),
        'search' => __('Search'),
        'bookmarks' => $canMark ? __('Bookmarks') : null,
        'notes' => $canMark ? __('Notes') : null,
    ]);
    $titles = ['contents' => __('Contents'), 'search' => __('Search in this book'), 'bookmarks' => __('Bookmarks'), 'notes' => __('Highlights and notes')];
    $tabbed = $sheets !== [];
    $panel = fn (string $sheet) => $tabbed ? 'id="reader-sheet-'.$sheet.'" role="tabpanel" aria-labelledby="reader-tab-'.$sheet.'"' : '';
    $row = 'focus-ring flex min-h-12 min-w-0 flex-1 flex-col items-start justify-center gap-0.5 rounded-card px-2 py-2.5 text-start hover:bg-surface-input';
    $rowAction = 'focus-ring inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control text-ink-subtle hover:bg-surface-input hover:text-ink';
    $empty = 'px-2 py-3 text-meta text-ink-subtle';
@endphp

{{--
    Contents (signed-off frames d03 and m03): a side sheet 400px wide from the left under the top bar with a scrim over the rest on a desktop, the whole
    screen under the top bar on a phone. The chapters (`toc`: label, href, level) come from the engine's `reader:ready` event into the page's Alpine
    state; a row is a button that goes to its `href`. The current chapter has `bg-surface-input`, a check and medium weight. Focus is trapped while it is
    open and returns to the button that opened it; Esc closes it. A book adds tabs (arrow keys move along them): Search, and Bookmarks and Notes for a
    signed-in reader, each list a button per place that goes there.
--}}
<div
    id="reader-contents"
    data-reader="contents"
    role="dialog"
    aria-modal="true"
    aria-labelledby="reader-contents-title"
    x-show="panel === 'contents'"
    x-trap="panel === 'contents'"
    x-cloak
    style="display: none"
    {{ $attributes->class('fixed inset-x-0 top-16 bottom-0 z-50 flex') }}
>
    <div class="flex w-full flex-col overflow-y-auto bg-surface-card lg:w-100 lg:border-e lg:border-hairline">
        <div class="flex items-center justify-between gap-4 px-6 pt-4 pb-2">
            <h2 id="reader-contents-title" class="text-section text-ink" @if ($tabbed) x-text="@js($titles)[sheet]" @endif>{{ __('Contents') }}</h2>
            <button type="button" @click="panel = null" aria-label="{{ __('Close contents') }}" class="focus-ring -me-2 inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink hover:bg-surface-input">
                <flux:icon name="x-mark" variant="outline" class="size-6" />
            </button>
        </div>

        @if ($tabbed)
            <div role="tablist" aria-label="{{ __('In this book') }}" @keydown.right.prevent="stepSheet(1)" @keydown.left.prevent="stepSheet(-1)" class="mx-6 mb-3 flex rounded-card bg-surface-input p-1">
                @foreach ($sheets as $sheet => $label)
                    <button
                        type="button"
                        role="tab"
                        id="reader-tab-{{ $sheet }}"
                        data-reader-tab="{{ $sheet }}"
                        aria-controls="reader-sheet-{{ $sheet }}"
                        aria-selected="{{ $sheet === 'contents' ? 'true' : 'false' }}"
                        :aria-selected="sheet === '{{ $sheet }}'"
                        :tabindex="sheet === '{{ $sheet }}' ? 0 : -1"
                        @click="openSheet('{{ $sheet }}', null)"
                        :class="sheet === '{{ $sheet }}' ? 'bg-ink text-canvas' : 'text-ink hover:bg-canvas/30'"
                        class="focus-ring min-h-11 min-w-0 flex-auto truncate rounded-control px-2 text-meta font-medium"
                    >{{ $label }}</button>
                @endforeach
            </div>
        @endif

        <div {!! $panel('contents') !!} @if ($tabbed) x-show="sheet === 'contents'" @endif class="flex flex-1 flex-col">
            @if ($format === 'pdf')
                {{-- Below 1024px the top bar has no page field (a phone, or 200% zoom): it is here, above the outline. --}}
                <form class="flex items-center gap-3 px-6 pb-3 lg:hidden" @submit.prevent="goToPage($refs.contentsPage.value)">
                    <label for="reader-contents-page" class="text-meta text-ink-subtle">{{ __('Go to page') }}</label>
                    <input
                        id="reader-contents-page"
                        x-ref="contentsPage"
                        data-reader="contents-page"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        autocomplete="off"
                        class="focus-ring h-11 w-24 rounded-control border border-border-input bg-surface-input text-center text-body text-ink"
                    >
                    <button type="submit" class="focus-ring inline-flex min-h-11 items-center justify-center rounded-control bg-surface-input px-4 text-body font-medium text-ink hover:bg-surface-input/80">{{ __('Go') }}</button>
                </form>
            @endif

            <nav aria-label="{{ __('Chapters') }}" class="flex-1 px-4">
                <ol class="flex flex-col">
                    <template x-for="(item, i) in toc" :key="i">
                        <li>
                            <button
                                type="button"
                                data-reader="chapter"
                                @click="command('goto', { href: item.href }); panel = null"
                                :aria-current="current === item.href ? 'true' : null"
                                :class="current === item.href ? 'bg-surface-input font-medium text-ink' : 'text-ink-subtle hover:bg-surface-input'"
                                :style="'padding-inline-start: ' + (2.5 + (item.level || 0) * 1) + 'rem'"
                                class="focus-ring relative flex min-h-12 w-full items-center rounded-card pe-3 text-start text-body"
                            >
                                <flux:icon x-show="current === item.href" style="display: none" name="check" variant="outline" class="absolute start-2.5 size-5" />
                                <span x-text="item.label"></span>
                            </button>
                        </li>
                    </template>
                </ol>
                <p x-show="toc.length === 0 && '{{ $format }}' !== 'pdf'" style="display: none" class="{{ $empty }}">{{ __('This book has no list of chapters.') }}</p>
            </nav>

            <p data-reader="contents-footer" class="px-6 py-4 text-legal text-ink-subtle" x-text="contentsNote">{{ __(':percent% of the book read', ['percent' => rtrim(rtrim(number_format((float) $percent, 1, '.', ''), '0'), '.')]) }}</p>
        </div>

        @if ($tabbed)
            <div {!! $panel('search') !!} x-show="sheet === 'search'" style="display: none" class="px-6 pb-6">
                <form role="search" @submit.prevent="search()" class="flex gap-2">
                    <label for="reader-search" class="sr-only">{{ __('Search in this book') }}</label>
                    <input
                        id="reader-search"
                        data-reader="search-input"
                        type="search"
                        x-model="query"
                        maxlength="200"
                        autocomplete="off"
                        enterkeyhint="search"
                        placeholder="{{ __('A word or a phrase') }}"
                        class="focus-ring h-11 min-w-0 flex-1 rounded-control border border-border-input bg-surface-input px-3 text-body text-ink placeholder:text-ink-muted"
                    >
                    <button type="submit" data-reader="search-submit" class="focus-ring inline-flex min-h-11 items-center justify-center rounded-control bg-surface-input px-4 text-body font-medium text-ink hover:bg-surface-input/80">{{ __('Search') }}</button>
                </form>

                <p data-reader="search-summary" class="mt-3 text-meta text-ink-subtle" x-text="searchSummary || @js(__('Every place a word or a phrase appears in this book, chapter by chapter.'))">{{ __('Every place a word or a phrase appears in this book, chapter by chapter.') }}</p>

                <ol class="mt-3 flex flex-col gap-4" :aria-busy="searching">
                    <template x-for="(group, g) in results" :key="g">
                        <li>
                            <h3 x-show="group.label" class="px-2 pb-1 text-legal font-medium text-ink-subtle" x-text="group.label"></h3>
                            <ol class="flex flex-col">
                                <template x-for="(item, i) in group.items" :key="i">
                                    <li>
                                        <button type="button" data-reader="search-result" @click="goToResult(item)" class="focus-ring block min-h-11 w-full rounded-card px-2 py-2.5 text-start text-meta text-ink-subtle hover:bg-surface-input">
                                            <span x-text="item.pre"></span><mark class="rounded-sm bg-reader-highlight/30 px-0.5 text-ink" x-text="item.match"></mark><span x-text="item.post"></span>
                                        </button>
                                    </li>
                                </template>
                            </ol>
                        </li>
                    </template>
                </ol>
            </div>
        @endif

        @if ($canMark)
            <div {!! $panel('bookmarks') !!} x-show="sheet === 'bookmarks'" style="display: none" class="px-4 pb-6">
                <ol class="flex flex-col">
                    <template x-for="mark in bookmarks" :key="mark.id">
                        <li class="flex items-start gap-1">
                            <button type="button" data-reader="bookmark" @click="goToMark(mark)" class="{{ $row }}">
                                <span class="line-clamp-2 text-meta text-ink" x-text="mark.excerpt || strings.bookmarkedPage"></span>
                                <span class="text-legal text-ink-subtle" x-text="markPlace(mark)"></span>
                            </button>
                            <button type="button" data-reader="remove-bookmark" @click="removeMark(mark)" :aria-label="strings.removeBookmark.replace(':place', markPlace(mark))" class="{{ $rowAction }} mt-0.5">
                                <flux:icon name="x-mark" variant="outline" class="size-5" />
                            </button>
                        </li>
                    </template>
                </ol>
                <p x-show="bookmarks.length === 0" class="{{ $empty }}">{{ __('No bookmarks yet. The bookmark button at the top keeps the page you are on.') }}</p>
            </div>

            <div {!! $panel('notes') !!} x-show="sheet === 'notes'" style="display: none" class="px-4 pb-6">
                <ol class="flex flex-col">
                    <template x-for="mark in highlights" :key="mark.id">
                        <li class="flex items-start gap-1">
                            <button type="button" data-reader="highlight-item" @click="goToMark(mark)" class="{{ $row }}">
                                <span class="line-clamp-3 text-meta text-ink"><span class="box-decoration-clone rounded-sm bg-reader-highlight/25 px-0.5" x-text="mark.excerpt"></span></span>
                                <span x-show="mark.note" class="line-clamp-3 text-meta text-ink-subtle" x-text="mark.note"></span>
                                <span class="text-legal text-ink-subtle" x-text="markPlace(mark)"></span>
                            </button>
                            <button type="button" data-reader="edit-note" @click="editMark(mark)" :aria-label="strings.editNote.replace(':place', markPlace(mark))" class="{{ $rowAction }} mt-0.5">
                                <flux:icon name="pencil-square" variant="outline" class="size-5" />
                            </button>
                        </li>
                    </template>
                </ol>
                <p x-show="highlights.length === 0" class="{{ $empty }}">{{ __('No highlights yet. Select words in the book to highlight them or add a note.') }}</p>
            </div>
        @endif
    </div>

    {{-- The rest of the page, dimmed; a click on it closes the sheet (a phone's sheet covers all of it). --}}
    <button type="button" tabindex="-1" aria-hidden="true" @click="panel = null" class="hidden flex-1 cursor-default bg-canvas/60 lg:block"></button>
</div>
