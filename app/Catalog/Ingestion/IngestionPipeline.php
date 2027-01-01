<?php

namespace App\Catalog\Ingestion;

use App\Catalog\Classification\Reclassifier;
use App\Catalog\Data\NormalizedCreator;
use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\MediaRatings;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Taxonomy\WarningRecorder;
use App\Discovery\Search\SearchTextBuilder;
use App\Enums\ImportOutcome;
use App\Enums\WarningStatus;
use App\Jobs\ClassifyMedia;
use App\Models\Character;
use App\Models\Creator;
use App\Models\Demographic;
use App\Models\ExternalSource;
use App\Models\Genre;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\Publisher;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Theme;
use App\Models\Trope;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IngestionPipeline
{
    /**
     * The media the last import stored the record on (created, updated or merged into, or the one an unchanged record already has), or null when it
     * stopped before finding one. The page job hands it to RecordContentFile, which then needs no query to find it.
     */
    public ?int $lastMediaId = null;

    /**
     * Sources by key, read once per pipeline (one catalogue page) instead of once per record.
     *
     * @var array<string, ExternalSource>
     */
    private array $sources = [];

    public function __construct(
        private RecordValidator $validator,
        private TaxonomyMapper $taxonomy,
        private Deduplicator $deduplicator,
        private Enricher $enricher,
        private WarningRecorder $warnings,
        private MediaTypeIds $types,
        private SearchTextBuilder $searchText,
    ) {}

    /**
     * Normalize, validate and store one provider record. Invalid records and unchanged payloads are skipped;
     * the store step is one transaction, so a failure leaves nothing behind. The media it touches is locked and
     * re-checked inside it: a match that was merged away meanwhile hands over to the winner.
     *
     * The catalogue walk talks to a database far away, so a record costs as few queries as the result allows (see create()).
     */
    public function import(ProviderRecord $record, MetadataProvider $provider): ImportOutcome
    {
        $this->lastMediaId = null;
        $incoming = $provider->normalize($record);

        if (! $this->validator->validate($record, $incoming)) {
            return ImportOutcome::Skipped;
        }

        $source = $this->sources[$provider->key()] ??= ExternalSource::where('key', $provider->key())->firstOrFail();
        $hash = hash('sha256', json_encode(Arr::sortRecursive($record->payload), JSON_THROW_ON_ERROR));
        $known = MediaExternalId::where('external_source_id', $source->id)->where('external_id', $record->externalId)->first();

        if ($known?->payload_hash === $hash) {
            $this->lastMediaId = $known->media_id;

            return ImportOutcome::Skipped;
        }

        // A comic from a catalogue that does not name the format (a Comic Vine French edition, a Hardcover volume) takes the form of the manga,
        // manhwa or manhua it translates; the pair itself is left for review.
        if (! in_array($provider->key(), Reclassifier::FORMAT_PROVIDERS, true) && in_array($incoming->mediaTypeSlug, ['comic-book', 'graphic-novel', 'manga', 'manhwa', 'manhua', 'webcomic'], true)) {
            $form = $this->deduplicator->originalForm($incoming, $known?->media_id);
            $incoming = $form !== null ? $incoming->withMediaTypeSlug($form) : $incoming;
        }

        $mediaId = null;

        $outcome = DB::transaction(function () use ($record, $incoming, $source, $hash, $known, &$mediaId): ImportOutcome {
            $candidates = null;

            if ($known) {
                $existing = Media::withTrashed()->find($known->media_id);
            } else {
                [$existing, $candidates] = $this->deduplicator->matchAndCandidates($incoming);
            }

            $media = $existing ? $this->deduplicator->lockLive($existing) : null;

            if ($known && ! $media) {
                $mediaId = $known->media_id;

                return ImportOutcome::Skipped;
            }

            $mapped = $this->taxonomy->map($source->key, $incoming);

            if ($media) {
                $outcome = $known ? ImportOutcome::Updated : ImportOutcome::Merged;
                $this->recordExternalId($media, $record, $incoming, $source, $hash);
                $this->recordIsbns($media, $incoming, $hash);
                $this->attachRelations($media, $incoming, $mapped, $source->key);
                $this->enricher->apply($media, $incoming, $source, $mapped->rating);
                $this->recordMetrics($media, $incoming, $source);
                $media->refreshSearchText();
            } else {
                $outcome = ImportOutcome::Created;
                $candidates ??= $this->deduplicator->candidates($incoming);
                $media = $this->create($incoming, $source, $mapped);
                $this->recordExternalId($media, $record, $incoming, $source, $hash);
                $this->recordIsbns($media, $incoming, $hash);
                $this->recordMetrics($media, $incoming, $source);
                $this->deduplicator->recordCandidates($media, $candidates);
            }

            ClassifyMedia::dispatch($media->id)->afterCommit();
            $mediaId = $media->id;

            return $outcome;
        });

        $this->lastMediaId = $mediaId;

        return $outcome;
    }

    /**
     * A media this record is the first to bring. Its creators and terms are found or added first, so the media is inserted once, with every column
     * and its search text: a new media has no relations but the ones this import gives it, so they are set on it rather than read back. Then it is
     * linked to them, one insert per relation the record fills.
     */
    private function create(NormalizedMedia $incoming, ExternalSource $source, MappedTaxonomy $mapped): Media
    {
        $creators = $this->terms(Creator::class, $this->creatorNames($incoming));
        $series = $incoming->series === null ? null : Series::firstOrCreate(['slug' => $this->slug($incoming->series['title'])], ['title' => $incoming->series['title']]);
        $related = [
            'publishers' => $this->terms(Publisher::class, $this->named($incoming->publishers)),
            'characters' => $this->terms(Character::class, $this->named($incoming->characters)),
        ];

        foreach ($this->taxonomyNames($mapped) as $relation => [$model, $names]) {
            $related[$relation] = $this->terms($model, $names, $relation === 'genres' ? ['parent'] : []);
        }

        $media = new Media([
            'media_type_id' => $this->types->id($incoming->mediaTypeSlug),
            'title' => trim($incoming->title),
            'publication_year' => $incoming->publicationYear,
            'primary_external_source_id' => $source->id,
        ]);
        $media->setRelation('creators', new EloquentCollection(array_map(fn (NormalizedCreator $creator): Model => $creators[$this->slug($creator->name)], $incoming->creators)));
        $media->setRelation('series', new EloquentCollection($series === null ? [] : [$series]));

        foreach ($related as $relation => $rows) {
            $media->setRelation($relation, new EloquentCollection(array_values($rows)));
        }

        $this->enricher->apply($media, $incoming, $source, $mapped->rating, function (Media $media): void {
            $media->search_text = $this->searchText->build($media);
        });

        $this->linkCreators($media, $incoming, $creators);

        if ($series !== null) {
            $position = $incoming->series['position'];
            $media->series()->attach([$series->id => ['position' => is_numeric($position) ? $position : null]]);
        }

        foreach ($related as $relation => $rows) {
            if ($rows !== []) {
                $media->{$relation}()->attach(array_map(fn (Model $row): mixed => $row->getKey(), array_values($rows)));
            }
        }

        $this->warnings->record($media, $mapped->warnings, WarningStatus::Present, $source->key);

        return $media;
    }

    private function recordExternalId(Media $media, ProviderRecord $record, NormalizedMedia $incoming, ExternalSource $source, string $hash): void
    {
        MediaExternalId::upsert(
            [['external_source_id' => $source->id, 'external_id' => $record->externalId, 'media_id' => $media->id, 'dewey_code' => $incoming->externalDeweyCode, 'source_url' => $incoming->sourceUrl, 'payload_hash' => $hash, 'last_synced_at' => now()]],
            ['external_source_id', 'external_id'],
            ['media_id', 'dewey_code', 'source_url', 'payload_hash', 'last_synced_at'],
        );
    }

    /**
     * Upsert the record's popularity signals for its source, then refresh the media's rating columns from every source's metrics
     * (see MediaRatings::blend, which leaves a locked column alone).
     */
    private function recordMetrics(Media $media, NormalizedMedia $incoming, ExternalSource $source): void
    {
        $metrics = array_filter($incoming->metrics, fn (int|float $value): bool => is_finite((float) $value));

        if ($metrics === []) {
            return;
        }

        DB::table('media_metrics')->upsert(
            array_map(fn (string $metric, int|float $value): array => [
                'media_id' => $media->id,
                'external_source_id' => $source->id,
                'metric' => $metric,
                'value' => $value,
                'observed_at' => now(),
            ], array_keys($metrics), $metrics),
            ['media_id', 'external_source_id', 'metric'],
            ['value', 'observed_at'],
        );

        MediaRatings::blend($media);
    }

    /**
     * ISBN-13s live under a synthetic `isbn` source so the Deduplicator can match on them. A clash with another media's ISBN is ignored.
     */
    private function recordIsbns(Media $media, NormalizedMedia $incoming, string $hash): void
    {
        if ($incoming->isbns === []) {
            return;
        }

        $isbnSource = $this->sources['isbn'] ??= ExternalSource::firstOrCreate(['key' => 'isbn'], ['name' => 'ISBN', 'base_url' => 'urn:isbn', 'attribution' => '', 'enabled' => false]);

        MediaExternalId::insertOrIgnore(array_map(fn (string $isbn): array => [
            'media_id' => $media->id,
            'external_source_id' => $isbnSource->id,
            'external_id' => $isbn,
            'payload_hash' => $hash,
            'imported_at' => now(),
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $incoming->isbns));
    }

    /**
     * Add the record's creators, publishers, series, characters and mapped taxonomy to a media that already existed. Nothing is detached:
     * terms from another provider stay. A relation an admin locked (`locked_fields`) is left alone, and so is one the record brings nothing for.
     */
    private function attachRelations(Media $media, NormalizedMedia $incoming, MappedTaxonomy $mapped, string $provider): void
    {
        $this->linkCreators($media, $incoming, $this->terms(Creator::class, $this->creatorNames($incoming)));

        if ($incoming->series !== null) {
            $series = Series::firstOrCreate(['slug' => $this->slug($incoming->series['title'])], ['title' => $incoming->series['title']]);
            $position = $incoming->series['position'];

            $media->series()->syncWithoutDetaching([$series->id => ['position' => is_numeric($position) ? $position : null]]);
        }

        $relations = [
            'publishers' => [Publisher::class, $this->named($incoming->publishers)],
            'characters' => [Character::class, $this->named($incoming->characters)],
            ...$this->taxonomyNames($mapped),
        ];

        foreach ($relations as $relation => [$model, $names]) {
            $lockable = ! in_array($relation, ['publishers', 'characters'], true);

            if ($names === [] || ($lockable && in_array($relation, $media->locked_fields, true))) {
                continue;
            }

            $media->{$relation}()->syncWithoutDetaching(array_map(fn (Model $row): mixed => $row->getKey(), array_values($this->terms($model, $names))));
        }

        $this->warnings->record($media, $mapped->warnings, WarningStatus::Present, $provider);
    }

    /**
     * One row per credited creator in the record's order, all in one insert; a creator already credited in that role keeps their row.
     *
     * @param  array<string, Model>  $creators  By slug.
     */
    private function linkCreators(Media $media, NormalizedMedia $incoming, array $creators): void
    {
        if ($incoming->creators === []) {
            return;
        }

        DB::table('media_creators')->insertOrIgnore(array_map(fn (NormalizedCreator $creator, int $position): array => [
            'media_id' => $media->id,
            'creator_id' => $creators[$this->slug($creator->name)]->getKey(),
            'role' => $creator->role->value,
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ], $incoming->creators, array_keys($incoming->creators)));
    }

    /**
     * The mapped taxonomy by relation: its term model and the names, slug to display name.
     *
     * @return array<string, array{0: class-string<Model>, 1: array<string, string>}>
     */
    private function taxonomyNames(MappedTaxonomy $mapped): array
    {
        $named = fn (array $slugs): array => array_combine($slugs, array_map(Str::headline(...), $slugs));

        return [
            'genres' => [Genre::class, $named($mapped->genres)],
            'themes' => [Theme::class, $named($mapped->themes)],
            'tropes' => [Trope::class, $named($mapped->tropes)],
            'demographics' => [Demographic::class, $named($mapped->demographics)],
            'tags' => [Tag::class, $mapped->tags],
        ];
    }

    /**
     * The term rows with these slugs, added when missing: one query finds those there are and one adds the rest, instead of one or two queries a term.
     * A row keeps its name, and a new one gets the model's defaults as one created alone would. A term another import adds between the two
     * queries is read back.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $names  Slug to display name.
     * @param  list<string>  $with  Relations to load; a new row has none (a new genre has no family).
     * @return array<string, Model> By slug.
     */
    private function terms(string $model, array $names, array $with = []): array
    {
        if ($names === []) {
            return [];
        }

        $rows = $model::query()->with($with)->whereIn('slug', array_keys($names))->get()->keyBy('slug')->all();
        $missing = array_diff_key($names, $rows);

        if ($missing === []) {
            return $rows;
        }

        $template = new $model;
        $now = now();
        $added = $template->newQuery()->toBase()->insertOrIgnoreReturning(
            array_map(fn (string $name, string $slug): array => [...$template->getAttributes(), 'slug' => $slug, 'name' => $name, 'created_at' => $now, 'updated_at' => $now], $missing, array_keys($missing)),
            ['*'],
            'slug',
        );

        foreach ($added as $row) {
            $term = $template->newFromBuilder((array) $row);

            foreach ($with as $relation) {
                $term->setRelation($relation, null);
            }

            $rows[$term->getAttribute('slug')] = $term;
        }

        if (count($rows) < count($names)) {
            $rows += $model::query()->with($with)->whereIn('slug', array_keys(array_diff_key($names, $rows)))->get()->keyBy('slug')->all();
        }

        return $rows;
    }

    /**
     * Creators by slug to the name they are added under: the first credit that spells a slug names it, as when each was found or created in turn.
     *
     * @return array<string, string>
     */
    private function creatorNames(NormalizedMedia $incoming): array
    {
        $names = [];

        foreach ($incoming->creators as $creator) {
            $names[$this->slug($creator->name)] ??= $creator->name;
        }

        return $names;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, string>
     */
    private function named(array $names): array
    {
        return array_combine(array_map($this->slug(...), $names), $names);
    }

    private function slug(string $name): string
    {
        return Str::slug($name) ?: md5(Str::lower($name));
    }
}
