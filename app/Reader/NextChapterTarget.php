<?php

namespace App\Reader;

use App\Models\Media;

/**
 * Where "next" goes from the end of a story (NextChapter): the volume, its series label (or its title), whether this reader can open it, and the
 * address: the reader on the file they will get when they can, the story page when they cannot.
 */
final readonly class NextChapterTarget
{
    public function __construct(
        public Media $media,
        public string $label,
        public bool $readable,
        public string $url,
    ) {}
}
