<?php

namespace App\Discovery\Search\Legs;

use App\Discovery\Search\SearchFilters;
use App\Discovery\Search\SearchLeg;
use App\Models\DeweyClass;
use App\Models\Media;
use App\Models\MediaDeweyClass;

class SubjectLeg implements SearchLeg
{
    public function key(): string
    {
        return 'subject';
    }

    /**
     * Media whose public primary class is, or sits below, a class whose name holds every query word (accents ignored) or whose code is the query.
     * Only the primary class counts, so a secondary or rejected class never makes a story turn up.
     */
    public function ids(string $query, SearchFilters $filters, int $limit = 100): array
    {
        // The matching classes first, as their own small query, then every class at or below them. One query with a self-join let the planner pair
        // every class with every other one before filtering by name when table statistics were stale (about a million unaccent and to_tsvector
        // calls: 17 s for one search in a browser test run), so the name match must run before the join, never after it.
        $paths = DeweyClass::query()
            ->where(fn ($match) => $match
                ->whereRaw("to_tsvector('simple', immutable_unaccent(name)) @@ plainto_tsquery('simple', immutable_unaccent(?))", [$query])
                ->orWhere('code', $query))
            ->pluck('path')
            ->unique()
            ->values();

        if ($paths->isEmpty()) {
            return [];
        }

        $classIds = DeweyClass::query()
            ->where(function ($tree) use ($paths) {
                foreach ($paths as $path) {
                    $tree->orWhere('path', $path)->orWhere('path', 'like', addcslashes((string) $path, '\\%_').'/%');
                }
            })
            ->select('id');

        $ids = $filters->apply(Media::query()->unmerged())
            ->whereIn('media.id', MediaDeweyClass::query()->publicPrimary()->whereIn('dewey_class_id', $classIds)->select('media_id'))
            ->orderByDesc('media.ratings_count')
            ->orderBy('media.id')
            ->limit($limit)
            ->pluck('media.id');

        return array_values($ids->all());
    }
}
