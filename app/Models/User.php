<?php

namespace App\Models;

use App\Actions\Ratings\RecalculateRatedMedia;
use App\Enums\ReadingLength;
use App\Social\ReviewSummaries;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $timezone The browser's IANA zone; null counts as UTC.
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property bool $is_admin
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $deletion_notice_sent_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
    ];

    protected static function booted(): void
    {
        // An admin's email is not theirs to change (A6, P5-R4): any save, from any page or a forged request, that changes the email of the admin
        // who is signed in is refused. The console (no one signed in) and the system owner's tooling still can.
        static::updating(function (User $user): void {
            if ($user->is_admin && $user->isDirty('email') && auth()->id() === $user->getKey()) {
                throw ValidationException::withMessages(['email' => __('The email address of an admin account cannot be changed here.')]);
            }
        });

        // A deactivated reader is left out of every rating (see RecalculateMediaRating), so deactivating or reactivating one, whichever way it is done,
        // refreshes the stories they rated.
        static::updated(function (User $user): void {
            if ($user->wasChanged('deactivated_at')) {
                app(RecalculateRatedMedia::class)->handle($user);

                // The words of a deactivated reader leave every review summary at once (P10-R11); a reactivation lets them back in on the next rebuild.
                if ($user->isDeactivated()) {
                    app(ReviewSummaries::class)->invalidateForAuthor($user);
                }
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
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'deactivated_at' => 'datetime',
            'deletion_notice_sent_at' => 'datetime',
        ];
    }

    /**
     * The user's reading profile; unsaved column defaults when no row exists yet.
     *
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class)->withDefault([
            'preferred_languages' => [],
            'reading_length' => ReadingLength::Any,
            'personalization_enabled' => true,
            'show_mature' => false,
            'email_new_episodes' => false,
        ]);
    }

    /**
     * The stories in the reader's library (see App\Actions\Library for the only writers).
     *
     * @return HasMany<LibraryEntry, $this>
     */
    public function library(): HasMany
    {
        return $this->hasMany(LibraryEntry::class);
    }

    /**
     * The series the reader follows on official platforms (see App\Platforms\PlatformRegistry for which may be shown).
     *
     * @return HasMany<UserFollow, $this>
     */
    public function follows(): HasMany
    {
        return $this->hasMany(UserFollow::class);
    }

    /**
     * The reader's own collections (see App\Actions\Library for the only writers).
     *
     * @return HasMany<Collection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    /**
     * The reader's saved assistant chats; the only way to reach one (P11-R23).
     *
     * @return HasMany<AssistantConversation, $this>
     */
    public function assistantConversations(): HasMany
    {
        return $this->hasMany(AssistantConversation::class);
    }

    /**
     * The reader's own scores (see App\Actions\Ratings\RateMedia for the only writer).
     *
     * @return HasMany<Rating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /**
     * What the reader said they like (see App\Actions\Preferences\SavePreferences for the only writer).
     *
     * @return HasMany<UserPreference, $this>
     */
    public function preferences(): HasMany
    {
        return $this->hasMany(UserPreference::class);
    }

    /**
     * Where a signed-in user is sent "home": the admin dashboard for an admin, Fortify's home path (Home) for a reader.
     */
    public function homePath(): string
    {
        return $this->is_admin ? route('admin.index', absolute: false) : Fortify::redirects('login');
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Limit the query to accounts that have not been deactivated.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /**
     * Whether interactions may be recorded and used for personalization.
     */
    public function personalizationEnabled(): bool
    {
        return $this->profile->personalization_enabled;
    }

    /**
     * Whether the "Why this?" popover may ask an outside AI service for a sentence: AI is on, personalization is on and the reader opted in (P11-R18).
     */
    public function aiExplanationsEnabled(): bool
    {
        return (bool) config('bookflix.ai.enabled') && $this->personalizationEnabled() && $this->profile->ai_explanations_enabled;
    }

    /**
     * Public URL of the uploaded avatar, or null when none was uploaded.
     */
    public function avatarUrl(): ?string
    {
        $path = $this->profile->avatar_path;

        return $path ? Storage::disk(config('bookflix.avatar_disk'))->url($path) : null;
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
