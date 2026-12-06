<?php

namespace App\Harvest;

use App\Harvest\Models\Source;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The harvester as a good citizen (brief F5): it names itself and a contact address in every request, and keeps to each source's own rate.
 */
final class Politeness
{
    /**
     * @throws MissingHarvestContact
     */
    public static function userAgent(): string
    {
        $contact = config('bookflix.harvest.contact_email');
        $contact = is_string($contact) ? trim($contact) : '';

        if ($contact === '' || filter_var($contact, FILTER_VALIDATE_EMAIL) === false) {
            throw new MissingHarvestContact(__('Set HARVEST_CONTACT_EMAIL to an address the sources can write to before the harvester runs.'));
        }

        return "Bookflix-Harvester/1.0 (+https://github.com/NightServant/bookflix; contact: {$contact})";
    }

    /**
     * Spend one of the source's requests for this minute (`rate_limit_per_minute`); false when they are used up.
     */
    public static function attempt(Source $source): bool
    {
        return RateLimiter::attempt('harvest-source:'.$source->id, max(1, $source->rate_limit_per_minute), fn (): bool => true, 60) !== false;
    }
}
