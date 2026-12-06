<?php

namespace Database\Factories\Harvest;

use App\Harvest\Enums\SourceAccess;
use App\Harvest\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    protected $model = Source::class;

    /**
     * A disabled, unapproved source on an invented host, as every new source starts.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = 'source-'.fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'key' => $key,
            'name' => 'Test library '.fake()->unique()->numberBetween(1, 1_000_000),
            'base_url' => 'https://library.example',
            'adapter' => 'demo',
            'access_type' => SourceAccess::Api,
            'license_policy' => 'us_public_domain',
            'jurisdiction' => 'US',
            'rate_limit_per_minute' => 30,
            'cadence' => 'daily',
            'vetting' => null,
            'incremental' => null,
            'enabled' => false,
        ];
    }

    /**
     * Approved by the owner (user id 1) and switched on, the only state in which a source runs.
     */
    public function approved(): static
    {
        return $this->state(fn (): array => [
            'terms_checked_at' => now(),
            'approved_by' => 1,
            'approved_at' => now(),
            'enabled' => true,
        ]);
    }
}
