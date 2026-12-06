<?php

namespace App\Reader\Uploads;

use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The catalog story an upload is, when that is certain (Task 7.7, P7-R5). A series and a volume (or chapter) name the story at that position in
 * the one series with that title; a title alone names the one story with that title. Titles compare case-insensitively and exactly. Anything
 * ambiguous (two series or two stories of that title, no story at that position) matches nothing, and the reader picks. Only a story this reader
 * may see can match. The series is tried first; the title is tried only when no series has that name (a single novel named "Dune 01").
 */
class UploadMatcher
{
    public function match(UploadMetadata $metadata, User $user): ?Media
    {
        $number = $metadata->volume ?? $metadata->chapter;

        if ($metadata->series !== null && $number !== null) {
            $series = Series::query()->whereRaw('lower(title) = ?', [mb_strtolower($metadata->series)])->limit(2)->pluck('id');

            if ($series->count() > 1) {
                return null;
            }

            if ($series->count() === 1) {
                return $this->only(Media::query()->visibleTo($user)->whereHas(
                    'series',
                    fn (Builder $query) => $query->whereKey($series->first())->where('media_series.position', (float) $number),
                ));
            }
        }

        $title = $metadata->title ?? $metadata->series;

        if ($title === null) {
            return null;
        }

        return $this->only(Media::query()->visibleTo($user)->whereRaw('lower(title) = ?', [mb_strtolower($title)]));
    }

    /**
     * The one story the query finds, or null when it finds none or more than one.
     *
     * @param  Builder<Media>  $query
     */
    private function only(Builder $query): ?Media
    {
        /** @var Collection<int, Media> $found */
        $found = $query->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }
}
