<?php

namespace Database\Factories\Harvest;

use App\Enums\ContentFormat;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HarvestFile>
 */
class HarvestFileFactory extends Factory
{
    protected $model = HarvestFile::class;

    /**
     * A queued EPUB download on an invented host.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raw_record_id' => RawRecord::factory(),
            'format' => ContentFormat::Epub,
            'source_url' => 'https://library.example/books/'.fake()->unique()->numberBetween(1, 1_000_000).'.epub',
            'status' => FileStatus::Queued,
            'scan_status' => 'not_scanned',
        ];
    }
}
