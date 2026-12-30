<?php

namespace App\Reader;

use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Platforms\PlatformRegistry;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which file a reader opens for a story, and which links out the story page may show. Every file goes through ContentAccessGate, so a source the
 * gate refuses is never offered, whatever was asked for. The order: the source asked for (when the gate allows it), then the reader's own upload,
 * then a verified public-domain or licensed source; within each, EPUB before PDF before CBZ. With no user (a guest) the gate leaves only verified
 * public-domain files and those licensed worldwide (P7-R13, D2-25).
 */
class SourceChooser
{
    /** The formats the reader can open, best first. */
    private const FORMATS = [ContentFormat::Epub, ContentFormat::Mobi, ContentFormat::Fb2, ContentFormat::Pdf, ContentFormat::Cbz];

    public function __construct(private readonly ContentAccessGate $gate, private readonly PlatformRegistry $platforms) {}

    public function for(?User $user, Media $media, ?int $requested = null): ?ContentSource
    {
        return $this->best($this->readable($user, $media), $requested);
    }

    /**
     * The same choice from sources already loaded for the story (the story page loads them once for both its read action and Where to read).
     *
     * @param  Collection<int, ContentSource>  $sources
     */
    public function fromLoaded(?User $user, Media $media, Collection $sources): ?ContentSource
    {
        return $this->best($sources
            ->filter(fn (ContentSource $source): bool => in_array($source->format, self::FORMATS, true))
            ->each(fn (ContentSource $source) => $source->setRelation('media', $media))
            ->filter(fn (ContentSource $source): bool => $this->gate->allows($user, $source))
            ->values());
    }

    /**
     * @param  Collection<int, ContentSource>  $sources
     */
    private function best(Collection $sources, ?int $requested = null): ?ContentSource
    {
        return $sources
            ->sortBy(fn (ContentSource $source): array => [
                $source->id === $requested ? 0 : 1,
                $source->access_type === AccessType::UserOwned ? 0 : 1,
                array_search($source->format, self::FORMATS, true),
                $source->id,
            ])
            ->first();
    }

    /**
     * Every source of the story this reader may open in the reader.
     *
     * @return Collection<int, ContentSource>
     */
    public function readable(?User $user, Media $media): Collection
    {
        return ContentSource::query()
            ->where('media_id', $media->id)
            ->whereIn('format', array_map(fn (ContentFormat $format): string => $format->value, self::FORMATS))
            ->get()
            ->each(fn (ContentSource $source) => $source->setRelation('media', $media))
            ->filter(fn (ContentSource $source): bool => $this->gate->allows($user, $source))
            ->values();
    }

    /**
     * The sources this reader may open for each story of a list, `[media id => sources]`, in one query, and one more for the licences when
     * any of them is licensed. A story with none is left out.
     *
     * @param  \Illuminate\Support\Collection<int, Media>  $media
     * @return \Illuminate\Support\Collection<int, Collection<int, ContentSource>>
     */
    public function readableAmong(User $user, \Illuminate\Support\Collection $media): \Illuminate\Support\Collection
    {
        $stories = $media->keyBy('id');

        // A shared list holds other readers' uploads too; the gate would refuse them, so they are not even read.
        return ContentSource::query()
            ->whereIn('media_id', $stories->keys())
            ->whereIn('format', array_map(fn (ContentFormat $format): string => $format->value, self::FORMATS))
            ->where(fn ($sources) => $sources->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id))
            // The gate asks each story whether it has a mature genre; it is read here for all of them at once.
            ->withExists(['media as has_mature_genre' => fn ($media) => $media->whereHas('genres', fn ($genres) => $genres->where('genres.is_mature', true))])
            ->get()
            ->each(function (ContentSource $source) use ($stories): void {
                $story = $stories->get($source->media_id);
                $story?->rememberMatureGenre((bool) $source->getAttribute('has_mature_genre'));
                $source->setRelation('media', $story);
            })
            ->tap(fn (Collection $sources) => Collection::make($sources->where('access_type', AccessType::Licensed)->pluck('media')->filter()->unique('id'))->loadMissing('licenses'))
            ->filter(fn (ContentSource $source): bool => $this->gate->allows($user, $source))
            ->groupBy('media_id');
    }

    /**
     * The verified links to read the story elsewhere, from sources already loaded for it. Bookflix never streams these, so the gate has nothing to
     * say: an admin verified each one, and only a web address is ever linked. `$shown` are the platform keys the page already shows a
     * `platform_links` row for: the older row for one of those is left out (P9-R3), and any other stays.
     *
     * @param  Collection<int, ContentSource>  $sources
     * @param  list<string>  $shown
     * @return Collection<int, ContentSource>
     */
    public function linksFrom(Collection $sources, array $shown = []): Collection
    {
        return $sources
            ->filter(fn (ContentSource $source): bool => $source->access_type === AccessType::ExternalLink
                && $source->url !== null
                && $source->isVerified()
                && in_array(parse_url((string) $source->url, PHP_URL_SCHEME), ['http', 'https'], true)
                && ! in_array($this->platforms->keyFor((string) $source->url), $shown, true))
            ->sortBy('id')
            ->values();
    }
}
