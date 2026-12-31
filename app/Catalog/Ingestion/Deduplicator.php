<?php

namespace App\Catalog\Ingestion;

use App\Actions\Library\RemoveFromCollection;
use App\Catalog\Classification\Reclassifier;
use App\Catalog\Data\NormalizedMedia;
use App\Enums\ClassificationType;
use App\Enums\DuplicateStatus;
use App\Enums\ReviewStatus;
use App\Enums\WarningStatus;
use App\Jobs\RecalculateMediaRating;
use App\Models\CollectionItem;
use App\Models\Creator;
use App\Models\DuplicateCandidate;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaDeweyClass;
use App\Models\MediaExternalId;
use App\Models\MediaType;
use App\Social\ReviewSummaries;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class Deduplicator
{
    private const MAX_MERGE_HOPS = 20;

    /**
     * Pivot tables that follow a media row.
     *
     * @var list<string>
     */
    private const PIVOTS = ['media_creators', 'media_publishers', 'media_series', 'media_genres', 'media_themes', 'media_tropes', 'media_demographics', 'media_tags', 'media_characters', 'content_license_media'];

    /**
     * A title lowercased, unaccented, stripped of punctuation and single-spaced, for trigram similarity.
     */
    private const NORMALIZE = "trim(regexp_replace(regexp_replace(unaccent(lower(%s)), '[[:punct:]]', ' ', 'g'), '\\s+', ' ', 'g'))";

    /**
     * The existing media this record is the same work as, or null.
     *
     * Auto-merge bands (A9): an ISBN-13 or cross id already on a media, or a near-identical title
     * (same family) that also shares a creator and has a year within the window.
     */
    public function match(NormalizedMedia $incoming): ?Media
    {
        return $this->matchByExternalId($incoming)
            ?? $this->similar($incoming)->firstWhere('auto', true)['media']
            ?? null;
    }

    /**
     * What match() and candidates() give, from one title search instead of two: the existing media this record is the same work as (or null),
     * and the review candidates a new media would get. The candidates are null when an external id matched, as no title search ran then;
     * ask candidates() if that match turns out to be gone.
     *
     * @return array{0: ?Media, 1: Collection<int, array{media: Media, score: float}>|null}
     */
    public function matchAndCandidates(NormalizedMedia $incoming): array
    {
        $byId = $this->matchByExternalId($incoming);

        if ($byId !== null) {
            return [$byId, null];
        }

        $similar = $this->similar($incoming);

        return [
            $similar->firstWhere('auto', true)['media'] ?? null,
            $similar->where('auto', false)->map(fn (array $hit): array => ['media' => $hit['media'], 'score' => $hit['score']])->values(),
        ];
    }

    /**
     * The form of the manga, manhwa or manhua this record is a translation or edition of: a near-identical title, a shared creator, an original no
     * younger than it, and an original from a provider that names the format (AniList, MangaDex, MangaUpdates). The pair stays a review candidate,
     * not a merge (D-21: a year gap never auto-merges), but the form is the work's in every language. `$except` is the record's own media,
     * which must not vouch for itself.
     */
    public function originalForm(NormalizedMedia $incoming, ?int $except = null): ?string
    {
        $formats = ExternalSource::query()->whereIn('key', Reclassifier::FORMAT_PROVIDERS)->pluck('id')->all();

        $original = $this->similar($incoming)->first(fn (array $hit): bool => $hit['media']->id !== $except
            && $hit['title'] >= (float) config('bookflix.dedup.auto_title_similarity')
            && in_array($hit['media']->mediaType->slug, ['manga', 'manhwa', 'manhua'], true)
            && in_array($hit['media']->primary_external_source_id, $formats, true)
            && ($incoming->publicationYear === null || $hit['media']->publication_year === null || $incoming->publicationYear >= $hit['media']->publication_year)
            && $hit['shared']);

        return $original['media']->mediaType->slug ?? null;
    }

    /**
     * Same-family media with a similar title that did not qualify for auto-merge, best first.
     *
     * @return Collection<int, array{media: Media, score: float}>
     */
    public function candidates(NormalizedMedia $incoming): Collection
    {
        return $this->similar($incoming)
            ->where('auto', false)
            ->map(fn (array $hit): array => ['media' => $hit['media'], 'score' => $hit['score']])
            ->values();
    }

    /**
     * Record review candidates for a media. Pairs are stored once whichever side is passed first, and re-recording only refreshes the score.
     *
     * @param  Collection<int, array{media: Media, score: float}>  $candidates
     */
    public function recordCandidates(Media $media, Collection $candidates): void
    {
        DuplicateCandidate::upsert(
            $candidates->map(fn (array $candidate): array => [
                'media_id' => min($media->id, $candidate['media']->id),
                'duplicate_media_id' => max($media->id, $candidate['media']->id),
                'score' => $candidate['score'],
            ])->all(),
            ['media_id', 'duplicate_media_id'],
            ['score'],
        );
    }

    /**
     * Score a media already in the catalogue against the rest as if it were coming in now, and record every pair from the review floor up,
     * those an import would have merged as well: nothing is merged here, an admin confirms each pair. Re-recording refreshes a pair's score.
     */
    public function rescan(Media $media): void
    {
        $media->loadMissing(['creators', 'mediaType']);

        $this->recordCandidates($media, $this->similar(new NormalizedMedia(
            title: $media->title,
            mediaTypeSlug: $media->mediaType->slug,
            alternativeTitles: $media->alternative_titles,
            credits: array_values($media->creators->map(fn (Creator $creator): string => $creator->name)->all()),
            publicationYear: $media->publication_year,
        ))->reject(fn (array $hit): bool => $hit['media']->is($media))->map(fn (array $hit): array => ['media' => $hit['media'], 'score' => $hit['score']]));
    }

    /**
     * Lock a media row and return the live media it stands for, or null when it was removed outright. A media that was
     * merged away meanwhile hands over to its winner (followed through chains), so work aimed at a stale match lands on the survivor.
     * Call inside a transaction; the returned row stays locked until it ends.
     */
    public function lockLive(Media $media): ?Media
    {
        $id = $media->id;

        for ($hops = 0; $hops < self::MAX_MERGE_HOPS && $id !== null; $hops++) {
            $row = Media::withTrashed()->lockForUpdate()->find($id);

            if ($row === null || ! $row->trashed()) {
                return $row;
            }

            $id = $row->merged_into_id;
        }

        return null;
    }

    /**
     * Fold the loser into the winner: external ids, Dewey classes, pivot rows and relations move over, the readers' data follows (see
     * moveUserData), the winner's search text is rebuilt, the pair being merged is closed and every other pending pair of the loser is
     * repointed at the winner, then the loser is soft deleted and points at the winner so its URL can still resolve (media already merged
     * into the loser follow along). Once the merge has committed the winner's reader rating is recalculated, since it now holds more scores.
     *
     * Both rows are locked and re-checked first: a loser that is already gone is a no-op, and a winner merged away meanwhile
     * is replaced by the media it went into.
     *
     * @throws RuntimeException when the winner was removed outright
     */
    public function merge(Media $winner, Media $loser, ?int $resolvedBy = null): void
    {
        DB::transaction(function () use ($winner, $loser, $resolvedBy): void {
            $locked = Media::withTrashed()->whereIn('id', [$winner->id, $loser->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $loser = $locked->get($loser->id);

            if ($loser === null || $loser->trashed()) {
                return;
            }

            $winner = $this->lockLive($winner) ?? throw new RuntimeException('The media to keep was removed.');

            if ($winner->is($loser)) {
                return;
            }

            $loser->externalIds()->update(['media_id' => $winner->id]);

            foreach (self::PIVOTS as $table) {
                $rows = DB::table($table)->where('media_id', $loser->id)->get()
                    ->map(fn (object $row): array => [...(array) $row, 'media_id' => $winner->id])
                    ->all();

                DB::table($table)->insertOrIgnore($rows);
                DB::table($table)->where('media_id', $loser->id)->delete();
            }

            $this->moveWarnings($winner, $loser);
            $this->moveRelations($winner, $loser);
            $this->moveClassifications($winner, $loser);
            $this->moveUserData($winner, $loser);
            $this->movePendingCandidates($winner, $loser, $resolvedBy);

            Media::withTrashed()->where('merged_into_id', $loser->id)->update(['merged_into_id' => $winner->id]);

            $winner->primary_external_source_id ??= $loser->primary_external_source_id;
            $winner->save();
            $loser->update(['merged_into_id' => $winner->id]);
            $loser->delete();
            $winner->refreshSearchText();

            RecalculateMediaRating::dispatch($winner->id)->afterCommit();
        });
    }

    /**
     * The loser's readers keep what they had. Library entries, ratings and reading progress are one row per reader and story: where the reader
     * already has a row for the winner it stays and the loser's is dropped, otherwise the row moves over. A dropped library row or progress row
     * first gives the winner's what it had that the winner's lacks (see carryOver), so a favorite or further progress is never lost to a merge.
     * Reading history and recorded signals are a log, so they all move. The loser's stored reader rating (the `bookflix` rows in `media_metrics`) is dropped with its ratings;
     * the winner's is rebuilt from `ratings` by the job merge queues. A reader's live review of the loser moves over when they have none for the winner,
     * and is deleted (soft) when they do: one live review per reader and story. The loser's review summary is deleted and the winner's rebuilt, as the
     * reviews behind it changed (see moveReviews). The media rows are locked, so no reader can add either story meanwhile.
     */
    private function moveUserData(Media $winner, Media $loser): void
    {
        $this->carryOver($winner, $loser);

        foreach (['user_library', 'ratings', 'reading_progress'] as $table) {
            DB::table($table)->where('media_id', $loser->id)
                ->whereIn('user_id', DB::table($table)->where('media_id', $winner->id)->select('user_id'))
                ->delete();
            DB::table($table)->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
        }

        $this->moveCollectionItems($winner, $loser);
        $this->moveReviews($winner, $loser);
        $this->movePlatforms($winner, $loser);

        DB::table('reading_history')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
        DB::table('user_interactions')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);

        // Readable files go with the story: uploads would otherwise sit on a deleted row where their owner cannot open them, and a verified
        // source would stop working. Nothing in the app unmerges, so the files stay with the winner.
        DB::table('content_sources')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
        DB::table('media_metrics')->where('media_id', $loser->id)
            ->whereIn('external_source_id', ExternalSource::query()->where('key', ExternalSource::READERS)->select('id'))
            ->delete();
    }

    /**
     * For a reader who has both stories, before the loser's rows are dropped: the winner's library row takes the loser's favorite when it has none,
     * the earlier of the two added and started dates (a date only one of them has is kept) and the loser's completion when it has none of its own;
     * its status stays. The winner's progress row becomes the loser's place (percent, page, chapter, locator and source together) when the loser got
     * further, and takes the later of the two last read times either way. One statement for each table, whatever the number of readers.
     */
    private function carryOver(Media $winner, Media $loser): void
    {
        DB::update(<<<'SQL'
            update user_library as kept set
                favorited_at = coalesce(kept.favorited_at, dropped.favorited_at),
                created_at = least(kept.created_at, dropped.created_at),
                started_at = least(kept.started_at, dropped.started_at),
                completed_at = coalesce(kept.completed_at, dropped.completed_at)
            from user_library as dropped
            where kept.media_id = ? and dropped.media_id = ? and dropped.user_id = kept.user_id
            SQL, [$winner->id, $loser->id]);

        DB::update(<<<'SQL'
            update reading_progress as kept set
                percent = case when dropped.percent > kept.percent then dropped.percent else kept.percent end,
                page = case when dropped.percent > kept.percent then dropped.page else kept.page end,
                chapter = case when dropped.percent > kept.percent then dropped.chapter else kept.chapter end,
                locator = case when dropped.percent > kept.percent then dropped.locator else kept.locator end,
                content_source_id = case when dropped.percent > kept.percent then dropped.content_source_id else kept.content_source_id end,
                last_read_at = greatest(kept.last_read_at, dropped.last_read_at)
            from reading_progress as dropped
            where kept.media_id = ? and dropped.media_id = ? and dropped.user_id = kept.user_id
            SQL, [$winner->id, $loser->id]);
    }

    /**
     * Reviews follow the story they were written about. Where the reader already has a live review of the winner, the loser's is soft deleted (the
     * winner's stays: the same rule as a rating); otherwise it moves over with its status. Deleted reviews stay where they are. What readers say
     * about the loser is gone with it, and the winner's summary is deleted and rebuilt from the reviews it now holds.
     */
    private function moveReviews(Media $winner, Media $loser): void
    {
        $retired = DB::table('reviews')->where('media_id', $loser->id)->whereNull('deleted_at')
            ->whereIn('user_id', DB::table('reviews')->where('media_id', $winner->id)->whereNull('deleted_at')->select('user_id'))
            ->update(['deleted_at' => now()]);
        $moved = DB::table('reviews')->where('media_id', $loser->id)->whereNull('deleted_at')->update(['media_id' => $winner->id]);

        DB::table('review_summaries')->where('media_id', $loser->id)->delete();

        if ($retired + $moved > 0) {
            app(ReviewSummaries::class)->invalidate($winner);
        }
    }

    /**
     * In a collection that holds both stories the winner's item stays and the loser's is removed (through the action that closes the gap, so
     * the positions stay contiguous); in any other the loser's item takes the winner's place where it stood.
     */
    private function moveCollectionItems(Media $winner, Media $loser): void
    {
        $remove = app(RemoveFromCollection::class);

        CollectionItem::query()
            ->where('media_id', $loser->id)
            ->whereIn('collection_id', CollectionItem::query()->where('media_id', $winner->id)->select('collection_id'))
            ->with('collection')
            ->lazyById(100)
            ->each(fn (CollectionItem $item) => $remove->handle($item->collection, $item));

        DB::table('collection_items')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
    }

    /**
     * Where the loser is published officially, and who follows it there, one row per platform (and reader): where the winner already has the
     * row it stays, a follow taking the further of the two episodes; otherwise the row moves over.
     */
    private function movePlatforms(Media $winner, Media $loser): void
    {
        DB::update(<<<'SQL'
            update user_follows as kept set last_episode_read = greatest(kept.last_episode_read, dropped.last_episode_read)
            from user_follows as dropped
            where kept.media_id = ? and dropped.media_id = ? and dropped.user_id = kept.user_id and dropped.platform = kept.platform
            SQL, [$winner->id, $loser->id]);

        DB::delete(<<<'SQL'
            delete from user_follows as dropped using user_follows as kept
            where dropped.media_id = ? and kept.media_id = ? and dropped.user_id = kept.user_id and dropped.platform = kept.platform
            SQL, [$loser->id, $winner->id]);

        DB::table('platform_links')->where('media_id', $loser->id)
            ->whereIn('platform', DB::table('platform_links')->where('media_id', $winner->id)->select('platform'))
            ->delete();

        DB::table('user_follows')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
        DB::table('platform_links')->where('media_id', $loser->id)->update(['media_id' => $winner->id]);
    }

    /**
     * The loser's content warnings follow it to the winner. When both have a status for the same warning they are reconciled
     * (a repeat changes nothing, unknown gives way, present against absent is disputed), so a merge never drops a warning.
     */
    private function moveWarnings(Media $winner, Media $loser): void
    {
        $kept = DB::table('media_content_warnings')->where('media_id', $winner->id)->pluck('status', 'content_warning_id');

        foreach (DB::table('media_content_warnings')->where('media_id', $loser->id)->get() as $row) {
            $current = $kept->get($row->content_warning_id);

            if ($current === null) {
                DB::table('media_content_warnings')->insert([...(array) $row, 'media_id' => $winner->id]);

                continue;
            }

            DB::table('media_content_warnings')
                ->where('media_id', $winner->id)->where('content_warning_id', $row->content_warning_id)
                ->update(['status' => WarningStatus::from($current)->reconcile(WarningStatus::from($row->status))->value]);
        }

        DB::table('media_content_warnings')->where('media_id', $loser->id)->delete();
    }

    /**
     * The loser's classes follow it to the winner. The winner's row wins a clash on the same class, and the winner never ends up with a second live primary:
     * the loser's primary becomes a secondary when the winner already has one, and any live row beyond the secondary limit is dropped.
     * Rejected rows move as they are, so the decision to reject still holds.
     */
    private function moveClassifications(Media $winner, Media $loser): void
    {
        $kept = MediaDeweyClass::where('media_id', $winner->id)->get();
        $live = fn (MediaDeweyClass $row): bool => $row->review_status !== ReviewStatus::Rejected;
        $hasPrimary = $kept->contains(fn (MediaDeweyClass $row): bool => $live($row) && $row->classification_type === ClassificationType::Primary);
        $secondaries = $kept->filter(fn (MediaDeweyClass $row): bool => $live($row) && $row->classification_type === ClassificationType::Secondary)->count();

        $incoming = MediaDeweyClass::where('media_id', $loser->id)->orderBy('id')->get()
            ->sortBy(fn (MediaDeweyClass $row): int => $row->classification_type === ClassificationType::Primary ? 0 : 1);

        foreach ($incoming as $row) {
            $type = $row->classification_type;
            $isLive = $live($row);

            if ($kept->contains('dewey_class_id', $row->dewey_class_id)) {
                $row->delete();

                continue;
            }

            if ($isLive && $type === ClassificationType::Primary && $hasPrimary) {
                $type = ClassificationType::Secondary;
            }

            if ($isLive && $type === ClassificationType::Secondary && $secondaries >= config('bookflix.classification.max_secondary')) {
                $row->delete();

                continue;
            }

            $row->update(['media_id' => $winner->id, 'classification_type' => $type]);

            $hasPrimary = $hasPrimary || ($isLive && $type === ClassificationType::Primary);
            $secondaries += $isLive && $type === ClassificationType::Secondary ? 1 : 0;
        }
    }

    /**
     * The pair being merged is closed. Every other pending pair of the loser is still unreviewed, so it moves to the
     * winner and stays pending; one the winner already has with that media is dropped, not doubled.
     */
    private function movePendingCandidates(Media $winner, Media $loser, ?int $resolvedBy): void
    {
        $pending = DuplicateCandidate::query()
            ->where('status', DuplicateStatus::Pending)
            ->where(fn ($query) => $query->where('media_id', $loser->id)->orWhere('duplicate_media_id', $loser->id))
            ->get();

        foreach ($pending as $pair) {
            $other = $pair->media_id === $loser->id ? $pair->duplicate_media_id : $pair->media_id;

            if ($other === $winner->id) {
                $pair->update(['status' => DuplicateStatus::Merged, 'resolved_by' => $resolvedBy]);

                continue;
            }

            $moved = ['media_id' => min($winner->id, $other), 'duplicate_media_id' => max($winner->id, $other)];

            if (DuplicateCandidate::where($moved)->exists()) {
                $pair->delete();
            } else {
                $pair->update($moved);
            }
        }
    }

    private function matchByExternalId(NormalizedMedia $incoming): ?Media
    {
        $pairs = [
            ...array_map(fn (string $isbn): array => ['isbn', $isbn], $incoming->isbns),
            ...array_map(fn (string $id, string $source): array => [$source, $id], $incoming->crossIds, array_keys($incoming->crossIds)),
        ];

        if ($pairs === []) {
            return null;
        }

        $ids = MediaExternalId::query()
            ->select('media_external_ids.media_id')
            ->join('external_sources', 'external_sources.id', '=', 'media_external_ids.external_source_id')
            ->where(function ($query) use ($pairs): void {
                foreach ($pairs as [$source, $id]) {
                    $query->orWhere(fn ($pair) => $pair->where('external_sources.key', $source)->where('media_external_ids.external_id', $id));
                }
            });

        return Media::query()->whereIn('id', $ids)->first();
    }

    /**
     * Same-family media whose title is similar to one of the record's titles, or whose alternative title is similar to the record's title,
     * from the review floor up, best first. The score is that best similarity, less the creator penalty when both sides credit someone and
     * no one is on both, but never below the floor: providers spell one person differently (in another script, under a pen name), so a creator
     * conflict sinks a pair and bars an auto merge but leaves the decision to an admin. `title` is the similarity of the two main titles alone,
     * which is all an auto merge goes by. Alternative titles are never compared with each other: a short alias two works share ("FMA") says nothing.
     *
     * The trigram indexes on the title and on the alternative titles narrow the family down first (pg_trgm's default thresholds sit well
     * below the review floor, so they drop nothing that could reach it); only those rows are scored. The best 100 by title are ranked again
     * after the creator penalty, so the one work among many of the same title that shares a creator still comes first.
     *
     * ponytail: a title shared by more than 100 works in one family can still crowd the right one out; move the creator check into the query then.
     *
     * @return Collection<int, array{media: Media, score: float, title: float, shared: bool, auto: bool}>
     */
    private function similar(NormalizedMedia $incoming): Collection
    {
        $families = MediaType::query()->where('slug', $incoming->mediaTypeSlug)->select('family');
        $types = MediaType::query()->whereIn('family', $families)->select('id');
        $names = json_encode(array_values(array_unique([$incoming->title, ...$incoming->alternativeTitles])), JSON_THROW_ON_ERROR);
        $title = sprintf(self::NORMALIZE, 'media.title');
        $bound = sprintf(self::NORMALIZE, 'cast(? as text)');
        $bestName = 'greatest('
            .'(select max(similarity('.$title.', '.sprintf(self::NORMALIZE, 'value').')) from jsonb_array_elements_text(cast(? as jsonb))), '
            .'(select max(similarity('.sprintf(self::NORMALIZE, 'value').', '.$bound.')) from jsonb_array_elements_text(media.alternative_titles)))';
        $floor = (float) config('bookflix.dedup.review_min_similarity');
        $penalty = (float) config('bookflix.dedup.creator_mismatch_penalty');
        $creditedNames = [...array_map(fn ($creator): string => $creator->name, $incoming->creators), ...$incoming->credits];
        $credited = $this->creatorKeys($creditedNames);

        return Media::query()
            ->select('media.*')
            ->selectRaw("similarity({$title}, {$bound}) as title_score", [$incoming->title])
            ->selectRaw($bestName.' as name_score', [$names, $incoming->title])
            ->whereIn('media_type_id', $types)
            ->where(fn ($query) => $query
                ->whereRaw('immutable_unaccent(lower(media.title)) % any(array(select immutable_unaccent(lower(value)) from jsonb_array_elements_text(cast(? as jsonb))))', [$names])
                ->orWhereRaw('immutable_unaccent(lower(media.alternative_titles::text)) %> immutable_unaccent(lower(cast(? as text)))', [$incoming->title]))
            ->whereRaw($bestName.' >= cast(? as real)', [$names, $incoming->title, $floor])
            ->orderByDesc('name_score')
            ->limit(100)
            ->with(['creators', 'mediaType'])
            ->get()
            ->map(function (Media $media) use ($incoming, $creditedNames, $credited, $floor, $penalty): array {
                $shared = array_intersect($credited, $this->creatorKeys($media->creators->pluck('name'))) !== [];
                $conflict = ! $shared && $creditedNames !== [] && $media->creators->isNotEmpty();
                $best = (float) $media->getAttribute('name_score');
                $title = round((float) $media->getAttribute('title_score'), 4);

                return [
                    'media' => $media,
                    'score' => round($conflict ? max($floor, $best - $penalty) : $best, 4),
                    'title' => $title,
                    'shared' => $shared,
                    'auto' => $this->qualifiesForAutoMerge($incoming, $media, $title, $shared, $conflict),
                ];
            })
            ->sortByDesc('score')
            ->take(25)
            ->values();
    }

    /**
     * A near-identical main title with a shared creator and a year within the window, or an identical normalized main title in the
     * same family published in exactly the same year whose creators do not differ (providers disagree on creator spelling, or send none).
     */
    private function qualifiesForAutoMerge(NormalizedMedia $incoming, Media $media, float $title, bool $shared, bool $conflict): bool
    {
        if ($title >= (float) config('bookflix.dedup.auto_title_similarity') && $shared && $this->withinYearWindow($incoming, $media)) {
            return true;
        }

        return $title >= 1.0
            && ! $conflict
            && $incoming->publicationYear !== null
            && $incoming->publicationYear === $media->publication_year;
    }

    /**
     * Comparable forms of credited names; two lists share a creator when they share a form. A name with no Latin form ("諫山創") has none, so it
     * can never be shared, though it still counts as a credit. Providers write the same person differently:
     * MangaUpdates adds the name in its own script and puts the family name first ("Oda Eiichirou (尾田栄一郎)"), AniList writes long vowels out
     * ("Katsuhiro Ootomo"), Comic Vine closes up pen names ("singNsong"). So the script part is dropped, long vowels folded, and a name matches
     * in its own word order or with its words sorted.
     *
     * @param  iterable<string>  $names
     * @return list<string>
     */
    private function creatorKeys(iterable $names): array
    {
        $keys = [];

        foreach ($names as $name) {
            $folded = str_replace(['ou', 'oo', 'uu'], ['o', 'o', 'u'], Str::lower(Str::ascii(preg_replace('/\s*\([^)]*\)\s*$/u', '', $name) ?? $name)));
            $words = preg_split('/[^a-z0-9]+/', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if ($words !== []) {
                $sorted = $words;
                sort($sorted);
                array_push($keys, implode('', $words), implode('', $sorted));
            }
        }

        return $keys;
    }

    private function withinYearWindow(NormalizedMedia $incoming, Media $media): bool
    {
        return $incoming->publicationYear !== null
            && $media->publication_year !== null
            && abs($incoming->publicationYear - $media->publication_year) <= (int) config('bookflix.dedup.year_window');
    }

    /**
     * Repoint relations in both directions, dropping any that would now relate a media to itself.
     */
    private function moveRelations(Media $winner, Media $loser): void
    {
        $swap = fn (int $id): int => $id === $loser->id ? $winner->id : $id;

        $rows = DB::table('media_relations')->where('media_id', $loser->id)->orWhere('related_media_id', $loser->id)->get()
            ->map(fn (object $row): array => [...(array) $row, 'media_id' => $swap($row->media_id), 'related_media_id' => $swap($row->related_media_id)])
            ->reject(fn (array $row): bool => $row['media_id'] === $row['related_media_id'])
            ->all();

        DB::table('media_relations')->insertOrIgnore($rows);
        DB::table('media_relations')->where('media_id', $loser->id)->orWhere('related_media_id', $loser->id)->delete();
    }
}
