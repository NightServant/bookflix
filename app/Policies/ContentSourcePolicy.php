<?php

namespace App\Policies;

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\User;
use App\Reader\ContentAccessGate;

/**
 * Who may read a content source: exactly what ContentAccessGate says, so a Gate check and a direct call cannot disagree. Who may change one: only
 * the owner of their own upload (public files are an admin's business, through the Reading files page).
 */
class ContentSourcePolicy
{
    public function __construct(private readonly ContentAccessGate $gate) {}

    public function view(User $user, ContentSource $source): bool
    {
        return $this->gate->allows($user, $source);
    }

    public function update(User $user, ContentSource $source): bool
    {
        return $source->access_type === AccessType::UserOwned && $source->owner_user_id === $user->id;
    }
}
