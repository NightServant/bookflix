<?php

namespace App\Harvest\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A harvested record copied into the catalogue (brief F5 `promotions`). `bookflix_media_id` and `promoted_by` name rows of the app's database by
 * number only; `promoted_by` is null for a system promotion (auto-approve), which leaves the reading file unverified (P8-R15).
 *
 * @property int $id
 * @property int $raw_record_id
 * @property int $bookflix_media_id
 * @property int|null $promoted_by
 * @property Carbon $promoted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RawRecord $rawRecord
 */
#[Fillable(['raw_record_id', 'bookflix_media_id', 'promoted_by', 'promoted_at'])]
class Promotion extends Model
{
    protected $connection = 'harvest';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bookflix_media_id' => 'integer',
            'promoted_by' => 'integer',
            'promoted_at' => 'datetime',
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
