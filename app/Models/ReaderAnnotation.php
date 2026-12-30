<?php

namespace App\Models;

use Database\Factories\ReaderAnnotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reader's bookmark or highlight in one book file, at an EPUB CFI. A highlight keeps the words it covers (`excerpt`) and may carry a note; a
 * bookmark keeps the first words of its page. Private to its reader: only the reader page reads and writes them, for their owner.
 *
 * @property int $id
 * @property int $user_id
 * @property int $media_id
 * @property int|null $content_source_id null once the file is deleted: the row is kept for the reader's export
 * @property string $kind `bookmark` or `highlight`
 * @property string $cfi
 * @property string|null $excerpt
 * @property string|null $note
 * @property string|null $chapter
 * @property string $percent
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['user_id', 'media_id', 'content_source_id', 'kind', 'cfi', 'excerpt', 'note', 'chapter', 'percent'])]
class ReaderAnnotation extends Model
{
    /** @use HasFactory<ReaderAnnotationFactory> */
    use HasFactory;

    public const KINDS = ['bookmark', 'highlight'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'percent' => 'decimal:2',
        ];
    }

    /**
     * What the reader page holds of it.
     *
     * @return array{id: int, kind: string, cfi: string, excerpt: string|null, note: string|null, chapter: string|null, percent: float}
     */
    public function toReader(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'cfi' => $this->cfi,
            'excerpt' => $this->excerpt,
            'note' => $this->note,
            'chapter' => $this->chapter,
            'percent' => (float) $this->percent,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return BelongsTo<ContentSource, $this>
     */
    public function contentSource(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class);
    }
}
