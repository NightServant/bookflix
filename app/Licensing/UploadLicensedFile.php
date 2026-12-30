<?php

namespace App\Licensing;

use App\Enums\AccessType;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\UploadContentSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * An admin adds the file of a story a licence covers. The file is judged from its bytes like a reader's own (UploadContentSource), and it counts as
 * verified by the admin who adds it: readers can open it at once, where and for as long as the licence says (LicenseGate).
 */
class UploadLicensedFile
{
    public function __construct(private readonly UploadContentSource $uploads) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $admin, ContentLicense $license, Media $media, UploadedFile $file): ContentSource
    {
        if ($admin->isDeactivated()) {
            throw new AuthorizationException;
        }

        Gate::forUser($admin)->authorize('access-admin');

        if ($license->state() === 'ended') {
            throw ValidationException::withMessages(['file' => __('This licence has ended. Change its end date first.')]);
        }

        if (! $license->media()->whereKey($media->id)->exists()) {
            throw ValidationException::withMessages(['uploadStory' => __('Choose a story this licence covers.')]);
        }

        return $this->uploads->keep($media, $file, "content/licensed/{$license->id}", [
            'access_type' => AccessType::Licensed,
            'license' => "Licensed by {$license->licensor} (licence #{$license->id})",
            'rights_holder' => $license->licensor,
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);
    }
}
