<?php

namespace App\Platforms;

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\PlatformLink;

/**
 * Copies the verified "Where to read" links that point at a known platform into `platform_links` (D2-20). The rows they come from are never changed or
 * deleted, and a story that already has a link for the platform keeps it, so this can run again at any time.
 */
class CopyExternalLinks
{
    public function __construct(private readonly PlatformRegistry $platforms) {}

    /**
     * @return int how many platform links were created
     */
    public function run(): int
    {
        $created = 0;

        ContentSource::query()
            ->where('access_type', AccessType::ExternalLink->value)
            ->whereNotNull('verified_at')->whereNotNull('verified_by')
            ->whereNotNull('url')
            ->lazyById(500)
            ->each(function (ContentSource $source) use (&$created): void {
                $platform = $this->platforms->keyFor((string) $source->url);

                if ($platform === null) {
                    return;
                }

                $link = PlatformLink::query()->createOrFirst(['media_id' => $source->media_id, 'platform' => $platform], ['series_url' => $source->url]);

                $created += $link->wasRecentlyCreated ? 1 : 0;
            });

        return $created;
    }
}
