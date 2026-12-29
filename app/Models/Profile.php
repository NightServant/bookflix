<?php

namespace App\Models;

use App\Enums\ReadingLength;
use App\Events\HomePreferencesChanged;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $avatar_path
 * @property string|null $headline A line under the reader's name on their profile page, at most 120 characters (P10-R19).
 * @property string|null $bio
 * @property list<string> $preferred_languages
 * @property ReadingLength $reading_length
 * @property bool $personalization_enabled
 * @property bool $ai_explanations_enabled Opt-in (P11-R18): the "Why this?" popover may send two stories' public details to an outside AI service; counts only while personalization is on.
 * @property bool $show_mature The reader asked to see mature and adult titles; counts only with `adult_confirmed_at` (see App\Access\MatureAccess).
 * @property Carbon|null $adult_confirmed_at When the reader confirmed they are 18 or older.
 * @property Carbon|null $onboarded_at
 * @property string|null $country ISO 3166-1 alpha-2, chosen in Settings (D2-21); null counts as unknown, which only worldwide licences cover.
 * @property bool $email_new_episodes Opt-in: an email when a followed series has a new episode.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'avatar_path',
    'headline',
    'bio',
    'preferred_languages',
    'reading_length',
    'personalization_enabled',
    'ai_explanations_enabled',
    'show_mature',
    'adult_confirmed_at',
    'onboarded_at',
    'country',
    'email_new_episodes',
])]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /**
     * Whatever saves the profile, a new profile row (its first save is a change from the column defaults) or a change to mature access or personalization drops the reader's cached home shelves.
     */
    protected static function booted(): void
    {
        static::saved(function (self $profile): void {
            if ($profile->wasRecentlyCreated || $profile->wasChanged(['show_mature', 'adult_confirmed_at', 'personalization_enabled'])) {
                HomePreferencesChanged::dispatch($profile->user_id);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferred_languages' => 'array',
            'reading_length' => ReadingLength::class,
            'personalization_enabled' => 'boolean',
            'ai_explanations_enabled' => 'boolean',
            'show_mature' => 'boolean',
            'adult_confirmed_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'email_new_episodes' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
