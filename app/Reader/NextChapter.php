<?php

namespace App\Reader;

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;

/**
 * The next volume after a story (P7-R7): the first of the next 25 in series order (position, those without one last, then title) that this reader
 * can open, so a gap in what they can read is skipped; when none of them can be opened, the very next volume, unreadable, pointing at its story
 * page. Volumes the reader may not see (the mature gate) are not in the order at all. A story in several series follows the first by id, except
 * that a reader on their own upload follows a series where they hold uploads of other volumes. For a guest (no user) "can open" is the guest rule.
 */
class NextChapter
{
    public const SCAN = 25;

    public function __construct(private readonly SourceChooser $chooser) {}

    public function for(Media $media, ?ContentSource $source, ?User $user): ?NextChapterTarget
    {
        $series = $this->series($media, $source, $user);

        if ($series === null) {
            return null;
        }

        $volumes = $series->window($media, self::SCAN, $user)->values();
        $index = $volumes->search(fn (Media $volume): bool => $volume->is($media));
        $later = $index === false ? collect() : $volumes->slice($index + 1)->values();

        foreach ($later as $candidate) {
            $chosen = $this->chooser->for($user, $candidate);

            if ($chosen !== null) {
                return $this->target($candidate, true, route('reader.show', ['slug' => $candidate->slug, 'source' => $chosen->id]));
            }
        }

        $next = $later->first();

        return $next === null ? null : $this->target($next, false, route('stories.show', $next->slug));
    }

    private function series(Media $media, ?ContentSource $source, ?User $user): ?Series
    {
        $all = $media->series()->orderBy('series.id')->get();
        $own = $user !== null && $source !== null && $source->access_type === AccessType::UserOwned && $source->owner_user_id === $user->id;

        if (! $own || $all->count() < 2) {
            return $all->first();
        }

        return $all->first(fn (Series $series): bool => ContentSource::query()
            ->where('access_type', AccessType::UserOwned->value)
            ->where('owner_user_id', $user->id)
            ->where('media_id', '!=', $media->id)
            ->whereIn('media_id', $series->media()->select('media.id'))
            ->exists()) ?? $all->first();
    }

    private function target(Media $media, bool $readable, string $url): NextChapterTarget
    {
        $label = trim((string) ($media->pivot?->getAttribute('label') ?? ''));

        return new NextChapterTarget($media, $label !== '' ? $label : $media->title, $readable, $url);
    }
}
