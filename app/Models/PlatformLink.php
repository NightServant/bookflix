<?php

namespace App\Models;

use Database\Factories\PlatformLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where a story is published on an official platform. A row alone shows nothing: a page renders it only while App\Platforms\PlatformRegistry says the
 * platform is confirmed and the address is on one of its hosts.
 *
 * @property int $id
 * @property int $media_id
 * @property string $platform A key of `config('bookflix.platforms')`.
 * @property string $series_url
 * @property string|null $episode_url_template An https address holding `{episode}`, or null when the platform has no stable episode address (P9-R4).
 * @property list<string>|null $regions ISO 3166-1 alpha-2 codes the platform serves the story in, null when unknown.
 * @property int|null $latest_episode
 * @property Carbon|null $latest_episode_checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['media_id', 'platform', 'series_url', 'episode_url_template', 'regions', 'latest_episode', 'latest_episode_checked_at'])]
class PlatformLink extends Model
{
    /** @use HasFactory<PlatformLinkFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'regions' => 'array',
            'latest_episode' => 'integer',
            'latest_episode_checked_at' => 'datetime',
        ];
    }

    /**
     * The address of one episode, or null when there is no usable template (P9-R4): the caller falls back to the series page. The caller still
     * checks the result against the platform's hosts.
     */
    public function episodeUrl(int $episode): ?string
    {
        $template = (string) $this->episode_url_template;

        if (! str_starts_with($template, 'https://') || ! str_contains($template, '{episode}')) {
            return null;
        }

        return str_replace('{episode}', (string) $episode, $template);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
