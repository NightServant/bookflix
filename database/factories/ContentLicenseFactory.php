<?php

namespace Database\Factories;

use App\Enums\LicenseRights;
use App\Models\ContentLicense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentLicense>
 */
class ContentLicenseFactory extends Factory
{
    /**
     * Define the model's default state: an approved worldwide licence that started yesterday and runs for a year.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'licensor' => 'Example Studio',
            'rights' => LicenseRights::Stream,
            'worldwide' => true,
            'territories' => [],
            'starts_on' => today()->subDay(),
            'ends_on' => today()->addYear(),
            'approved_by' => User::factory()->admin(),
            'approved_at' => now(),
        ];
    }

    /**
     * It ended yesterday.
     */
    public function expired(): static
    {
        return $this->state(fn () => ['starts_on' => today()->subYear(), 'ends_on' => today()->subDay()]);
    }

    public function unapproved(): static
    {
        return $this->state(fn () => ['approved_by' => null, 'approved_at' => null]);
    }
}
