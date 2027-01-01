<?php

namespace App\Catalog\Ingestion;

use App\Models\MediaType;
use Illuminate\Container\Attributes\Scoped;

/**
 * Media type ids by slug, read once per queue job (one catalogue page) or request instead of up to four times a record. The catalogue walk talks to a
 * database far away, so every query counts. Scoped: a queue worker forgets it after each job, so a long-running worker never keeps a stale list, and a
 * slug it does not know is read again before it counts as unknown.
 */
#[Scoped]
class MediaTypeIds
{
    /** @var array<string, int>|null */
    private ?array $ids = null;

    public function id(string $slug): ?int
    {
        return $this->all()[$slug] ?? $this->all(fresh: true)[$slug] ?? null;
    }

    /**
     * The ids of the slugs that name a media type; unknown slugs are left out.
     *
     * @param  list<string>  $slugs
     * @return list<int>
     */
    public function ids(array $slugs): array
    {
        $known = array_intersect_key($this->all(), array_flip($slugs));

        if (count($known) < count(array_unique($slugs))) {
            $known = array_intersect_key($this->all(fresh: true), array_flip($slugs));
        }

        return array_values($known);
    }

    /**
     * @return array<string, int>
     */
    private function all(bool $fresh = false): array
    {
        if ($fresh || $this->ids === null) {
            $this->ids = MediaType::query()->pluck('id', 'slug')->map(fn (mixed $id): int => (int) $id)->all();
        }

        return $this->ids;
    }
}
