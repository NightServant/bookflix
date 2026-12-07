<?php

namespace App\Harvest\Models;

use App\Enums\ContentFormat;
use App\Harvest\Enums\FileStatus;
use Database\Factories\Harvest\HarvestFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The file of a harvested record (brief F5 `files`, table `files`). `storage_key` is a path on the private `harvest-raw` disk: `raw/...` for a file
 * that passed every check, `quarantine/...` for one that failed (kept, never offered), null when nothing was stored. `scan_status` is clean,
 * infected or not_scanned (D2-12: with no scanner a file stays not_scanned and `scanned_at` stays null).
 *
 * @property int $id
 * @property int $raw_record_id
 * @property ContentFormat $format
 * @property string $source_url
 * @property string|null $storage_key
 * @property string|null $sha256
 * @property int|null $bytes
 * @property string|null $detected_mime
 * @property string $scan_status
 * @property Carbon|null $scanned_at
 * @property FileStatus $status
 * @property string|null $failure_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RawRecord $rawRecord
 */
#[Fillable(['raw_record_id', 'format', 'source_url', 'storage_key', 'sha256', 'bytes', 'detected_mime', 'scan_status', 'scanned_at', 'status', 'failure_reason'])]
class HarvestFile extends Model
{
    /** @use HasFactory<HarvestFileFactory> */
    use HasFactory;

    protected $connection = 'harvest';

    protected $table = 'files';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'queued',
        'scan_status' => 'not_scanned',
    ];

    protected static function newFactory(): HarvestFileFactory
    {
        return HarvestFileFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => ContentFormat::class,
            'bytes' => 'integer',
            'scanned_at' => 'datetime',
            'status' => FileStatus::class,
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
