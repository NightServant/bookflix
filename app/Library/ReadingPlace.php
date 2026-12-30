<?php

namespace App\Library;

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Platforms\PlatformRegistry;
use App\Reader\SourceChooser;
use Illuminate\Support\Collection;

/**
 * Where a reader reads each story of a list, in one short label: "Your file" (their own upload), "Reads in Bookflix" (any other file they can open), or
 * "On Tapas" (they follow it on a confirmed platform). A story that is none of these has no label. The first that fits wins.
 */
final class ReadingPlace
{
    /**
     * Two queries whatever the length of the list, plus one for the licences when any file among them is licensed.
     *
     * @param  Collection<int, Media>  $media
     * @return array<int, string> [media id => label], in the order of the list
     */
    public static function labels(User $user, Collection $media): array
    {
        if ($media->isEmpty()) {
            return [];
        }

        $sources = app(SourceChooser::class)->readableAmong($user, $media);
        $platforms = app(PlatformRegistry::class)->confirmed();
        $order = array_flip(array_keys($platforms));

        $follows = $platforms === [] ? new Collection : $user->follows()
            ->whereIn('media_id', $media->pluck('id'))
            ->whereIn('platform', array_keys($platforms))
            ->get()
            ->groupBy('media_id');

        $labels = [];

        foreach ($media as $story) {
            $readable = $sources->get($story->id);
            $followed = $follows->get($story->id)?->sortBy(fn ($follow): int => $order[$follow->platform])->first();

            $label = match (true) {
                $readable?->contains(fn (ContentSource $source): bool => $source->access_type === AccessType::UserOwned) => (string) __('Your file'),
                $readable !== null => (string) __('Reads in Bookflix'),
                $followed !== null => (string) __('On :platform', ['platform' => $platforms[$followed->platform]['name']]),
                default => null,
            };

            if ($label !== null) {
                $labels[$story->id] = $label;
            }
        }

        return $labels;
    }
}
