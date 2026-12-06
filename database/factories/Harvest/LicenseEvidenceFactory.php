<?php

namespace Database\Factories\Harvest;

use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LicenseEvidence>
 */
class LicenseEvidenceFactory extends Factory
{
    protected $model = LicenseEvidence::class;

    /**
     * Gutenberg's own wording, allowed and waiting for an admin.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raw_record_id' => RawRecord::factory(),
            'license' => 'Public domain in the United States',
            'rights_statement' => 'Public domain in the USA.',
            'evidence_url' => 'https://library.example/records/1',
            'jurisdiction' => 'US',
            'auto_assessment' => LicenseVerdict::Allowed,
            'decision' => 'pending',
        ];
    }
}
