<?php

namespace App\Platforms;

use App\Actions\Library\SetLibraryStatus;
use App\Enums\ReadingStatus;
use App\Models\LibraryEntry;
use App\Models\UserFollow;
use Illuminate\Validation\ValidationException;

/**
 * Where a reader is in a series they follow on a platform. The reading happens there, so all Bookflix knows is which episode its link opened and what
 * the reader answers to "Did you finish Episode n?" (P9-R5). The caller has already checked that the follow is the reader's own.
 */
class FollowProgress
{
    /** The highest episode number a reader may type. */
    public const MAX_EPISODE = 100_000;

    public function __construct(private readonly SetLibraryStatus $status) {}

    /**
     * The "Continue on" link was used: the next episode was opened, and the reader is asked about it later.
     */
    public function opened(UserFollow $follow): void
    {
        $follow->update(['opened_episode' => $follow->nextEpisode(), 'opened_at' => now()]);
    }

    /**
     * The answer to the question. Either one ends it; a yes moves the reader to that episode, never backwards. With nothing left to answer (a second
     * tap, or a stale page) nothing changes.
     */
    public function answer(UserFollow $follow, bool $finished): void
    {
        $episode = $follow->opened_episode;

        if ($finished && $episode !== null) {
            $follow->last_episode_read = max($follow->last_episode_read ?? 0, $episode);
            $this->pickUp($follow);
        }

        $follow->fill(['opened_episode' => null, 'opened_at' => null])->save();
    }

    /**
     * The reader says where they are, forwards or backwards. A question about an episode at or before that place is answered with it.
     *
     * @throws ValidationException (`episode`) when the number is out of range
     */
    public function setEpisode(UserFollow $follow, int $episode): void
    {
        if ($episode < 0 || $episode > self::MAX_EPISODE) {
            throw ValidationException::withMessages(['episode' => __('The episode must be a whole number from 0 to :max.', ['max' => self::MAX_EPISODE])]);
        }

        $follow->last_episode_read = $episode;

        if ($follow->opened_episode !== null && $follow->opened_episode <= $episode) {
            $follow->fill(['opened_episode' => null, 'opened_at' => null]);
        }

        $follow->save();
        $this->pickUp($follow);
    }

    /**
     * The library entry is touched, so Continue Reading puts the series the reader just read first; one that was wanted, paused or abandoned is being
     * read again. A story the reader took out of the library stays out (P9-R2).
     */
    private function pickUp(UserFollow $follow): void
    {
        $entry = LibraryEntry::query()->where('user_id', $follow->user_id)->where('media_id', $follow->media_id)->first();

        if ($entry === null) {
            return;
        }

        if (in_array($entry->status, [ReadingStatus::WantToRead, ReadingStatus::Paused, ReadingStatus::Abandoned], true)) {
            $this->status->handle($follow->user, $follow->media, ReadingStatus::Reading);

            return;
        }

        $entry->touch();
    }
}
