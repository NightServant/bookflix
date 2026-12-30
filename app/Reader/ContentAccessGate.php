<?php

namespace App\Reader;

use App\Enums\AccessType;
use App\Enums\ContentStatus;
use App\Licensing\LicenseGate;
use App\Models\ContentSource;
use App\Models\User;

/**
 * The one answer to "may this person read this file?". It fails closed: every condition must hold, and anything not named here is a no.
 * Both ContentSourcePolicy::view and every reader route go through it, so the rule is not copied anywhere.
 */
class ContentAccessGate
{
    /**
     * An active reader, a story that is there and not gated for them (the mature gate holds), a file that has arrived, and either a verified
     * public-domain source (any reader), a verified licensed one whose licence covers them today (LicenseGate), or an upload verified for its owner (only the owner). A link out is never streamed.
     * A guest (no user) is allowed only what `allowsGuest` names (P7-R13).
     */
    public function allows(?User $user, ContentSource $source): bool
    {
        if ($user === null) {
            return $this->allowsGuest($source);
        }

        if ($user->isDeactivated()) {
            return false;
        }

        if ($source->access_type === AccessType::ExternalLink || ! $this->hasFile($source)) {
            return false;
        }

        // The relation leaves out a soft-deleted story, so a removed story ends reading at once.
        $media = $source->media;

        if ($media === null || $media->isGatedFor($user)) {
            return false;
        }

        return match ($source->access_type) {
            AccessType::PublicDomain => $source->isVerified(),
            AccessType::Licensed => $source->isVerified() && app(LicenseGate::class)->allows($source, $user),
            AccessType::UserOwned => $source->owner_user_id === $user->id && $source->isVerified(),
        };
    }

    /**
     * An admin checking a file before verifying it: any verification state, but never a reader's own upload (those are private) and only when a
     * file is stored. This opens the file from the admin side only; it never lets an admin read it as a reader.
     */
    public function preview(User $admin, ContentSource $source): bool
    {
        return $admin->is_admin
            && ! $admin->isDeactivated()
            && $source->access_type !== AccessType::UserOwned
            && $source->access_type !== AccessType::ExternalLink
            && $source->storage_path !== null;
    }

    /**
     * The guest rule (P7-R13, D2-25), a closed allow-list: a public-domain file, or a licensed one with a worldwide licence in force, that an admin
     * verified, ready and stored, on a story that is there and that the mature gate does not hide from someone signed out. Nothing else: not an
     * upload, not a link out.
     */
    private function allowsGuest(ContentSource $source): bool
    {
        if (! in_array($source->access_type, [AccessType::PublicDomain, AccessType::Licensed], true) || ! $source->isVerified() || ! $this->hasFile($source)) {
            return false;
        }

        $media = $source->media;

        return $media !== null && ! $media->isGatedFor(null) && app(LicenseGate::class)->allows($source, null);
    }

    private function hasFile(ContentSource $source): bool
    {
        return $source->status === ContentStatus::Ready && $source->storage_path !== null;
    }
}
