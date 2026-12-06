<?php

namespace App\Actions\Reader;

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Moves a reader's own upload to the story it really is (Task 7.8, "Change story"). Only its owner may, and only to a story they may see. Their
 * place in the old story stays on that story: the progress rows that pointed at this file let go of it, as when the file is deleted.
 */
class RematchUpload
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, ContentSource $source, Media $media): void
    {
        Gate::forUser($user)->authorize('update', $source);

        if ($media->trashed() || ! Media::query()->visibleTo($user)->whereKey($media->id)->exists()) {
            throw ValidationException::withMessages(['media' => __('Choose a story from the catalog.')]);
        }

        if ($source->media_id === $media->id) {
            return;
        }

        DB::transaction(function () use ($source, $media): void {
            ReadingProgress::query()->where('content_source_id', $source->id)->update(['content_source_id' => null]);

            $source->forceFill(['media_id' => $media->id])->save();
        });
    }
}
