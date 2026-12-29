<?php

namespace Database\Factories;

use App\Models\Media;
use App\Models\PlatformLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformLink>
 */
class PlatformLinkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_id' => Media::factory(),
            'platform' => 'webtoon',
            'series_url' => 'https://example.com/series/1',
            'episode_url_template' => null,
        ];
    }
}
