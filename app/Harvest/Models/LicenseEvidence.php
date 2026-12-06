<?php

namespace App\Harvest\Models;

use App\Harvest\Enums\LicenseVerdict;
use Database\Factories\Harvest\LicenseEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Why the harvester believes it may (or may not) copy a record (brief F5 `license_evidence`): the source's own rights statement, where it says
 * so, for which jurisdiction, and the licence gate's verdict. `decision` is pending until an admin approves or rejects; `reviewer` is that admin's
 * user id in the app's database, never a foreign key.
 *
 * @property int $id
 * @property int $raw_record_id
 * @property string|null $license
 * @property string|null $rights_statement
 * @property string|null $evidence_url
 * @property string|null $jurisdiction
 * @property LicenseVerdict $auto_assessment
 * @property int|null $reviewer
 * @property string $decision
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RawRecord $rawRecord
 */
#[Fillable(['raw_record_id', 'license', 'rights_statement', 'evidence_url', 'jurisdiction', 'auto_assessment', 'reviewer', 'decision', 'decided_at'])]
class LicenseEvidence extends Model
{
    /** @use HasFactory<LicenseEvidenceFactory> */
    use HasFactory;

    protected $connection = 'harvest';

    protected $table = 'license_evidence';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'decision' => 'pending',
    ];

    protected static function newFactory(): LicenseEvidenceFactory
    {
        return LicenseEvidenceFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auto_assessment' => LicenseVerdict::class,
            'reviewer' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RawRecord, $this>
     */
    public function rawRecord(): BelongsTo
    {
        return $this->belongsTo(RawRecord::class);
    }
}
