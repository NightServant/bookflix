<?php

namespace App\Platforms;

use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Notifications\NewEpisodeAvailable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A reader's unread new-episode notices, for the Library page.
 */
class EpisodeNotices
{
    /** The most rows shown; the rest follow once these are read. */
    private const ROWS = 5;

    public function __construct(private readonly PlatformRegistry $platforms) {}

    /**
     * The newest unread notice of each series the reader still follows and may see, on a platform still confirmed. The address and the next
     * episode are read now, not taken from the notice, which may be weeks old.
     *
     * @return list<array{episode: int, title: string, platform: string, next: int, url: string, follow: int}>
     */
    public function for(User $user): array
    {
        $confirmed = array_keys($this->platforms->confirmed());

        if ($confirmed === []) {
            return [];
        }

        $notices = $this->unread($user)->unique(fn (DatabaseNotification $notice): string => $this->series($notice));

        if ($notices->isEmpty()) {
            return [];
        }

        $stories = $notices->map(fn (DatabaseNotification $notice): int => (int) ($notice->data['media_id'] ?? 0))->unique()->values();

        $follows = $user->follows()
            ->whereIn('platform', $confirmed)->whereIn('media_id', $stories)
            ->whereHas('media', fn ($media) => $media->unmerged()->visibleTo($user))
            ->with('media')->get()
            ->keyBy(fn (UserFollow $follow): string => $follow->media_id.':'.$follow->platform);

        $links = $this->platforms->visible(PlatformLink::query()->whereIn('media_id', $follows->pluck('media_id'))->get())
            ->keyBy(fn (PlatformLink $link): string => $link->media_id.':'.$link->platform);

        $rows = [];

        foreach ($notices as $notice) {
            $follow = $follows->get($this->series($notice));
            $link = $links->get($this->series($notice));

            if ($follow === null || $link === null || $follow->media === null) {
                continue;
            }

            $rows[] = [
                'episode' => (int) $notice->data['episode'],
                'title' => $follow->media->title,
                'platform' => (string) $this->platforms->name($follow->platform),
                'next' => $follow->nextEpisode(),
                'url' => $this->platforms->destination($link, $follow->nextEpisode())['url'],
                'follow' => $follow->id,
            ];

            if (count($rows) === self::ROWS) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Mark the reader's new-episode notices read: all of them, or those of one series.
     */
    public function read(User $user, ?UserFollow $follow = null): void
    {
        $notices = $user->unreadNotifications()->where('type', NewEpisodeAvailable::class);

        if ($follow !== null) {
            $notices->whereKey($this->unread($user)
                ->filter(fn (DatabaseNotification $notice): bool => $this->series($notice) === $follow->media_id.':'.$follow->platform)
                ->modelKeys());
        }

        $notices->update(['read_at' => now()]);
    }

    /**
     * @return Collection<int, DatabaseNotification>
     */
    private function unread(User $user): Collection
    {
        return $user->unreadNotifications()->where('type', NewEpisodeAvailable::class)->limit(200)->get();
    }

    private function series(DatabaseNotification $notice): string
    {
        return ($notice->data['media_id'] ?? '').':'.($notice->data['platform'] ?? '');
    }
}
