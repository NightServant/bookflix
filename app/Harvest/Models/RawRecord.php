<?php

namespace App\Harvest\Models;

use App\Catalog\Data\ProviderRecord;
use App\Harvest\Enums\RecordState;
use Carbon\CarbonImmutable;
use Database\Factories\Harvest\RawRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One work as a source described it (brief F5 `raw_records`), unique per source and external id. `payload` keeps the source's own record under
 * `record`, plus what the harvester worked out from it: `rights`, `file` (the offer), `normalized` (title, creators, ISBNs, the dedupe key) and,
 * later, `enriched` and `duplicate_of`. `checksum` is the SHA-256 of the source's record alone, so an unchanged record costs nothing next time.
 *
 * @property int $id
 * @property int $source_id
 * @property string $external_id
 * @property array<string, mixed> $payload
 * @property string $checksum
 * @property Carbon $fetched_at
 * @property RecordState $state
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Source $source
 * @property-read HarvestFile|null $file
 * @property-read LicenseEvidence|null $evidence
 * @property-read Promotion|null $promotion
 */
#[Fillable(['source_id', 'external_id', 'payload', 'checksum', 'fetched_at', 'state'])]
class RawRecord extends Model
{
    /** @use HasFactory<RawRecordFactory> */
    use HasFactory;

    protected $connection = 'harvest';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => 'new',
    ];

    protected static function newFactory(): RawRecordFactory
    {
        return RawRecordFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'fetched_at' => 'datetime',
            'state' => RecordState::class,
        ];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * @return HasOne<HarvestFile, $this, HarvestFile|null>
     */
    public function file(): HasOne
    {
        return $this->hasOne(HarvestFile::class);
    }

    /**
     * @return HasOne<LicenseEvidence, $this, LicenseEvidence|null>
     */
    public function evidence(): HasOne
    {
        return $this->hasOne(LicenseEvidence::class);
    }

    /**
     * @return HasOne<Promotion, $this, Promotion|null>
     */
    public function promotion(): HasOne
    {
        return $this->hasOne(Promotion::class);
    }

    /**
     * The source's own record as the provider gave it, rebuilt from the stored payload: what the adapter and the catalogue import read.
     */
    public function providerRecord(): ProviderRecord
    {
        $payload = $this->payload;

        return new ProviderRecord(
            provider: is_string($payload['provider'] ?? null) ? $payload['provider'] : $this->loadMissing('source')->source->adapter,
            externalId: $this->external_id,
            payload: is_array($payload['record'] ?? null) ? $payload['record'] : [],
            sourceUrl: is_string($payload['source_url'] ?? null) ? $payload['source_url'] : null,
            fetchedAt: CarbonImmutable::parse($this->fetched_at),
        );
    }
}
