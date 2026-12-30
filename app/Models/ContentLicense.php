<?php

namespace App\Models;

use App\Enums\LicenseRights;
use Carbon\CarbonInterface;
use Database\Factories\ContentLicenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * What a licensor agreed to: which stories Bookflix may show, where and until when. It counts from its first day to the end of its last, once an
 * admin approved it (App\Licensing\LicenseGate). The terms and the agreement are for admins only.
 *
 * @property int $id
 * @property string $licensor
 * @property LicenseRights $rights
 * @property bool $worldwide
 * @property list<string> $territories ISO 3166-1 alpha-2 codes; empty when it is worldwide.
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $revenue_terms
 * @property string|null $agreement_path On the private disk `config('bookflix.licensing.disk')`.
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $expiry_warned_at
 * @property Carbon|null $expired_handled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['licensor', 'rights', 'worldwide', 'territories', 'starts_on', 'ends_on', 'revenue_terms', 'agreement_path', 'approved_by', 'approved_at', 'expiry_warned_at', 'expired_handled_at'])]
#[Hidden(['revenue_terms', 'agreement_path'])]
class ContentLicense extends Model
{
    /** @use HasFactory<ContentLicenseFactory> */
    use HasFactory;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'worldwide' => false,
        'territories' => '[]',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rights' => LicenseRights::class,
            'worldwide' => 'boolean',
            'territories' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'approved_at' => 'datetime',
            'expiry_warned_at' => 'datetime',
            'expired_handled_at' => 'datetime',
        ];
    }

    /**
     * The stories it covers.
     *
     * @return BelongsToMany<Media, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'content_license_media');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Approved, and the day is one of its days, the last one included.
     */
    public function isActiveOn(CarbonInterface $date): bool
    {
        return $this->approved_at !== null && $date->toDateString() >= $this->starts_on->toDateString() && $date->toDateString() <= $this->ends_on->toDateString();
    }

    /**
     * Whether it covers a country; one not known is covered by a worldwide licence only (D2-21).
     */
    public function coversCountry(?string $code): bool
    {
        return $this->worldwide || ($code !== null && in_array($code, $this->territories, true));
    }

    /**
     * The licences in force today.
     *
     * @param  Builder<ContentLicense>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('approved_at')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today());
    }
}
