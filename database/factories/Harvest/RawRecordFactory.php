<?php

namespace Database\Factories\Harvest;

use App\Harvest\Enums\RecordState;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawRecord>
 */
class RawRecordFactory extends Factory
{
    protected $model = RawRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = 'An Invented Tale '.fake()->unique()->numberBetween(1, 1_000_000);
        $record = ['title' => $title, 'authors' => ['Ada Example']];

        return [
            'source_id' => Source::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1, 10_000_000),
            'payload' => ['record' => $record, 'source_url' => null],
            'checksum' => hash('sha256', (string) json_encode($record)),
            'fetched_at' => now(),
            'state' => RecordState::New,
        ];
    }
}
