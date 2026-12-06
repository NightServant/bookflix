<?php

namespace App\Harvest\Models;

use App\Harvest\Enums\SourceAccess;
use App\Harvest\ExcludedSources;
use App\Harvest\SourceRefused;
use Carbon\CarbonImmutable;
use Database\Factories\Harvest\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A place the harvester may fetch from (brief F5 `sources`). A source starts disabled and unapproved; only the owner approves one
 * (`php artisan harvest:approve`). `adapter` names its entry in `bookflix.harvest.adapters`. `vetting` holds the vetting note's fields and any
 * adapter settings (a feed path, extra file hosts); `incremental` holds what the next run sends back (ETag, Last-Modified, a cursor). Null caps
 * fall back to `bookflix.harvest.default_caps`. `approved_by` is a user id in the app's database, never a foreign key.
 *
 * Every save is checked: a source on the F4 list (its address, a file host it lists, its name or key) is refused, and so is one switched on
 * before the owner approved it. `canRun()` checks it all again from the stored row, so a source a raw query switched on still never runs.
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

    protected static function booted(): void
    {
        static::saving(function (Source $source): void {
            $refusal = $source->refusal();

            if ($refusal !== null) {
                throw new SourceRefused($refusal);
            }

            if ($source->enabled && ! $source->isApproved()) {
                throw new SourceRefused(__('A source is switched on only after the owner approves it (php artisan harvest:approve).'));
            }
        });
    }

    /**
     * Why this source may never be used (the F4 list), or null.
     */
    public function refusal(): ?string
    {
        $reason = ExcludedSources::reason((string) $this->base_url, (string) $this->name) ?? ExcludedSources::nameReason((string) $this->key);

        foreach ($this->fileHosts() as $host) {
            $reason ??= ExcludedSources::hostReason($host);
        }

        return $reason;
    }

    /**
     * Approved by the owner: an admin's id and the time are on record, with the date the terms were checked.
     */
    public function isApproved(): bool
    {
        return $this->approved_at !== null && $this->approved_by !== null && $this->terms_checked_at !== null;
    }

    /**
     * Whether a run may start: switched on, approved, not paused by the circuit breaker and not excluded.
     */
    public function canRun(): bool
    {
        return $this->enabled && $this->isApproved() && $this->paused_at === null && $this->refusal() === null;
    }

    /**
     * A value the last run kept in `incremental` (`since`, `etag`, `last_modified`, a page token), when it is a non-empty string.
     */
    public function incrementalValue(string $key): ?string
    {
        $value = $this->incremental[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * When the last complete walk of the source started (`incremental.since`), so the next one asks only for what changed after it.
     */
    public function since(): ?CarbonImmutable
    {
        $since = $this->incrementalValue('since');

        try {
            return $since === null ? null : CarbonImmutable::parse($since);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The hosts the source's files may come from besides its own (`vetting.file_hosts`).
     *
     * @return list<string>
     */
    public function fileHosts(): array
    {
        $hosts = $this->vetting['file_hosts'] ?? [];

        return is_array($hosts) ? array_values(array_filter(array_map(fn (mixed $host): string => is_string($host) ? $host : '', $hosts), fn (string $host): bool => $host !== '')) : [];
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
