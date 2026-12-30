<?php

use App\Catalog\Ingestion\ProhibitedContent;
use App\Discovery\Recommendations\InteractionRecorder;
use App\Discovery\Search\SearchLogger;
use App\Discovery\SimilarMedia;
use App\Enums\ClassificationType;
use App\Enums\InteractionEvent;
use App\Models\DeweyClass;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaAiSummary;
use App\Models\MediaDeweyClass;
use App\Models\PlatformLink;
use App\Models\ReadingProgress;
use App\Models\Series;
use App\Platforms\PlatformRegistry;
use App\Reader\SourceChooser;
use App\Support\MetaDescription;
use App\Enums\AccessType;
use Illuminate\Support\Facades\Gate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Story')] class extends Component {
    #[Locked]
    public int $mediaId;

    /** The media mount found by its slug, so the first render does not look it up again; not part of the component state. */
    private ?Media $resolved = null;

    /**
     * A merged-away slug answers 301 to the story it became (keeping the query string);
     * an unknown or deleted one is a 404.
     */
    public function mount(string $slug): void
    {
        // The page is public now (P6-R5), so the route has no `verified`: a signed-in account that has not verified its email is still sent to do that first.
        if (auth()->user() !== null && ! auth()->user()->hasVerifiedEmail()) {
            abort(redirect()->route('verification.notice'));
        }

        $media = Media::resolveSlug($slug) ?? abort(404);

        // Never shown, to anyone: ingestion rejects such records, and this catches one that arrived another way (P6-R5).
        abort_if(ProhibitedContent::matches($media->title) || ProhibitedContent::matches((string) $media->description), 404);

        if ($media->slug !== $slug) {
            abort(redirect()->route('stories.show', [...request()->query(), 'slug' => $media->slug], 301));
        }

        // A mature or adult title is behind the same gate as every list of stories: opened directly, it answers with a page that says so and shows nothing of the title.
        if ($media->isGatedFor(auth()->user())) {
            abort(response()->view('stories.gated', status: 403));
        }

        $this->mediaId = $media->id;
        $this->resolved = $media;

        $this->recordVisit($media);
    }

    /**
     * Opening a story is a `view`; opening it from a search result (`?sq=`) is also a `click` on that search. The search only counts when it ran in this
     * very session, so a number typed into the address bar cannot credit someone else's search. An opted-out reader records nothing, and the check is skipped.
     */
    private function recordVisit(Media $media): void
    {
        $user = auth()->user();

        if ($user === null) {
            return;
        }

        $interactions = app(InteractionRecorder::class);
        $interactions->record($user, InteractionEvent::View, $media);

        $search = request()->query('sq');

        if (is_string($search) && ctype_digit($search) && $user->personalizationEnabled() && app(SearchLogger::class)->ranInThisSession((int) $search)) {
            $interactions->record($user, InteractionEvent::Click, $media, ['surface' => 'search', 'search_query_id' => (int) $search]);
        }
    }

    /**
     * Titled "{title} by {first creator}" (P6-R4: the first by position; no creator, no "by") and described by its synopsis, else a plain
     * sentence (Task 6.1).
     */
    public function render(): View
    {
        $media = $this->media;
        $author = $media->creators->sortBy('pivot.position')->first()?->name;
        $description = MetaDescription::make($media->description)
            ?? __(':title on Bookflix. See its summary, its series and where it sits in the library.', ['title' => $media->title]);

        return $this->view()
            ->title(filled($author) ? __(':title by :author', ['title' => $media->title, 'author' => $author]) : $media->title)
            ->layoutData(['flush' => true, 'band' => true, 'description' => $description]);
    }

    /**
     * The story with everything the page reads, so nothing lazy loads. The classes a reader may see (accepted, or pending with
     * enough confidence) come in one go, primary first, and double as the `publicPrimaryDewey` that <x-story-info> reads.
     */
    #[Computed]
    public function media(): Media
    {
        $media = ($this->resolved ?? Media::query()->findOrFail($this->mediaId))->load([
            'mediaType',
            'additionalTypes',
            'creators',
            'publishers',
            'genres',
            'themes',
            'tags',
            'shownWarnings',
            'series' => fn ($series) => $series->withCount(['media as volumes_count' => fn ($volumes) => $volumes->visibleTo(auth()->user())]),
            'relations' => fn ($relations) => $relations->visibleTo(auth()->user()),
            'externalIds.externalSource',
            'summary',
            ...(config('bookflix.ai.enabled') ? ['aiSummary'] : []),
        ]);

        $classes = $media->deweyClasses()->public()->with('deweyClass.parent')->orderBy('classification_type')->orderBy('id')->get();

        return $media
            ->setRelation('publicDeweyClasses', $classes)
            ->setRelation('publicPrimaryDewey', $classes->first(fn (MediaDeweyClass $class): bool => $class->classification_type === ClassificationType::Primary));
    }

    /**
     * The summary to lead the story with: only one written from the description as it is now (its hash is the description's), never for no description.
     * The model's summary wins over the extractive one when it is current (P11-R5); see summaryIsAi.
     */
    #[Computed]
    public function summaryText(): ?string
    {
        $description = $this->media->description;

        if (blank($description)) {
            return null;
        }

        $hash = hash('sha256', $description);
        $ai = $this->currentAiSummary();

        if ($ai !== null && hash_equals($ai->source_hash, $hash)) {
            return $ai->summary;
        }

        $summary = $this->media->summary;

        return $summary !== null && hash_equals($summary->source_hash, $hash) ? $summary->summary : null;
    }

    /**
     * Whether summaryText is the model's (and so carries the "AI-generated" label).
     */
    #[Computed]
    public function summaryIsAi(): bool
    {
        $ai = $this->currentAiSummary();

        return $ai !== null && filled($this->media->description) && hash_equals($ai->source_hash, hash('sha256', $this->media->description));
    }

    /**
     * The stored AI summary, only while AI is enabled (P11-R17); the kill switch does not hide it. With AI off it is never even loaded.
     */
    private function currentAiSummary(): ?MediaAiSummary
    {
        return config('bookflix.ai.enabled') ? $this->media->aiSummary : null;
    }

    /**
     * @return Collection<int, MediaDeweyClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return $this->media->getRelation('publicDeweyClasses');
    }

    #[Computed]
    public function primaryClass(): ?DeweyClass
    {
        return $this->media->publicPrimaryDewey?->deweyClass;
    }

    /**
     * The classes beyond the primary one, listed under "Also shelved in"; the primary has its own "Shelved in" link and ends the breadcrumb.
     *
     * @return Collection<int, MediaDeweyClass>
     */
    #[Computed]
    public function secondaryClasses(): Collection
    {
        return $this->classes->filter(fn (MediaDeweyClass $class): bool => $class->classification_type !== ClassificationType::Primary)->values();
    }

    /**
     * For each series of the story, the five volumes either side of it: all the page shows of a series (the count is `volumes_count`).
     *
     * @return array<int, Collection<int, Media>>
     */
    #[Computed]
    public function seriesWindows(): array
    {
        return $this->media->series->mapWithKeys(fn (Series $series): array => [$series->id => $series->window($this->media, viewer: auth()->user())])->all();
    }

    /**
     * The story before and after this one in its first series, or null for a standalone story.
     *
     * @return array{series: Series, previous: Media|null, next: Media|null}|null
     */
    #[Computed]
    public function neighbours(): ?array
    {
        $series = $this->media->series->first();

        if ($series === null) {
            return null;
        }

        $volumes = $this->seriesWindows[$series->id]->values();
        $index = $volumes->search(fn (Media $volume): bool => $volume->is($this->media));

        return [
            'series' => $series,
            'previous' => $index === false ? null : $volumes->get($index - 1),
            'next' => $index === false ? null : $volumes->get($index + 1),
        ];
    }

    /**
     * The file this reader opens from the story: their own upload first, else a verified public-domain or licensed one. Null when there is none, and
     * always for an account with no reader side (an admin). A guest gets a verified public-domain file, or one licensed worldwide (the gate's guest rule).
     */
    #[Computed]
    public function readSource(): ?\App\Models\ContentSource
    {
        return $this->readState['source'];
    }

    /**
     * The story's sources, loaded once (one query) and decided once: the file this reader opens, and the links out when there is none, those of
     * the official platforms apart from the rest. An array, not the source itself, because a computed property that returns null is worked out
     * again on every read.
     *
     * @return array{source: ?\App\Models\ContentSource, links: Collection<int, \App\Models\ContentSource>, platforms: Collection<int, PlatformLink>}
     */
    #[Computed]
    public function readState(): array
    {
        $user = auth()->user();

        if ($user !== null && ! Gate::forUser($user)->allows('use-reader-side')) {
            return ['source' => null, 'links' => new Collection, 'platforms' => new Collection];
        }

        $chooser = app(SourceChooser::class);
        $sources = \App\Models\ContentSource::query()->where('media_id', $this->media->id)->get();
        $source = $chooser->fromLoaded($user, $this->media, $sources);

        // A guest sees no links out, as before guests could read (Phase 6); only the file they may open.
        if ($user === null) {
            return ['source' => $source, 'links' => new Collection, 'platforms' => new Collection];
        }

        $registry = app(PlatformRegistry::class);
        $platforms = $registry->confirmed() === [] ? new Collection : $registry->visible(PlatformLink::query()->where('media_id', $this->media->id)->get());

        return [
            'source' => $source,
            'links' => $source === null ? $chooser->linksFrom($sources, $platforms->pluck('platform')->all()) : new Collection,
            'platforms' => $platforms,
        ];
    }

    /**
     * The red action's label: "Read your copy" for their own upload, else "Start reading", and "Continue reading · 42%" once they are part way through that file.
     *
     * @return array{label: string, own: bool}|null
     */
    #[Computed]
    public function readAction(): ?array
    {
        $source = $this->readSource;

        if ($source === null) {
            return null;
        }

        $progress = ReadingProgress::query()->where('user_id', auth()->id())->where('media_id', $this->mediaId)->where('content_source_id', $source->id)->first();
        $percent = $progress === null ? 0.0 : (float) $progress->percent;
        $own = $source->access_type === AccessType::UserOwned;

        return [
            'own' => $own,
            'label' => $percent > 0 && $percent < 100
                ? __('Continue reading · :percent%', ['percent' => ReadingProgress::label(floor($percent))])
                : ($own ? __('Read your copy') : __('Start reading')),
        ];
    }

    /**
     * The line under the red action for a file Bookflix hosts (P7-R9): where it is in the public domain when an admin recorded that, else its
     * license, then a reminder that this holds where it says. Null for the reader's own upload and when there is nothing to read.
     */
    #[Computed]
    public function readNotice(): ?string
    {
        $source = $this->readSource;

        if ($source === null || ! in_array($source->access_type, [AccessType::PublicDomain, AccessType::Licensed], true)) {
            return null;
        }

        $license = Str::squish((string) $source->license);
        $where = $source->access_type === AccessType::PublicDomain && filled($source->jurisdiction)
            ? __('Public domain in :place.', ['place' => $source->jurisdiction])
            : ($license === '' ? '' : rtrim($license, '.').'.');

        return ltrim($where.' '.__("Check your local laws if you're elsewhere."));
    }

    /**
     * The verified links to read the story elsewhere, only while Bookflix has nothing this reader can open (and only for an account with a reader side).
     *
     * @return Collection<int, \App\Models\ContentSource>
     */
    #[Computed]
    public function whereToRead(): Collection
    {
        return $this->readState['links'];
    }

    /**
     * Whether the reader follows the story on a platform while Bookflix also has a file for them: the "Where to read" card is hidden then, but
     * where they are in the series, and the question after they open an episode, still belong on this page.
     */
    #[Computed]
    public function followsElsewhere(): bool
    {
        return $this->readSource !== null
            && $this->readState['platforms']->isNotEmpty()
            && auth()->user()->follows()->where('media_id', $this->mediaId)->whereIn('platform', $this->readState['platforms']->pluck('platform'))->exists();
    }

    /**
     * @return Collection<int, Media>
     */
    #[Computed]
    public function similar(): Collection
    {
        return app(SimilarMedia::class)->for($this->media, viewer: auth()->user());
    }

    /**
     * The providers this story's data came from that want to be named, once each, with the link back when they ask for one.
     *
     * @return \Illuminate\Support\Collection<int, array{source: ExternalSource, url: string|null}>
     */
    #[Computed]
    public function attributions(): \Illuminate\Support\Collection
    {
        return $this->media->externalIds
            ->filter(fn ($externalId): bool => filled($externalId->externalSource->attribution) && ($externalId->externalSource->display_policy['show_attribution'] ?? true))
            ->unique('external_source_id')
            ->map(fn ($externalId): array => [
                'source' => $externalId->externalSource,
                'url' => ($externalId->externalSource->display_policy['link_back'] ?? false) ? $externalId->source_url : null,
            ])
            ->values();
    }
}; ?>

@php
    $media = $this->media;
    $creators = $media->creators->sortBy('pivot.position');
    $neighbours = $this->neighbours;
    $tabs = ['overview' => __('Overview')]
        + ($media->series->isNotEmpty() ? ['series' => __('Series')] : [])
        + ($media->relations->isNotEmpty() ? ['related' => __('Related')] : [])
        + ['reviews' => __('Reviews')];
    // `?tab=reviews` (the profile page's links to a reader's reviews) opens on that tab; anything else opens on Overview.
    $openTab = array_key_exists((string) request()->query('tab'), $tabs) ? (string) request()->query('tab') : 'overview';
@endphp

<div x-data>
    <header class="relative isolate overflow-hidden bg-surface-deep">
        @if ($media->cover_url)
            <img src="{{ $media->cover_url }}" alt="" width="256" height="384" decoding="async" aria-hidden="true" class="absolute inset-0 -z-20 size-full scale-125 object-cover opacity-50 blur-3xl">
        @endif
        {{-- The scrim keeps the text over the tinted band above AA contrast whatever the cover is. --}}
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-canvas via-canvas/75 to-canvas/60 lg:bg-linear-to-r lg:from-canvas/90 lg:via-canvas/75 lg:to-canvas/50"></div>

        <div class="px-gutter pt-22 pb-8 lg:pt-30 lg:pb-16">
            @if ($this->primaryClass)
                <x-dewey-breadcrumb :dewey-class="$this->primaryClass" :leaf="$media->title" />
            @endif

            <div class="mt-6 flex flex-col gap-8 lg:flex-row lg:items-center lg:gap-16">
                <div class="relative h-[19.5rem] w-[14.5rem] shrink-0 ps-3 sm:h-[26rem] sm:w-[19rem] lg:h-[27.5rem] lg:w-[20rem]">
                    <div class="origin-top-left scale-75 sm:scale-100">
                        <x-book-3d :media="$media" size="xl" tilt="24deg" interactive scene :title="$media->title" :alt="$media->coverAlt()" />
                    </div>
                </div>

                <div x-motion-reveal data-stagger="60" class="min-w-0 flex-1">
                    <h1 class="line-clamp-3 text-section tracking-tight text-balance text-ink md:text-title">{{ $media->title }}</h1>
                    @if ($media->alternative_titles !== [])
                        <p class="mt-2 line-clamp-2 max-w-prose text-meta text-ink-subtle">{{ __('Also known as') }} {{ implode(', ', $media->alternative_titles) }}</p>
                    @endif

                    @if ($creators->isNotEmpty())
                        <ul aria-label="{{ __('Creators') }}" class="mt-3 flex flex-wrap gap-x-4 text-body text-ink">
                            @foreach ($creators as $creator)
                                <li wire:key="creator-{{ $creator->id }}-{{ $creator->pivot->role->value }}" class="flex items-baseline gap-2">
                                    <a href="{{ route('search', ['q' => $creator->name]) }}" wire:navigate class="focus-ring inline-flex min-h-11 items-center rounded-control hover:underline">{{ $creator->name }}</a>
                                    <span class="text-legal text-ink-subtle">{{ Str::headline($creator->pivot->role->value) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($media->publishers->isNotEmpty())
                        <p class="mt-2 text-meta text-ink-subtle">{{ __('Published by') }} {{ $media->publishers->pluck('name')->implode(', ') }}</p>
                    @endif

                    {{-- The guide follows the title's own facts (alternative titles, creators, publisher), not the other way round. --}}
                    <p class="mt-3 max-w-prose text-body text-ink-subtle text-pretty">{{ __('Read the summary and see where this story sits in the library. Follow a genre, theme or class to find more like it.') }}</p>

                    <x-story-info :media="$media" :class-code="false" class="mt-3" />

                    <x-rating-display :average="$media->average_rating" :count="$media->ratings_count" class="mt-3" />

                    @if ($this->summaryText !== null)
                        {{-- The summary is whole sentences of the description; the description itself is one tap away, in place. --}}
                        <div x-data="{ open: false }" class="mt-4 max-w-prose">
                            @if ($this->summaryIsAi)
                                <x-ai-label class="mb-2" />
                            @endif

                            <p class="text-body text-ink-subtle text-pretty">{{ $this->summaryText }}</p>

                            <p x-show="open" id="story-description" style="display: none" class="mt-3 text-body text-ink-subtle text-pretty">{{ $media->description }}</p>

                            <button
                                type="button"
                                @click="open = ! open"
                                aria-expanded="false"
                                :aria-expanded="open"
                                aria-controls="story-description"
                                class="focus-ring -ms-1 inline-flex min-h-11 items-center rounded-control px-1 text-meta text-link hover:underline"
                            ><span x-text="open ? @js(__('Hide the full description')) : @js(__('Read the full description'))">{{ __('Read the full description') }}</span></button>
                        </div>
                    @elseif (filled($media->description))
                        <x-clamped-text class="mt-4">{{ $media->description }}</x-clamped-text>
                    @endif

                    <div class="mt-6 flex flex-wrap gap-3">
                        @if ($this->readAction)
                            <x-cta icon="book-open" :href="route('reader.show', $media->slug)" data-test="read-action">{{ $this->readAction['label'] }}</x-cta>
                        @endif

                        {{-- A guest gets a way in instead of the library controls (P6-R5); a reader's controls act only for a signed-in, verified reader. --}}
                        @guest
                            <x-cta variant="secondary" icon="plus" :href="route('login')" data-test="guest-sign-in">{{ __('Sign in to add to your library') }}</x-cta>
                        @else
                            <livewire:library-controls :media="$media" />
                        @endguest

                        @if ($neighbours)
                            <x-cta variant="secondary" icon="rectangle-stack" :href="route('series.show', $neighbours['series']->slug)" wire:navigate>{{ __('See the series') }}</x-cta>
                        @endif
                    </div>

                    @if ($this->readAction && $this->readAction['own'])
                        <p class="mt-3 text-meta text-ink-muted">{{ __('Your uploaded copy. Only you can read it.') }}</p>
                    @elseif ($this->readNotice)
                        <p class="mt-3 text-meta text-ink-muted" data-test="read-notice">
                            {{ $this->readNotice }}
                            <a href="{{ route('help.reading-apps') }}" class="focus-ring rounded-control text-ink-subtle underline underline-offset-4 hover:text-ink">{{ __('See free reading apps') }}</a>
                        </p>
                    @endif

                    @if ($neighbours)
                        @if ($neighbours['previous'] || $neighbours['next'])
                            <nav aria-label="{{ __('Series navigation') }}" class="mt-2 flex flex-wrap gap-x-6">
                                @if ($neighbours['previous'])
                                    <a href="{{ route('stories.show', $neighbours['previous']->slug) }}" wire:navigate rel="prev" class="focus-ring inline-flex min-h-11 items-center gap-1 rounded-control text-body text-link hover:underline">
                                        <flux:icon name="chevron-left" variant="micro" />
                                        <span><span class="text-ink-subtle">{{ __('Previous in series') }}</span> {{ $neighbours['previous']->title }}</span>
                                    </a>
                                @endif

                                @if ($neighbours['next'])
                                    <a href="{{ route('stories.show', $neighbours['next']->slug) }}" wire:navigate rel="next" class="focus-ring inline-flex min-h-11 items-center gap-1 rounded-control text-body text-link hover:underline">
                                        <span><span class="text-ink-subtle">{{ __('Next in series') }}</span> {{ $neighbours['next']->title }}</span>
                                        <flux:icon name="chevron-right" variant="micro" />
                                    </a>
                                @endif
                            </nav>
                        @endif
                    @endif
                </div>

                @if ($this->readSource === null && ($this->whereToRead->isNotEmpty() || $this->readState['platforms']->isNotEmpty()))
                    <x-where-to-read :links="$this->whereToRead" :platform-links="$this->readState['platforms']" :media="$media" />
                @elseif ($this->followsElsewhere)
                    <section aria-labelledby="following" class="w-full shrink-0 rounded-card border border-hairline bg-surface-card p-6 lg:w-[23rem] lg:self-start">
                        <h2 id="following" class="text-lead text-ink">{{ __('Following') }}</h2>
                        <livewire:platform-follow :media="$media" />
                    </section>
                @endif
            </div>
        </div>
    </header>

    <div class="px-gutter">
    <x-tabs :tabs="$tabs" :selected="$openTab" :label="__('Story sections')" class="mt-12 lg:mt-16">
        <x-slot:overview>
            <div class="flex max-w-prose flex-col gap-8">
                {{-- The breadcrumb ends on the shelf as the current place, so the shelf itself is linked here (Task 6.5). --}}
                @if ($this->primaryClass)
                    <section data-test="primary-shelf">
                        <h2 class="text-lead text-ink">{{ __('Shelved In') }}</h2>
                        <p class="mt-1 text-meta text-ink-subtle">{{ __('Where this story lives in the library. Open the shelf to see its neighbours.') }}</p>
                        <a href="{{ route('explore.show', $this->primaryClass->code) }}" wire:navigate class="focus-ring mt-2 inline-flex min-h-11 items-center gap-2 rounded-control text-body text-link hover:underline">
                            <span class="tabular-nums">{{ $this->primaryClass->code }}</span>
                            <span>{{ $this->primaryClass->name }}</span>
                        </a>
                    </section>
                @endif

                @if ($this->secondaryClasses->isNotEmpty())
                    <section>
                        <h2 class="text-lead text-ink">{{ __('Also Shelved In') }}</h2>
                        <p class="mt-1 text-meta text-ink-subtle">{{ __('Other places this story fits. Open a class to see its neighbours.') }}</p>
                        <ul class="mt-2 flex flex-col">
                            @foreach ($this->secondaryClasses as $class)
                                <li wire:key="class-{{ $class->id }}">
                                    <a href="{{ route('explore.show', $class->deweyClass->code) }}" wire:navigate class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-control text-body text-link hover:underline">
                                        <span class="tabular-nums">{{ $class->deweyClass->code }}</span>
                                        <span>{{ $class->deweyClass->name }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <div class="flex flex-wrap gap-x-10 gap-y-8">
                @foreach ([
                    'genres' => [__('Genres'), $media->genres, fn ($genre) => route('search', ['filters' => ['genres' => [$genre->slug]]])],
                    'themes' => [__('Themes'), $media->themes, fn ($theme) => route('search', ['filters' => ['themes' => [$theme->slug]]])],
                    'tags' => [__('Tags'), $media->tags, fn ($tag) => route('search', ['q' => $tag->name])],
                ] as $group => [$heading, $items, $link])
                    @if ($items->isNotEmpty())
                        <section>
                            <h2 class="text-lead text-ink">{{ $heading }}</h2>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($items as $item)
                                    <li wire:key="{{ $group }}-{{ $item->id }}">
                                        <x-chip :href="$link($item)" wire:navigate>{{ $item->name }}</x-chip>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
                </div>

                {{-- Only warnings recorded as present or disputed are listed; verified absent and unknown ones are never shown. --}}
                @if ($media->shownWarnings->isNotEmpty())
                    <x-accordion :title="__('Content Warnings')">
                        <ul class="list-disc ps-6">
                            @foreach ($media->shownWarnings as $warning)
                                <li wire:key="warning-{{ $warning->id }}">
                                    {{ $warning->name }}
                                    @if ($warning->pivot->status === \App\Enums\WarningStatus::Disputed)
                                        <span class="text-meta text-ink-subtle">({{ __('sources disagree') }})</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </x-accordion>
                @endif
            </div>
        </x-slot:overview>

        @if ($media->series->isNotEmpty())
            <x-slot:series>
                <div class="flex max-w-prose flex-col gap-8">
                    @foreach ($media->series as $series)
                        <section wire:key="series-{{ $series->id }}">
                            <h2 class="text-lead text-ink">
                                <a href="{{ route('series.show', $series->slug) }}" wire:navigate class="focus-ring inline-flex min-h-11 items-center rounded-control hover:underline">{{ $series->title }}</a>
                            </h2>

                            @php
                                // Five volumes either side of this one; the series page has the rest.
                                $window = $this->seriesWindows[$series->id];
                            @endphp

                            <ul class="mt-2">
                                @foreach ($window as $volume)
                                    <li wire:key="volume-{{ $series->id }}-{{ $volume->id }}">
                                        <x-series-item :media="$volume" :position="$volume->pivot->position" :label="$volume->pivot->label" :aria-current="$volume->is($media) ? 'true' : null" />
                                    </li>
                                @endforeach
                            </ul>

                            @if ($series->volumes_count > $window->count())
                                <a href="{{ route('series.show', $series->slug) }}" wire:navigate class="focus-ring mt-2 inline-flex min-h-11 items-center gap-1 rounded-control text-meta text-link hover:underline">
                                    {{ trans_choice('All :count volume|All :count volumes', $series->volumes_count) }}<flux:icon name="arrow-right" variant="micro" class="size-4" />
                                </a>
                            @endif
                        </section>
                    @endforeach
                </div>
            </x-slot:series>
        @endif

        @if ($media->relations->isNotEmpty())
            <x-slot:related>
                <div class="max-w-prose">
                    <h2 class="text-lead text-ink">{{ __('Related Stories') }}</h2>
                    <p class="mt-1 text-meta text-ink-subtle">{{ __('Sequels, spin-offs and other titles connected to this one.') }}</p>

                    <ul class="mt-2">
                        @foreach ($media->relations as $related)
                            <li wire:key="related-{{ $related->id }}-{{ $related->pivot->relation }}">
                                <x-series-item :media="$related" :label="Str::headline($related->pivot->relation)" />
                            </li>
                        @endforeach
                    </ul>
                </div>
            </x-slot:related>
        @endif

        {{-- Lazy: the reviews load the first time the tab is shown, so opening a story reads nothing of them. --}}
        <x-slot:reviews>
            <livewire:story-reviews :media-id="$media->id" lazy :key="'reviews-'.$media->id" />
        </x-slot:reviews>
    </x-tabs>

    </div>

    @if ($this->similar->isNotEmpty())
        <x-shelf bleed :title="__('More Like This')" :description="__('Stories that share this one’s genres and themes. Open one to keep going.')" previews="quick-view-similar" class="mt-12 lg:mt-16">
            @foreach ($this->similar as $similar)
                <li wire:key="similar-{{ $similar->id }}" class="shrink-0">
                    <x-story-preview :media="$similar">
                        <x-cover-tile :media="$similar" />
                    </x-story-preview>
                </li>
            @endforeach
        </x-shelf>
    @endif

    @if ($this->attributions->isNotEmpty())
        <footer class="mx-gutter mt-12 border-t border-hairline pt-6 lg:mt-16">
            <h2 class="text-meta text-ink-subtle">{{ __('Data from') }}</h2>

            <ul class="mt-2 flex flex-col gap-1 text-legal text-ink-subtle">
                @foreach ($this->attributions as $attribution)
                    <li wire:key="attribution-{{ $attribution['source']->id }}">
                        {{ $attribution['source']->attribution }}
                        @if ($attribution['url'])
                            <a href="{{ $attribution['url'] }}" rel="noopener nofollow" class="focus-ring rounded-control text-link underline">{{ __('View on :source', ['source' => $attribution['source']->name]) }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </footer>
    @endif
</div>
