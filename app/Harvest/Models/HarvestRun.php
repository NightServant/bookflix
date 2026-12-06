<?php

namespace App\Harvest\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One catalogue run of a source (brief F5 `harvest_runs`). `status` is running, succeeded, failed or deferred (rate limited, picked up again later).
 * `counts` holds fetched, new, updated and failed (P8-R2); `report` the caps and the projected storage line.
 *
 * @property int $id
 * @property int $source_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property string $status
 * @property array{fetched: int, new: int, updated: int, failed: int} $counts
 * @property string|null $error
 * @property array<string, mixed>|null $report
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Source $source
 */
#[Fillable(['source_id', 'started_at', 'finished_at', 'status', 'counts', 'error', 'report'])]
class HarvestRun extends Model
{
    protected $connection = 'harvest';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'counts' => 'array',
            'report' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
