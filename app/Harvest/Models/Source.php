<?php

namespace App\Harvest\Models;

use App\Harvest\Enums\SourceAccess;
use Database\Factories\Harvest\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A place the harvester may fetch from (brief F5 `sources`). A source starts disabled and unapproved; only the owner approves one
 * (`php artisan harvest:approve`). `adapter` names its entry in `bookflix.harvest.adapters`. `vetting` holds the vetting note's fields and any
 * adapter settings (a feed path, extra file hosts); `incremental` holds what the next run sends back (ETag, Last-Modified, a cursor). Null caps
 * fall back to `bookflix.harvest.default_caps`. `approved_by` is a user id in the app's database, never a foreign key.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $base_url
 * @property string $adapter
 * @property SourceAccess $access_type
 * @property string $license_policy
 * @property string|null $jurisdiction
 * @property int $rate_limit_per_minute
 * @property string $cadence
 * @property array<string, mixed>|null $vetting
 * @property array<string, mixed>|null $incremental
 * @property Carbon|null $terms_checked_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property bool $enabled
 * @property int $consecutive_failures
 * @property Carbon|null $paused_at
 * @property int|null $max_files
 * @property int|null $max_bytes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'name', 'base_url', 'adapter', 'access_type', 'license_policy', 'jurisdiction', 'rate_limit_per_minute', 'cadence', 'vetting', 'incremental', 'terms_checked_at', 'approved_by', 'approved_at', 'enabled', 'consecutive_failures', 'paused_at', 'max_files', 'max_bytes'])]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    protected $connection = 'harvest';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'enabled' => false,
        'cadence' => 'daily',
        'consecutive_failures' => 0,
    ];

    protected static function newFactory(): SourceFactory
    {
        return SourceFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_type' => SourceAccess::class,
            'rate_limit_per_minute' => 'integer',
            'vetting' => 'array',
            'incremental' => 'array',
            'terms_checked_at' => 'datetime',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
            'enabled' => 'boolean',
            'consecutive_failures' => 'integer',
            'paused_at' => 'datetime',
            'max_files' => 'integer',
            'max_bytes' => 'integer',
        ];
    }

    /**
     * @return HasMany<HarvestRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(HarvestRun::class);
    }

    /**
     * @return HasMany<RawRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(RawRecord::class);
    }
}
