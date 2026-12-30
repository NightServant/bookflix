<?php

namespace App\Discovery;

use App\Enums\ReadingStatus;
use App\Library\ReadingPlace;
use App\Models\LibraryEntry;
use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;

/**
 * The first shelf of Home: what the reader is in the middle of, the one they read last first. It is the reader's own entries at Reading, so
 * nothing is shared between readers or cached, and it goes through the mature gate like every list of stories (a story the reader has not
 * opted in to stays in the library but is not offered here). Each story carries `progress_percent`, `progress_chapter` and `progress_page` for the tile, and
 * `reading_place`, where it is read (see ReadingPlace).
 */
class ContinueReading
{
    /**
     * Null when there is nothing to continue.
     */
    public function shelf(User $user, int $limit = 20): ?Shelf
    {
        $entries = LibraryEntry::query()
            ->where('user_library.user_id', $user->id)
            ->where('user_library.status', ReadingStatus::Reading->value)
            ->visibleTo($user)
            ->leftJoin('reading_progress', fn (JoinClause $join) => $join->on('reading_progress.user_id', '=', 'user_library.user_id')->on('reading_progress.media_id', '=', 'user_library.media_id'))
            ->select('user_library.*', 'reading_progress.percent as progress_percent', 'reading_progress.chapter as progress_chapter', 'reading_progress.page as progress_page')
            // A series followed on a platform is read there: its library entry is touched when the reader says how far they got (FollowProgress).
            ->orderByRaw(<<<'SQL'
                greatest(reading_progress.last_read_at, case when exists (
                    select 1 from user_follows where user_follows.user_id = user_library.user_id and user_follows.media_id = user_library.media_id and user_follows.last_episode_read is not null
                ) then user_library.updated_at end) desc nulls last
                SQL)
            ->orderByDesc('user_library.updated_at')->orderByDesc('user_library.id')
            ->limit($limit)
            ->with(['media' => fn ($media) => $media->with(['mediaType', 'publicPrimaryDewey.deweyClass'])])
            ->get();

        if ($entries->isEmpty()) {
            return null;
        }

        $places = ReadingPlace::labels($user, $entries->toBase()->pluck('media'));

        $media = $entries->map(function (LibraryEntry $entry) use ($places): Media {
            return $entry->media->setAttribute('progress_percent', $entry->getAttribute('progress_percent'))
                ->setAttribute('progress_chapter', $entry->getAttribute('progress_chapter'))
                ->setAttribute('progress_page', $entry->getAttribute('progress_page'))
                ->setAttribute('reading_place', $places[$entry->media_id] ?? null);
        });

        return new Shelf('continue-reading', __('Continue Reading'), $media->values(), description: __('Pick up where you left off, the story you read last first.'));
    }
}
