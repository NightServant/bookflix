<?php

namespace App\Models;

use Database\Factories\CreatorApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An application sent through "Publish on Bookflix". Everything in it was typed by a stranger, so it is only ever shown as text. What an admin decides
 * is never filled from a request.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $works
 * @property string|null $links
 * @property string $rights_held
 * @property string $status One of STATUSES.
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $admin_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'works', 'links', 'rights_held'])]
class CreatorApplication extends Model
{
    /** @use HasFactory<CreatorApplicationFactory> */
    use HasFactory;

    public const STATUSES = ['pending', 'contacted', 'accepted', 'declined'];

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return ['pending' => __('Pending'), 'contacted' => __('Contacted'), 'accepted' => __('Accepted'), 'declined' => __('Declined')];
    }
}
