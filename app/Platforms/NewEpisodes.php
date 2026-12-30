<?php

namespace App\Platforms;

use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Models\PlatformLink;
use App\Models\UserFollow;
use App\Notifications\NewEpisodeAvailable;
use App\Platforms\Releases\ReleaseSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Asks the release sources for the newest episode of every series someone wants to hear about, and tells its followers when there is a newer one
 * than the last time. The longest unchecked series go first, so a run that stops early is taken up where it stopped.
 */
class NewEpisodes
{
    /** Providers that fail this often in a row are down: the rest waits for the next run. */
    private const FAILURES = 5;

    private const CHUNK = 100;

    /** @var array<int, ReleaseSource> */
    private readonly array $sources;

    public function __construct(private readonly PlatformRegistry $platforms, ReleaseSource ...$sources)
    {
        $this->sources = array_values($sources);
    }

    /**
     * @return int how many notifications were sent
     */
    public function check(): int
    {
        $sent = 0;
        $failures = 0;

        foreach (array_chunk($this->due(), self::CHUNK) as $ids) {
            $links = PlatformLink::query()->whereKey($ids)->with('media.externalIds.externalSource')->get()->keyBy('id');

            foreach ($ids as $id) {
                $link = $links->get($id);

                if ($link === null || ! $this->platforms->matches($link->platform, $link->series_url)) {
                    continue;
                }

                try {
                    $latest = $this->latest($link);
                    $failures = 0;
                } catch (RateLimitedByProvider) {
                    return $sent;
                } catch (ProviderUnavailable $exception) {
                    Log::warning("New episodes skipped: {$exception->getMessage()}", ['platform_link_id' => $link->id]);

                    if (++$failures === self::FAILURES) {
                        return $sent;
                    }

                    continue;
                }

                $sent += $this->record($link, $latest);
            }
        }

        return $sent;
    }

    /**
     * The links on confirmed platforms that someone follows with notices on, the longest unchecked first.
     *
     * @return list<int>
     */
    private function due(): array
    {
        $confirmed = array_keys($this->platforms->confirmed());

        if ($confirmed === []) {
            return [];
        }

        /** @var list<int> */
        return PlatformLink::query()
            ->whereIn('platform', $confirmed)
            ->whereHas('media', fn ($media) => $media->unmerged())
            ->whereExists(fn (Builder $follows) => $follows->from('user_follows')
                ->whereColumn('user_follows.media_id', 'platform_links.media_id')
                ->whereColumn('user_follows.platform', 'platform_links.platform')
                ->where('user_follows.notify', true))
            ->orderByRaw('latest_episode_checked_at asc nulls first')
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    /**
     * The first answer of the sources, in order. One that fails ends the question for this series: the next one may count differently, and two
     * sources taking turns would announce the same episode twice.
     */
    private function latest(PlatformLink $link): ?int
    {
        foreach ($this->sources as $source) {
            $latest = $source->latestEpisode($link);

            if ($latest !== null) {
                return $latest;
            }
        }

        return null;
    }

    /**
     * Keep the answer, then tell the followers if it is news. It is kept first: a run that dies between the two leaves a notice out, never twice.
     */
    private function record(PlatformLink $link, ?int $latest): int
    {
        $before = $link->latest_episode;

        $link->update(['latest_episode' => $latest ?? $before, 'latest_episode_checked_at' => now()]);

        // The first time a number is seen says nothing about when that episode came out.
        return $latest !== null && $before !== null && $latest > $before ? $this->notify($link, $latest) : 0;
    }

    private function notify(PlatformLink $link, int $episode): int
    {
        $media = $link->media;

        if ($media === null) {
            return 0;
        }

        $sent = 0;
        $media->rememberMatureGenre($media->genres()->where('genres.is_mature', true)->exists());

        UserFollow::query()
            ->where('media_id', $link->media_id)
            ->where('platform', $link->platform)
            ->where('notify', true)
            ->whereRaw('coalesce(last_episode_read, 0) < ?', [$episode])
            ->whereHas('user', fn ($user) => $user->whereNull('deactivated_at'))
            ->with('user.profile')
            ->lazyById(200)
            ->each(function (UserFollow $follow) use ($link, $media, $episode, &$sent): void {
                if ($follow->user === null || $media->isGatedFor($follow->user)) {
                    return;
                }

                $follow->user->notify(new NewEpisodeAvailable($link, $episode));
                $sent++;
            });

        return $sent;
    }
}
