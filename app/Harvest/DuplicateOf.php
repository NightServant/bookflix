<?php

namespace App\Harvest;

/**
 * What a harvested record duplicates: by the file's checksum, an identifier (an ISBN, or the source's own id already in the catalogue) or the
 * normalized title and author; on the harvest side (`reference` is a raw record id) or in production (`reference` is a media id).
 */
final readonly class DuplicateOf
{
    /**
     * @param  'checksum'|'identifier'|'title_author'  $kind
     * @param  'harvest'|'production'  $side
     */
    public function __construct(
        public string $kind,
        public string $side,
        public string $reference,
    ) {}

    /**
     * @return array{kind: string, side: string, reference: string}
     */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'side' => $this->side, 'reference' => $this->reference];
    }
}
