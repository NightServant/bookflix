<?php

namespace App\Harvest\Adapters;

use App\Enums\ContentFormat;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\FileHosts;

/**
 * Turns a file address into an offer only when `FileHosts` allows it on the adapter's own hosts.
 */
trait OffersFilesOnOwnHosts
{
    /**
     * @return list<string>
     */
    abstract public function allowedHosts(): array;

    protected function offerOnOwnHost(mixed $url, ContentFormat $format, mixed $expectedSha256 = null): ?HarvestFileOffer
    {
        if (! is_string($url) || ! FileHosts::allows($url, $this->allowedHosts())) {
            return null;
        }

        $sha = is_string($expectedSha256) && preg_match('/^[0-9a-f]{64}$/i', $expectedSha256) === 1 ? strtolower($expectedSha256) : null;

        return new HarvestFileOffer(trim($url), $format, $sha);
    }
}
