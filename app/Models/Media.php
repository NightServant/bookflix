<?php

namespace App\Models;

use App\Access\MatureAccess;
use App\Classification\DeweyCounts;
use App\Discovery\Search\SearchTextBuilder;
use App\Enums\AgeRating;
use App\Enums\ClassificationType;
use App\Enums\CoverPolicy;
use App\Enums\PublicationStatus;
use App\Enums\ReviewStatus;
use App\Enums\WarningStatus;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Scout\Attributes\SearchUsingFullText;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $slug
 * @property int $media_type_id
 * @property string $title
 * @property list<string> $alternative_titles
 * @property string|null $description
 * @property string|null $cover_url
 * @property string|null $cover_path
 * @property Carbon|null $published_on
 * @property int|null $publication_year
 * @property string|null $language
 * @property string|null $country_of_origin
 * @property string|null $volume_number
 * @property string|null $chapter_number
 * @property string|null $issue_number
 * @property string|null $format
 * @property AgeRating $age_rating The audience rating (all ages, children, teen, mature teen, mature, adult); the editorial demographic is a separate facet.
 * @property list<string> $content_warnings Deprecated: the pre-taxonomy list of warning names, kept readable until the filters switch over. Warnings live in `media_content_warnings` (see warnings()).
 * @property PublicationStatus $status
 * @property int|null $page_count
 * @property int|null $chapter_count
 * @property string|null $average_rating
 * @property int $ratings_count
 * @property float $popularity_score
 * @property string $search_text
 * @property list<string> $locked_fields
 * @property int|null $merged_into_id
 * @property int|null $primary_external_source_id The provider whose re-syncs may overwrite this media; kept through merges.
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'slug',
    'media_type_id',
    'title',
    'alternative_titles',
    'description',
    'cover_url',
    'cover_path',
    'published_on',
    'publication_year',
    'language',
    'country_of_origin',
    'volume_number',
    'chapter_number',
    'issue_number',
    'format',
    'age_rating',
    'content_warnings',
    'status',
    'page_count',
    'chapter_count',
    'average_rating',
    'ratings_count',
    'search_text',
    'locked_fields',
    'merged_into_id',
    'primary_external_source_id',
])]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory, Searchable, SoftDeletes;

    /** The trending blend as SQL, with one `?` for `trendingWeight()`. Needs the `media_popularity` join `scopeTrending` adds. */
    public const TRENDING_BLEND = '(media.popularity_score + ? * coalesce(media_popularity.trending_percentile, 0))';

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'alternative_titles' => '[]',
        'content_warnings' => '[]',
        'locked_fields' => '[]',
        'age_rating' => 'unknown',
        'status' => 'unknown',
        'ratings_count' => 0,
        'search_text' => '',
    ];

    /** Set only by rememberMatureGenre; null means the database is asked. Not an attribute, so it is never saved. */
    private ?bool $hasMatureGenre = null;

    protected static function booted(): void
    {
        static::creating(function (Media $media): void {
            if (blank($media->slug)) {
                $media->slug = static::uniqueSlug($media->title, $media->publication_year);
            }
        });

        // A removed (merges included) or restored media enters or leaves every class count, so the cached counts are dropped once the change is committed.
        $flushCounts = fn () => DB::afterCommit(fn () => app(DeweyCounts::class)->flush());

        static::deleted($flushCounts);
        static::restored($flushCounts);
    }

    /**
     * The cover a page shows: the stored URL, or our own copy (see CoverController) when the host's source caches covers, as MangaDex
     * refuses its images to other sites. The column keeps the upstream URL, which coverSourceUrl() reads.
     *
     * @return Attribute<string|null, never>
     */
    protected function coverUrl(): Attribute
    {
        return Attribute::get(fn (?string $url): ?string => $this->getKey() === null ? $url : static::displayCover((int) $this->getKey(), $url));
    }

    /**
     * The stored, upstream cover URL: what the proxy fetches.
     */
    public function coverSourceUrl(): ?string
    {
        return $this->attributes['cover_url'] ?? null;
    }

    /**
     * The same-origin cover URL the 3D scene textures. `v` changes with `cover_url`, so a replaced cover busts the immutable cache.
     */
    public function coverProxyUrl(): string
    {
        return route('covers.show', [$this, 'v' => substr(sha1((string) $this->coverSourceUrl()), 0, 8)]);
    }

    /**
     * The small blurred-backdrop copy of a cover we already serve ourselves (see CoverController), or null for a hotlinked cover:
     * the proxy never follows redirects (Open Library), so a cover it does not serve already keeps its own URL.
     */
    public function coverBackdropUrl(): ?string
    {
        $url = $this->coverSourceUrl();

        return $url !== null && $this->cover_url !== $url
            ? route('covers.show', ['media' => $this->getKey(), 'v' => substr(sha1($url), 0, 8), 'size' => 'backdrop'], false)
            : null;
    }

    /**
     * The widths the cover proxy serves a cover at (`covers.show?w=`), as WebP: a tile's 1x, 2x and 3x (Task 6.6).
     *
     * @var list<int>
     */
    public const COVER_WIDTHS = [160, 320, 480];

    /**
     * A cover we serve ourselves at each of `COVER_WIDTHS`, as a srcset, or null for a hotlinked cover: resizing one would route it through
     * our server (P6-R6), the same condition as `coverBackdropUrl()`.
     */
    public function coverSrcset(): ?string
    {
        $url = $this->coverSourceUrl();

        if ($url === null || $this->cover_url === $url) {
            return null;
        }

        $version = substr(sha1($url), 0, 8);

        return collect(self::COVER_WIDTHS)
            ->map(fn (int $width): string => route('covers.show', ['media' => $this->getKey(), 'v' => $version, 'w' => $width], false).' '.$width.'w')
            ->implode(', ');
    }

    /**
     * The alt text of a cover that stands alone, with no title beside it in the same link (D2-10): "Cover of {title} by {first creator}"
     * when the creators are loaded, else "Cover of {title}". It never queries.
     */
    public function coverAlt(): string
    {
        $author = $this->relationLoaded('creators') ? $this->creators->sortBy('pivot.position')->first()?->name : null;

        return filled($author)
            ? __('Cover of :title by :author', ['title' => $this->title, 'author' => $author])
            : __('Cover of :title', ['title' => $this->title]);
    }

    /**
     * The cover to show for a stored URL, for raw rows that skip the model: our copy when the host's source caches covers, else the URL as is.
     */
    public static function displayCover(int $id, ?string $url): ?string
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return $host !== '' && in_array($host, self::cachedCoverHosts(), true)
            ? route('covers.show', ['media' => $id, 'v' => substr(sha1((string) $url), 0, 8)], false)
            : $url;
    }

    /**
     * The hosts of the sources whose cover policy is `cache`, looked up once a request.
     *
     * @return list<string>
     */
    public static function cachedCoverHosts(): array
    {
        return once(function (): array {
            $hosts = [];

            foreach (ExternalSource::query()->where('cover_policy', CoverPolicy::Cache)->pluck('key') as $key) {
                array_push($hosts, ...array_values(config("bookflix.providers.{$key}.allowed_hosts", [])));
            }

            return $hosts;
        });
    }

    /**
     * A slug no media (soft-deleted included) uses yet: the title slug, then with the year, then numbered.
     * One query reads every slug that could clash, so a title hundreds of media share (every title that slugs
     * to "untitled") costs no more than a new one.
     */
    public static function uniqueSlug(string $title, ?int $year = null): string
    {
        $base = Str::slug($title) ?: 'untitled';

        // Str::slug leaves only letters, digits and dashes, so the pattern needs no LIKE escaping.
        $taken = static::withTrashed()
            ->where(fn (Builder $query) => $query->where('slug', $base)->orWhere('slug', 'like', "{$base}-%"))
            ->pluck('slug')
            ->flip();

        $slug = $base;

        if ($year !== null && $taken->has($slug)) {
            $slug .= "-{$year}";
        }

        $prefix = $slug;

        for ($number = 2; $taken->has($slug); $number++) {
            $slug = "{$prefix}-{$number}";
        }

        return $slug;
    }

    /**
     * The media a public slug points at: the media itself, or the winner when the slug was merged away.
     * Null for an unknown slug or one that was plainly deleted (a merge target that was deleted too counts as gone).
     */
    public static function resolveSlug(string $slug): ?self
    {
        $media = static::withTrashed()->where('slug', $slug)->first();

        if ($media?->merged_into_id !== null) {
            return static::find($media->merged_into_id);
        }

        return $media?->trashed() ? null : $media;
    }

    /**
     * A few of the most-rated stories with a cover, as plain arrays cached for an hour, for decoration (the auth panel, empty states):
     * a decorative book must never cost a query per visit.
     *
     * @return list<array{title: string, cover: string}>
     */
    public static function showcaseCovers(): array
    {
        // Seen by guests (the sign-in panel) and kept for an hour, so it is the gated list.
        return Cache::remember('media:showcase-covers:v3', now()->addHour(), fn (): array => array_values(static::query()
            ->trending(3)
            ->visibleTo(null)
            ->whereNotNull('media.cover_url')
            ->limit(3)
            ->get(['media.id', 'media.title', 'media.cover_url'])
            ->map(fn (self $media): array => ['title' => $media->title, 'cover' => (string) $media->cover_url])
            ->all()));
    }

    /**
     * Rebuild the lowercased, accent-folded names that search reads (see SearchTextBuilder), after the relations may have changed.
     */
    public function refreshSearchText(): void
    {
        $this->load(SearchTextBuilder::RELATIONS);

        $this->update(['search_text' => app(SearchTextBuilder::class)->build($this)]);
    }

    /**
     * Scout's database engine searches the table itself, and only this column, through the `media_search_fts` index.
     *
     * @return array{search_text: string}
     */
    #[SearchUsingFullText(['search_text'], ['language' => 'simple'])]
    public function toSearchableArray(): array
    {
        return ['search_text' => $this->search_text];
    }

    /**
     * Merged and deleted media stay out of every index.
     */
    public function shouldBeSearchable(): bool
    {
        return ! $this->trashed() && $this->merged_into_id === null;
    }

    /**
     * Media that is not a merge loser: the live, public catalogue (deleted media is already hidden by the soft-delete scope).
     *
     * @param  Builder<Media>  $query
     */
    public function scopeUnmerged(Builder $query): void
    {
        $query->whereNull('media.merged_into_id');
    }

    /**
     * The access gate: media a reader who has not opted in to mature titles may not see, left out. An adult-rated work is gated, and so is any work
     * tagged with a mature genre (a genre whose primary parent is the mature family). Applied by the query layer wherever media is listed
     * (see scopeVisibleTo), never by a filter, so no URL or filter value can lift it.
     *
     * @param  Builder<Media>  $query
     */
    public function scopeWithoutMature(Builder $query): void
    {
        $query->where('media.age_rating', '!=', AgeRating::Adult->value)
            ->whereNotExists(fn ($rows) => $rows->select(DB::raw(1))
                ->from('media_genres')
                ->join('genres', 'genres.id', '=', 'media_genres.genre_id')
                ->whereColumn('media_genres.media_id', 'media.id')
                ->where('genres.is_mature', true));
    }

    /**
     * Media this reader may see: everything for a reader who turned on mature titles and confirmed they are 18 or older (see MatureAccess),
     * everything but gated media for any other reader, and for a guest (null) always. Use it on every query that lists media to a reader.
     *
     * @param  Builder<Media>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $query->unless(MatureAccess::allows($viewer), fn (Builder $media) => $media->withoutMature());
    }

    /**
     * Whether this work is behind the access gate: it is adult-rated or tagged with a mature genre (one query unless it is adult-rated or the
     * caller already asked for a whole list, see rememberMatureGenre).
     */
    public function isRestricted(): bool
    {
        return $this->age_rating === AgeRating::Adult || ($this->hasMatureGenre ?? $this->genres()->where('genres.is_mature', true)->exists());
    }

    /**
     * Tell this instance whether the story has a mature genre, for a caller that read it for a whole list in one query.
     */
    public function rememberMatureGenre(bool $has): void
    {
        $this->hasMatureGenre = $has;
    }

    /**
     * Whether the reader is kept from this work: it is restricted and they have not opted in. Skips the lookup for a reader who may see everything.
     */
    public function isGatedFor(?User $viewer): bool
    {
        return ! MatureAccess::allows($viewer) && $this->isRestricted();
    }

    public static function trendingWeight(): float
    {
        return (float) config('bookflix.recommendations.trending_weight');
    }

    /**
     * The stories with the strongest popularity, best first: the provider signal (`media.popularity_score`, 0 to 1) plus Bookflix's own
     * activity, `trending_weight × trending_percentile` (`media_popularity`: the rank of the last 30 days' interactions among the media
     * that had any, 0 for the rest). Ties go to the most rated, then the newest.
     *
     * Bookflix's signal only adds, and at most `trending_weight` (0.05), so it reorders stories whose provider scores are close but never lifts
     * a barely known story over the catalog's favourites. With no interactions, or before the view is first refreshed, the order is the
     * provider's alone. The join is a left one: media without a view row still appear.
     *
     * Ordering the whole catalog by the blend cannot use the `media_trending_score_idx` index. With `$limit` (the number of rows the caller takes)
     * the query is narrowed first to the stories that can be among them: the first `$limit` of the filtered query in the index's order
     * (provider score), plus those with activity (`trending_percentile > 0`). That is exact: the blend only adds to the stories with activity, so a
     * story without any that makes the top `$limit` by blend is already in the top `$limit` by score. The narrowing is applied just before the
     * query runs, so it sees every filter the caller chained, before or after this scope. Without a limit the whole filtered set is ordered by the
     * blend, as before: right, but a full sort.
     *
     * @param  Builder<Media>  $query
     */
    public function scopeTrending(Builder $query, ?int $limit = null): void
    {
        $query->unmerged();

        if ($limit !== null) {
            $query->getQuery()->beforeQuery(function (QueryBuilder $base) use ($limit): void {
                // The first `$limit` of what the caller filtered, in the order of the index; a new builder with the same tables and conditions (a
                // copy of `$base` would carry this callback along and narrow itself).
                $top = $base->newQuery()->from($base->from)->select('media.id');
                $top->joins = $base->joins;
                $top->wheres = $base->wheres;
                $top->bindings['join'] = $base->bindings['join'];
                $top->bindings['where'] = $base->bindings['where'];
                $top->orderByDesc('media.popularity_score')->orderByDesc('media.ratings_count')->orderByRaw('media.published_on desc nulls last')->orderByDesc('media.id')
                    ->limit($limit);

                // One `in (… union …)`, so the planner can read the few ids and look them up, instead of testing every row against two lists.
                $base->whereIn('media.id', $top->union(
                    $base->newQuery()->select('media_id')->from('media_popularity')->where('trending_percentile', '>', 0),
                ));

                self::joinBlend($base);
            });

            return;
        }

        self::joinBlend($query->getQuery());
    }

    /**
     * The `media_popularity` join and the order of the blend.
     */
    private static function joinBlend(QueryBuilder $query): void
    {
        $query->leftJoin('media_popularity', 'media_popularity.media_id', '=', 'media.id')
            ->orderByRaw(self::TRENDING_BLEND.' desc', [self::trendingWeight()])
            ->orderByDesc('media.ratings_count')
            ->orderByRaw('media.published_on desc nulls last')
            ->orderByDesc('media.id');
    }

    /**
     * Media that are any of these types, as their main type or one they also are (a comic book series collected as a graphic novel is both).
     * Every type filter goes through here, so a book is found under each of its types. An unknown slug matches nothing.
     *
     * @param  Builder<Media>  $query
     * @param  list<string>  $slugs
     */
    public function scopeOfTypes(Builder $query, array $slugs): void
    {
        $query->where(fn (Builder $typed) => $typed
            ->whereIn('media.media_type_id', MediaType::query()->whereIn('slug', $slugs)->select('id'))
            ->orWhereHas('additionalTypes', fn (Builder $types) => $types->whereIn('media_types.slug', $slugs)));
    }

    /**
     * Media with any of these genres, or any genre below them: selecting a family includes its subgenres.
     * Several slugs mean any of them. An unknown slug matches nothing.
     *
     * @param  Builder<Media>  $query
     * @param  list<string>  $slugs
     */
    public function scopeInGenres(Builder $query, array $slugs): void
    {
        $query->whereRaw(
            'exists (select 1 from media_genres where media_genres.media_id = media.id and media_genres.genre_id in ('.Genre::TREE_IDS_SQL.'))',
            [Genre::slugArray($slugs)],
        );
    }

    /**
     * Media without any of these warnings recorded as present or disputed. Verified absent and unknown media stay in: unknown is never treated as a warning, nor as safe.
     *
     * @param  Builder<Media>  $query
     * @param  list<string>  $slugs
     */
    public function scopeWithoutWarnings(Builder $query, array $slugs): void
    {
        $query->whereNotExists(fn ($rows) => $rows->select(DB::raw(1))
            ->from('media_content_warnings')
            ->whereColumn('media_content_warnings.media_id', 'media.id')
            ->whereIn('media_content_warnings.status', WarningStatus::shownValues())
            ->whereIn('media_content_warnings.content_warning_id', ContentWarning::query()->whereIn('slug', $slugs)->select('id')));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'alternative_titles' => 'array',
            'content_warnings' => 'array',
            'locked_fields' => 'array',
            'published_on' => 'date',
            'age_rating' => AgeRating::class,
            'status' => PublicationStatus::class,
        ];
    }

    /**
     * @return BelongsTo<MediaType, $this>
     */
    public function mediaType(): BelongsTo
    {
        return $this->belongsTo(MediaType::class);
    }

    /**
     * The other types the work also is, besides its main one (a graphic novel that is also a comic book series), by name.
     *
     * @return BelongsToMany<MediaType, $this, Pivot, 'pivot'>
     */
    public function additionalTypes(): BelongsToMany
    {
        return $this->belongsToMany(MediaType::class, 'media_additional_types')->withTimestamps()->orderBy('media_types.name');
    }

    /**
     * @return BelongsToMany<Creator, $this, MediaCreator, 'pivot'>
     */
    public function creators(): BelongsToMany
    {
        return $this->belongsToMany(Creator::class, 'media_creators')
            ->using(MediaCreator::class)
            ->withPivot(['role', 'position'])
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Publisher, $this, Pivot, 'pivot'>
     */
    public function publishers(): BelongsToMany
    {
        return $this->belongsToMany(Publisher::class, 'media_publishers')->withPivot('region')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Series, $this, Pivot, 'pivot'>
     */
    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Series::class, 'media_series')->withPivot(['position', 'label'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<Genre, $this, Pivot, 'pivot'>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'media_genres')->withTimestamps();
    }

    /**
     * The creator licences that cover this story, in force or not (App\Licensing\LicenseGate).
     *
     * @return BelongsToMany<ContentLicense, $this>
     */
    public function licenses(): BelongsToMany
    {
        return $this->belongsToMany(ContentLicense::class, 'content_license_media');
    }

    /**
     * @return BelongsToMany<Theme, $this, Pivot, 'pivot'>
     */
    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(Theme::class, 'media_themes')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Tag, $this, Pivot, 'pivot'>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'media_tags')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Trope, $this, Pivot, 'pivot'>
     */
    public function tropes(): BelongsToMany
    {
        return $this->belongsToMany(Trope::class, 'media_tropes')->withTimestamps();
    }

    /**
     * The editorial demographics (shonen, seinen, young adult...). Not an age rating.
     *
     * @return BelongsToMany<Demographic, $this, Pivot, 'pivot'>
     */
    public function demographics(): BelongsToMany
    {
        return $this->belongsToMany(Demographic::class, 'media_demographics')->withTimestamps();
    }

    /**
     * Every warning this media has a recorded status for (present, absent, unknown or disputed). A warning with no row is unknown, not absent.
     *
     * @return BelongsToMany<ContentWarning, $this, MediaContentWarning, 'pivot'>
     */
    public function warnings(): BelongsToMany
    {
        return $this->belongsToMany(ContentWarning::class, 'media_content_warnings')
            ->using(MediaContentWarning::class)
            ->withPivot(['status', 'source'])
            ->withTimestamps()
            ->orderBy('content_warnings.sort');
    }

    /**
     * The warnings a reader is shown: present or disputed. Verified absent and unknown ones are never listed.
     *
     * @return BelongsToMany<ContentWarning, $this, MediaContentWarning, 'pivot'>
     */
    public function shownWarnings(): BelongsToMany
    {
        return $this->warnings()->wherePivotIn('status', WarningStatus::shownValues());
    }

    /**
     * @return BelongsToMany<Character, $this, Pivot, 'pivot'>
     */
    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'media_characters')->withPivot('role')->withTimestamps();
    }

    /**
     * What readers say: the extractive summary of the story's published reviews, when the summarize job has written one (see ReviewSummary).
     *
     * @return HasOne<ReviewSummary, $this>
     */
    public function reviewSummary(): HasOne
    {
        return $this->hasOne(ReviewSummary::class);
    }

    /**
     * The extractive summary of the description, when the summarize job has written one (see MediaSummary).
     *
     * @return HasOne<MediaSummary, $this>
     */
    public function summary(): HasOne
    {
        return $this->hasOne(MediaSummary::class);
    }

    /**
     * The model-written summary of the description, when the summarize job has written one (see MediaAiSummary).
     *
     * @return HasOne<MediaAiSummary, $this>
     */
    public function aiSummary(): HasOne
    {
        return $this->hasOne(MediaAiSummary::class);
    }

    /**
     * @return HasMany<MediaExternalId, $this>
     */
    public function externalIds(): HasMany
    {
        return $this->hasMany(MediaExternalId::class);
    }

    /**
     * @return HasMany<ExternalReview, $this>
     */
    public function externalReviews(): HasMany
    {
        return $this->hasMany(ExternalReview::class);
    }

    /**
     * @return HasMany<ExternalRating, $this>
     */
    public function externalRatings(): HasMany
    {
        return $this->hasMany(ExternalRating::class);
    }

    /**
     * Related media (sequel, adaptation, ...); the kind of relation is the pivot `relation`.
     *
     * @return BelongsToMany<Media, $this, Pivot, 'pivot'>
     */
    public function relations(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'media_relations', 'media_id', 'related_media_id')
            ->withPivot('relation')
            ->withTimestamps();
    }

    /**
     * @return HasMany<MediaDeweyClass, $this>
     */
    public function deweyClasses(): HasMany
    {
        return $this->hasMany(MediaDeweyClass::class);
    }

    /**
     * The live primary class: any primary that has not been rejected.
     *
     * @return HasOne<MediaDeweyClass, $this>
     */
    public function primaryDewey(): HasOne
    {
        return $this->hasOne(MediaDeweyClass::class)
            ->where('classification_type', ClassificationType::Primary)
            ->where('review_status', '!=', ReviewStatus::Rejected);
    }

    /**
     * The primary class a reader may see on the story (accepted, or pending with enough confidence).
     *
     * @return HasOne<MediaDeweyClass, $this>
     */
    public function publicPrimaryDewey(): HasOne
    {
        return $this->hasOne(MediaDeweyClass::class)->publicPrimary();
    }

    /**
     * Media whose public primary class is the given class or one below it.
     *
     * @param  Builder<Media>  $query
     */
    public function scopeInDeweySubtree(Builder $query, DeweyClass $class): void
    {
        $query->whereHas('deweyClasses', fn (Builder $rows) => $rows->publicPrimary()->whereIn('dewey_class_id', DeweyClass::subtree($class)->select('id')));
    }
}
