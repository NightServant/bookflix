<?php

namespace App\Models;

use Database\Factories\UserFollowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reader following a story on an official platform, with where they are in it. The reading happens there, so the progress is what the reader tells us.
 *
 * @property int $id
 * @property int $user_id
 * @property int $media_id
 * @property string $platform A key of `config('bookflix.platforms')`.
 * @property int|null $last_episode_read
 * @property bool $notify
 * @property int|null $opened_episode The episode the "Continue on" link opened, until the reader answers the return prompt (P9-R5).
 * @property Carbon|null $opened_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'media_id', 'platform', 'last_episode_read', 'notify', 'opened_episode', 'opened_at'])]
class UserFollow extends Model
{
    /** @use HasFactory<UserFollowFactory> */
    use HasFactory;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'notify' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_episode_read' => 'integer',
            'notify' => 'boolean',
            'opened_episode' => 'integer',
            'opened_at' => 'datetime',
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
     * The story's address on this platform, or null when it has been removed since. It keys on two columns, so it is a query, not a relation.
     */
    public function link(): ?PlatformLink
    {
        return PlatformLink::query()->where('media_id', $this->media_id)->where('platform', $this->platform)->first();
    }

    /**
     * The episode to read next: the one after the last the reader finished, the first when they have not said.
     */
    public function nextEpisode(): int
    {
        return ($this->last_episode_read ?? 0) + 1;
    }
}
