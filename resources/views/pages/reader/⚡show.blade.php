<?php

use App\Enums\ContentFormat;
use App\Enums\ReadingMode;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReaderAnnotation;
use App\Models\ReadingProgress;
use App\Reader\Cbz\CbzExtractor;
use App\Reader\Cbz\CbzPageUrl;
use App\Reader\Cbz\WebtoonDetector;
use App\Reader\ContentAccessGate;
use App\Reader\ContentUrl;
use App\Reader\NextChapter;
use App\Reader\NextChapterTarget;
use App\Reader\SourceChooser;
use App\Reader\Archives\UnsafeArchive;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * The reader: a full-screen page for one file of one story. The server decides what opens (the story must be visible to the reader and one of its
 * sources readable by them, see SourceChooser), the signed address of the file and of a comic's pages (each asked for again, and each one re-checks
 * the access gate: a 403 is what the page turns into "no longer available"), where the reader left off, and which engine runs. The engine (EPUB, PDF,
 * comic pager, webtoon) is the browser's: its container is `wire:ignore` and carries what it needs as `data-` attributes.
 * A guest reads too, only verified public-domain files and those licensed worldwide (P7-R13, D2-25): their addresses are bound to their session, and their place is kept in their
 * browser (`data-guest`, resources/js/reader/progress.js), never on the server.
 */
new #[Layout('layouts::reader')] class extends Component {
    /** The most comic pages one `pageUrls` call signs. */
    private const MAX_PAGES_PER_CALL = 50;

    /** The most bookmarks and highlights one reader keeps in one file. */
    private const MAX_ANNOTATIONS = 2000;

    #[Locked]
    public int $mediaId;

    #[Locked]
    public int $sourceId;

    /**
     * A merged-away slug answers 301 to the story it became; a story the reader may not see is a 404 (and so is one that is gone); a story with nothing
     * this reader may open sends them back to its page, where "Where to read" says what there is, with a toast saying why (and, when they had
     * started it, that their place is kept: a file withdrawn since is the usual reason). A guest with nothing they may open is sent to sign in, and
     * back here after.
     */
    public function mount(string $slug): void
    {
        $user = auth()->user();
        $media = Media::resolveSlug($slug) ?? abort(404);

        if ($media->slug !== $slug) {
            abort(redirect()->route('reader.show', [...request()->query(), 'slug' => $media->slug], 301));
        }

        abort_if($media->isGatedFor($user), 404);

        $requested = request()->query('source');
        $source = app(SourceChooser::class)->for($user, $media, is_string($requested) && ctype_digit($requested) ? (int) $requested : null);

        if ($source === null && $user === null) {
            abort(redirect()->guest(route('login')));
        }

        if ($source === null) {
            $started = ReadingProgress::query()->where('user_id', $user->id)->where('media_id', $media->id)->exists();

            abort(redirect()->route('stories.show', $media->slug)->with('toast', $started
                ? __('This book is no longer available to read here. Your place is kept.')
                : __('There is nothing to read here for this story yet.')));
        }

        $this->mediaId = $media->id;
        $this->sourceId = $source->id;
    }

    /**
     * The signed address of the file, 10 minutes (P9-R14: the PDF reader asks again before it runs out).
     */
    #[Renderless]
    public function streamUrl(): string
    {
        return ContentUrl::for(auth()->user(), $this->readable());
    }

    /**
     * Signed addresses for `$count` pages of the comic from page `$from` (at most 50 a call, none beyond the last page), keyed by page number.
     *
     * @return array<int, string>
     */
    #[Renderless]
    public function pageUrls(int $from, int $count): array
    {
        $source = $this->readable();

        abort_unless($source->format === ContentFormat::Cbz, 404);

        $first = max(1, $from);
        $last = min($first + max(0, min($count, self::MAX_PAGES_PER_CALL)) - 1, $this->pageCount ?? 0);
        $urls = [];

        for ($page = $first; $page <= $last; $page++) {
            $urls[$page] = CbzPageUrl::for(auth()->user(), $source, $page);
        }

        return $urls;
    }

    /**
     * Keeps a bookmark or a highlight (`kind`, `cfi`, `excerpt`, `chapter`, `percent`, and for a highlight an optional `note`) for the signed-in
     * reader in this book, and returns it as the page holds it; null when the input is refused. A bookmark already at that place is returned as is.
     * The words kept are cut to 1,000 characters; the place (the CFI) still covers the whole selection.
     *
     * @param  array<string, mixed>  $annotation
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function addAnnotation(array $annotation): ?array
    {
        $source = $this->annotatable();

        $data = Validator::make($annotation, [
            'kind' => ['required', 'string', 'in:'.implode(',', ReaderAnnotation::KINDS)],
            'cfi' => ['required', 'string', 'max:2000', 'regex:/^epubcfi\(.+\)$/s'],
            'excerpt' => ['nullable', 'string'],
            'chapter' => ['nullable', 'string'],
            'percent' => ['required', 'numeric', 'between:0,100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data->fails()) {
            return null;
        }

        $valid = $data->validated();
        $mine = ReaderAnnotation::query()->where('user_id', auth()->id())->where('content_source_id', $source->id);

        if ($valid['kind'] === 'bookmark' && ($existing = (clone $mine)->where('kind', 'bookmark')->where('cfi', $valid['cfi'])->first()) !== null) {
            return $existing->toReader();
        }

        if ($mine->count() >= self::MAX_ANNOTATIONS) {
            return null;
        }

        $note = trim((string) ($valid['note'] ?? ''));

        return ReaderAnnotation::query()->create([
            'user_id' => auth()->id(),
            'media_id' => $source->media_id,
            'content_source_id' => $source->id,
            'kind' => $valid['kind'],
            'cfi' => $valid['cfi'],
            'excerpt' => Str::limit(Str::squish((string) ($valid['excerpt'] ?? '')), 1000, '…') ?: null,
            'chapter' => Str::limit(trim((string) ($valid['chapter'] ?? '')), 250, '…') ?: null,
            'percent' => round((float) $valid['percent'], 2),
            'note' => $valid['kind'] === 'highlight' && $note !== '' ? $note : null,
        ])->toReader();
    }

    /**
     * Sets (or with an empty note clears) the note on one of the reader's highlights in this book; null when it is not theirs or the note is too long.
     *
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function saveNote(int $id, string $note): ?array
    {
        $annotation = $this->ownAnnotation($id);
        $note = trim($note);

        if ($annotation === null || $annotation->kind !== 'highlight' || mb_strlen($note) > 2000) {
            return null;
        }

        $annotation->update(['note' => $note === '' ? null : $note]);

        return $annotation->toReader();
    }

    /**
     * Removes one of the reader's bookmarks or highlights in this book.
     */
    #[Renderless]
    public function removeAnnotation(int $id): bool
    {
        return (bool) $this->ownAnnotation($id)?->delete();
    }

    /**
     * The book, when the signed-in reader may still open it and it is one foliate reads (only a CFI places a mark): a guest keeps no marks.
     */
    private function annotatable(): ContentSource
    {
        abort_if(auth()->guest(), 403);

        $source = $this->readable();

        abort_unless($this->engine === 'epub', 404);

        return $source;
    }

    private function ownAnnotation(int $id): ?ReaderAnnotation
    {
        $source = $this->annotatable();

        return ReaderAnnotation::query()->where('user_id', auth()->id())->where('content_source_id', $source->id)->find($id);
    }

    /**
     * The signed-in reader's bookmarks and highlights in this book, in reading order. A guest, a PDF and a comic have none.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function annotations(): array
    {
        if (auth()->guest() || $this->engine !== 'epub') {
            return [];
        }

        return ReaderAnnotation::query()
            ->where('user_id', auth()->id())
            ->where('content_source_id', $this->sourceId)
            ->orderBy('percent')
            ->orderBy('id')
            ->limit(self::MAX_ANNOTATIONS)
            ->get()
            ->map(fn (ReaderAnnotation $annotation): array => $annotation->toReader())
            ->all();
    }

    /**
     * The source, once the gate agrees: every call from the browser asks again, so a file withdrawn after the page opened stops at the next call.
     */
    private function readable(): ContentSource
    {
        $source = ContentSource::query()->with('media')->find($this->sourceId);

        abort_unless($source !== null && app(ContentAccessGate::class)->allows(auth()->user(), $source), 403);

        return $source;
    }

    /**
     * How many pages the comic has, or null when its archive can't be read.
     */
    #[Computed]
    public function pageCount(): ?int
    {
        if ($this->source->format !== ContentFormat::Cbz) {
            return null;
        }

        try {
            return app(CbzExtractor::class)->index($this->source)->count();
        } catch (UnsafeArchive) {
            return null;
        }
    }

    #[Computed]
    public function source(): ContentSource
    {
        return ContentSource::query()->findOrFail($this->sourceId);
    }

    #[Computed]
    public function media(): Media
    {
        return Media::query()->with(['mediaType', 'creators', 'series'])->findOrFail($this->mediaId);
    }

    /**
     * Which engine runs: `epub`, `pdf`, `pages` (a comic one page at a time) or `webtoon` (one long strip: by the story type's reading mode, or
     * for a comic zip whose first pages are strips, P7-R2).
     */
    #[Computed]
    public function engine(): string
    {
        $strip = $this->media->mediaType->reading_mode === ReadingMode::VerticalScroll;

        return match ($this->source->format) {
            // foliate reads all three book formats (Task 7.1); epub.js names the file by format so it picks the parser.
            ContentFormat::Epub, ContentFormat::Mobi, ContentFormat::Fb2 => 'epub',
            ContentFormat::Pdf => 'pdf',
            ContentFormat::Cbz => $strip || app(WebtoonDetector::class)->isStrip($this->source) ? 'webtoon' : 'pages',
            default => $strip ? 'webtoon' : 'pages',
        };
    }

    /**
     * The way pages turn: manga from Japan right to left, the other paged comics left to right, a webtoon down. Only a start: the reader may change
     * it per story, on their device.
     */
    #[Computed]
    public function direction(): string
    {
        return match (true) {
            $this->engine === 'webtoon' => 'vertical',
            $this->engine === 'pages' && strtoupper((string) $this->media->country_of_origin) === 'JP' => 'rtl',
            default => 'ltr',
        };
    }

    /**
     * Where this reader left off: the locator only when it was saved in this very file (a CFI means nothing in a PDF), always the percent. A guest's
     * place is in their browser, so the server has none.
     *
     * @return array{locator: array<string, mixed>|null, percent: float, chapter: string|null}
     */
    #[Computed]
    public function resume(): array
    {
        if (auth()->guest()) {
            return ['locator' => null, 'percent' => 0.0, 'chapter' => null];
        }

        $progress = ReadingProgress::query()->where('user_id', auth()->id())->where('media_id', $this->mediaId)->first();

        return [
            'locator' => $progress !== null && (int) $progress->content_source_id === $this->sourceId ? $progress->locator : null,
            'percent' => $progress === null ? 0.0 : (float) $progress->percent,
            'chapter' => $progress?->chapter,
        ];
    }

    /**
     * The next volume of the series (NextChapter, P7-R7): the first of the next 25 this reader can open, else the very next one pointing at its
     * story; null when the story is in no series or is its last.
     */
    #[Computed]
    public function next(): ?NextChapterTarget
    {
        $target = app(NextChapter::class)->for($this->media, $this->source, auth()->user());
        $target?->media->loadMissing('creators');

        return $target;
    }

    public function render(): View
    {
        return $this->view()->title($this->media->title);
    }
}; ?>

@php
    $media = $this->media;
    $engine = $this->engine;
    $direction = $this->direction;
    $resume = $this->resume;
    $next = $this->next;
    $percent = $resume['percent'];
    $percentLabel = rtrim(rtrim(number_format($percent, 1, '.', ''), '0'), '.');
    $backUrl = route('stories.show', $media->slug);
    $paged = in_array($engine, ['epub', 'pages'], true);
    $guest = auth()->guest();
    // Bookmarks, highlights and notes: a signed-in reader in a book (only a CFI places a mark).
    $canMark = ! $guest && $engine === 'epub';
    $pageCount = in_array($engine, ['pages', 'webtoon'], true) ? $this->pageCount : null;
    $page = (int) ($resume['locator']['page'] ?? 1);

    // The label a series gives this volume ("Volume 3") leads the subtitle, then where the reader was.
    $volume = $media->series->first()?->pivot->label;
    $subtitle = match ($engine) {
        'pdf' => 'PDF',
        'epub' => $resume['chapter'],
        default => collect([$volume, $resume['chapter']])->filter()->implode(' · '),
    };
    $meta = match ($engine) {
        'pdf' => null,
        'pages', 'webtoon' => $pageCount === null ? null : __('Page :page of :count', ['page' => min($page, $pageCount), 'count' => $pageCount]),
        default => null,
    };

    // What the browser's engine needs, once, on its container.
    $engineData = array_filter([
        'data-source-id' => $this->sourceId,
        'data-format' => $this->source->format->value,
        'data-wire-id' => $this->getId(),
        // A guest's place is kept in the browser only (P7-R13): no address to save it to.
        'data-progress-url' => $guest ? null : route('reader.progress', $this->sourceId, absolute: false),
        'data-guest' => $guest ? '1' : null,
        'data-stream-url' => in_array($engine, ['epub', 'pdf'], true) ? ContentUrl::for(auth()->user(), $this->source) : null,
        'data-resume-locator' => $resume['locator'] === null ? null : json_encode($resume['locator']),
        'data-resume-percent' => $percent,
        'data-direction' => $direction,
        'data-page-count' => $pageCount,
        'data-reading-mode' => $media->mediaType->reading_mode->value,
        'data-strings' => json_encode([
            'chapterOf' => __('Chapter :n of :total', ['n' => ':n', 'total' => ':total']),
            'pageOf' => __('page :n of :total', ['n' => ':n', 'total' => ':total']),
            'pageOfFirst' => __('Page :n of :total', ['n' => ':n', 'total' => ':total']),
            'pageLabel' => __('Page :n', ['n' => ':n']),
            'bookText' => __('Book text'),
            'pdfSubtitle' => __('PDF · :n pages', ['n' => ':n']),
        ]),
    ], fn ($value) => $value !== null);

    // A comic whose archive can't be read opens on the "couldn't open" card at once.
    $initial = in_array($engine, ['pages', 'webtoon'], true) && $pageCount === null ? 'corrupt' : 'opening';

    // The state of the page's Alpine component (resources/js/reader/chrome.js): the numbers it shows before an engine says anything, and its words.
    $chrome = [
        'engine' => $engine,
        'state' => $initial,
        'percent' => $percent,
        'subtitle' => (string) $subtitle,
        'meta' => (string) $meta,
        'direction' => $direction,
        'mediaId' => $this->mediaId,
        'canMark' => $canMark,
        'marks' => $canMark ? $this->annotations : [],
        'strings' => [
            'read' => __(':percent% read', ['percent' => ':percent']),
            'note' => __(':percent% of the book read', ['percent' => ':percent']),
            'noteIn' => __('You are in :chapter · :percent% of the book read', ['chapter' => ':chapter', 'percent' => ':percent']),
            'next' => __('Next chapter'),
            'last' => __('Last chapter'),
            'rtl' => __('Right to left'),
            'ltr' => __('Left to right'),
            'nextPage' => __('Next page'),
            'prevPage' => __('Previous page'),
            'nextCaption' => __('Next'),
            'prevCaption' => __('Previous'),
            'bookmarkAdded' => __('Bookmark added'),
            'bookmarkRemoved' => __('Bookmark removed'),
            'highlighted' => __('Highlighted'),
            'highlightRemoved' => __('Highlight removed'),
            'noteSaved' => __('Note saved'),
            'markFailed' => __('That could not be saved. Check your connection and try again.'),
            'removeBookmark' => __('Remove the bookmark at :place', ['place' => ':place']),
            'editNote' => __('Note on the highlight at :place', ['place' => ':place']),
            'bookmarkedPage' => __('Bookmarked page'),
            'searching' => __('Searching… :percent%', ['percent' => ':percent']),
            'noMatches' => __('No matches for “:query”.', ['query' => ':query']),
            'oneMatch' => __('1 match'),
            'matches' => __(':count matches', ['count' => ':count']),
            'capped' => __('The first :count matches. Add a word to narrow it down.', ['count' => ':count']),
        ],
    ];
@endphp

<div x-data="readerChrome(@js($chrome))" class="fixed inset-0 bg-canvas">
    {{-- Said to screen readers once a move has settled (WCAG 4.1.3); the visible numbers are on the bars. --}}
    <div data-reader="announce" class="sr-only" role="status" aria-live="polite" x-text="announcement"></div>

    <x-reader.toolbar :format="$engine" :can-mark="$canMark" :title="$media->title" :subtitle="$subtitle" :back-url="$backUrl" :direction="$direction" :page-count="$pageCount" :page="$page" />

    <main id="main" tabindex="-1" aria-label="{{ $media->title }}" @class(['absolute inset-x-0 outline-none', 'inset-y-0' => $engine === 'webtoon', 'top-16 bottom-22' => $engine !== 'webtoon'])>
        {{-- Each value is escaped by hand: the locator is the reader's own text, and an attribute bag only backslashes quotes. --}}
        <div wire:ignore data-reader-engine="{{ $engine }}" @foreach ($engineData as $name => $value) {{ $name }}="{{ $value }}" @endforeach class="size-full"></div>

        {{-- One state at a time over the page; the engine's events pick it. --}}
        <div role="presentation" class="absolute inset-0 z-10 bg-canvas" x-show="state !== 'ready'">
            @foreach (['opening', 'corrupt', 'network', 'withdrawn', 'password'] as $kind)
                <x-reader.state :kind="$kind" :back-url="$backUrl" :percent="$percent" x-show="state === '{{ $kind }}'" :style="$kind !== $initial ? 'display: none' : null" />
            @endforeach
        </div>

        @if ($engine === 'pages')
            <p aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-3 text-center text-meta text-ink-muted md:hidden">
                <span x-show="rtl" @if ($direction !== 'rtl') style="display: none" @endif>{{ __('Tap the left side for the next page') }}</span>
                <span x-show="!rtl" @if ($direction === 'rtl') style="display: none" @endif>{{ __('Tap the right side for the next page') }}</span>
            </p>
        @endif
    </main>

    @if ($engine === 'webtoon')
        <div aria-hidden="true" class="fixed inset-x-0 top-16 z-40 h-0.75 bg-ink-muted/35"><div data-reader="webtoon-progress" class="h-full bg-ink" style="width: {{ $percentLabel }}%" :style="'width: ' + percent + '%'"></div></div>

        <p data-reader="page-pill" role="status" x-text="meta" class="fixed bottom-6 start-6 z-30 rounded-full bg-surface-card px-3 py-1.5 text-legal text-ink">{{ $meta }}</p>

        @if ($guest)
            <p data-reader="guest-note" class="fixed bottom-16 start-6 z-30 max-w-[calc(100%-3rem)] truncate rounded-full bg-surface-card px-3 py-1.5 text-legal text-ink-muted">{{ __('Sign in to keep your place on every device') }}</p>
        @endif

        {{-- At the end of the strip: the next episode when the series has one, otherwise a way back to the story. --}}
        <a
            data-reader="{{ $next ? 'next-episode' : 'strip-back' }}"
            href="{{ $next?->url ?? $backUrl }}"
            x-show="atEnd"
            style="display: none"
            class="focus-ring fixed end-6 bottom-6 z-30 inline-flex min-h-11 items-center gap-2 rounded-control border border-hairline bg-surface-deep ps-4 pe-3 text-body font-medium text-ink hover:bg-surface-card"
        >@if ($next){{ __('Next episode') }} <flux:icon name="chevron-right" variant="outline" class="size-5" />@else{{ __('Back to the story') }}@endif</a>
    @else
        <x-reader.bottom-bar :format="$engine" :percent="$percent" :meta="$meta" :direction="$direction === 'rtl' ? 'rtl' : 'ltr'" :guest="$guest" />
    @endif

    @if ($paged)
        {{-- A right-to-left book turns the other way: the left button goes forward, with a caption. The direction can change while reading (settings), so the buttons follow it. --}}
        @foreach (['left' => 'chevron-left', 'right' => 'chevron-right'] as $side => $icon)
            <div @class(['reader-chrome fixed top-1/2 z-20 flex -translate-y-1/2 flex-col items-center gap-1 max-md:hidden', 'left-6' => $side === 'left', 'right-6' => $side === 'right']) :class="chrome || panel ? 'opacity-100' : 'pointer-events-none opacity-0'">
                <button
                    type="button"
                    data-reader="{{ ($side === 'left') === ($direction === 'rtl') ? 'next' : 'prev' }}-page"
                    :data-reader="forward{{ ucfirst($side) }} ? 'next-page' : 'prev-page'"
                    @click="turn(forward{{ ucfirst($side) }})"
                    :aria-label="forward{{ ucfirst($side) }} ? strings.nextPage : strings.prevPage"
                    aria-label="{{ ($side === 'left') === ($direction === 'rtl') ? __('Next page') : __('Previous page') }}"
                    class="focus-ring inline-flex size-11 items-center justify-center rounded-control bg-surface-card/80 text-ink hover:bg-surface-card"
                ><flux:icon :name="$icon" variant="outline" class="size-6" /></button>
                <span aria-hidden="true" x-show="rtl" @if ($direction !== 'rtl') style="display: none" @endif x-text="forward{{ ucfirst($side) }} ? strings.nextCaption : strings.prevCaption" class="text-legal text-ink-muted">{{ ($side === 'left') ? __('Next') : __('Previous') }}</span>
            </div>
        @endforeach
    @endif

    <x-reader.chapter-list :percent="$percent" :format="$engine" :can-mark="$canMark" />

    @if ($canMark)
        {{-- Over words selected in the book: keep them as a highlight, or with a note. --}}
        <div
            data-reader="selection-menu"
            role="group"
            aria-label="{{ __('Selected words') }}"
            x-show="selection && state === 'ready' && panel === null"
            x-cloak
            style="display: none"
            :style="selectionStyle"
            class="fixed z-45 flex gap-1 rounded-card border border-hairline bg-surface-deep p-1 shadow-overlay"
        >
            <button type="button" data-reader="highlight" @click="highlight()" :disabled="saving" class="focus-ring inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-control px-3 text-meta font-medium text-ink hover:bg-surface-input disabled:opacity-40">
                <span aria-hidden="true" class="size-3 rounded-full bg-reader-highlight"></span>{{ __('Highlight') }}
            </button>
            <button type="button" data-reader="add-note" @click="highlight(true)" :disabled="saving" class="focus-ring inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-control px-3 text-meta font-medium text-ink hover:bg-surface-input disabled:opacity-40">
                <flux:icon name="pencil-square" variant="outline" class="size-5" />{{ __('Add note') }}
            </button>
        </div>

        {{-- A highlight's note: a bottom sheet on a phone, a dialog in the middle on a desktop. Focus starts in the note. --}}
        <div
            id="reader-note"
            data-reader="note"
            role="dialog"
            aria-modal="true"
            aria-labelledby="reader-note-title"
            x-show="panel === 'note'"
            x-trap="panel === 'note'"
            x-cloak
            style="display: none"
            class="fixed inset-0 z-50 flex items-end justify-center bg-canvas/60 lg:items-center"
            @click.self="panel = null"
        >
            <form @submit.prevent="saveNote()" class="max-h-[85dvh] w-full overflow-y-auto rounded-t-card border border-b-0 border-hairline bg-surface-card p-6 shadow-overlay lg:w-120 lg:rounded-card lg:border-b">
                <div aria-hidden="true" class="mx-auto -mt-3 mb-3 h-1 w-10 rounded-full bg-ink-muted/60 lg:hidden"></div>

                <div class="flex items-center justify-between gap-4">
                    <h2 id="reader-note-title" class="text-section text-ink">{{ __('Note') }}</h2>
                    <button type="button" @click="panel = null" aria-label="{{ __('Close note') }}" class="focus-ring -me-2 inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink hover:bg-surface-input">
                        <flux:icon name="x-mark" variant="outline" class="size-6" />
                    </button>
                </div>

                <blockquote class="mt-3 line-clamp-4 text-body text-ink-subtle"><span class="box-decoration-clone rounded-sm bg-reader-highlight/25 px-0.5 text-ink" x-text="editing?.excerpt"></span></blockquote>

                <label for="reader-note-text" class="mt-5 mb-2 block text-meta text-ink-subtle">{{ __('Your note') }}</label>
                <textarea
                    id="reader-note-text"
                    data-reader="note-text"
                    x-model="draft"
                    maxlength="2000"
                    rows="5"
                    autofocus
                    aria-describedby="reader-note-count"
                    class="focus-ring block w-full resize-y rounded-control border border-border-input bg-surface-input p-3 text-body text-ink"
                ></textarea>
                <p id="reader-note-count" class="mt-1 text-end text-legal text-ink-subtle"><span x-text="draft.length">0</span> / 2,000</p>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <x-cta variant="light" type="submit" icon="check" data-reader="save-note" x-bind:disabled="saving">{{ __('Save note') }}</x-cta>
                    <x-cta variant="outline" type="button" @click="panel = null">{{ __('Cancel') }}</x-cta>
                    <button type="button" data-reader="remove-highlight" @click="removeEditing()" class="focus-ring ms-auto inline-flex min-h-11 items-center rounded-control px-2 text-meta font-medium text-ink-subtle hover:bg-surface-input hover:text-ink">{{ __('Remove highlight') }}</button>
                </div>
            </form>
        </div>

        {{-- A mark that could not be saved says so where the reader is looking; the live region says it too. --}}
        <p data-reader="notice" x-show="notice !== ''" x-text="notice" x-cloak style="display: none" class="fixed top-20 left-1/2 z-60 w-max max-w-[calc(100%-2rem)] -translate-x-1/2 rounded-card border border-hairline bg-surface-card px-4 py-3 text-meta text-ink shadow-overlay"></p>
    @endif

    @if ($engine === 'epub')
        <x-reader.settings-panel variant="book" />
    @elseif ($engine === 'pages')
        <x-reader.settings-panel variant="pages" />
    @elseif ($engine === 'webtoon')
        <x-reader.settings-panel variant="strip" />
    @endif

    {{-- The end card: a book (EPUB, PDF) and a paged comic, after a forward move from the last page; a webtoon ends on "Next episode". --}}
    @if (in_array($engine, ['epub', 'pdf', 'pages'], true))
        <x-reader.finished :title="$media->title" :back-url="$backUrl" :next="$next" :comic="$engine === 'pages'" :series-end="$next === null && $media->series->isNotEmpty()" />
    @endif
</div>
