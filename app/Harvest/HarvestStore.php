<?php

namespace App\Harvest;

use App\Harvest\Enums\FileStatus;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;

/**
 * What a source has on the harvest disk, against its caps (`sources.max_files` and `max_bytes`, else `bookflix.harvest.default_caps`). Every
 * file row that has not failed counts, queued ones included, so a run never queues more than the cap allows.
 */
final class HarvestStore
{
    /**
     * @return array{files: int, bytes: int, downloaded: int}
     */
    public static function usage(Source $source): array
    {
        $row = HarvestFile::query()
            ->whereIn('raw_record_id', RawRecord::query()->select('id')->where('source_id', $source->id))
            ->where('status', '!=', FileStatus::Failed->value)
            ->toBase()
            ->selectRaw('count(*) as files, coalesce(sum(bytes), 0) as bytes, count(bytes) as downloaded')
            ->first();

        return ['files' => (int) ($row->files ?? 0), 'bytes' => (int) ($row->bytes ?? 0), 'downloaded' => (int) ($row->downloaded ?? 0)];
    }

    /**
     * @return array{files: int, bytes: int}
     */
    public static function caps(Source $source): array
    {
        $defaults = config()->array('bookflix.harvest.default_caps', []);

        return [
            'files' => $source->max_files ?? (int) ($defaults['files'] ?? 50),
            'bytes' => $source->max_bytes ?? (int) ($defaults['bytes_mb'] ?? 2048) * 1048576,
        ];
    }

    public static function capReached(Source $source): bool
    {
        $usage = self::usage($source);
        $caps = self::caps($source);

        return $usage['files'] >= $caps['files'] || $usage['bytes'] >= $caps['bytes'];
    }
}
