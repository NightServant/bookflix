<?php

namespace App\Reader;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

/**
 * When a file lives in a private bucket the app does not pass it through PHP (a Vercel function cannot return more than 4.5 MB in one response, and a
 * large book or archive should not cross it at all): once a route has checked who is asking, it answers a 302 to a presigned link that the bucket serves
 * itself, byte ranges included, for `bookflix.storage.link_minutes` (5). A disk that is not a bucket (the local disk) gets null, and the
 * caller streams as before. This is only ever called after every authorization and signature check of the route, so a link is never issued to anyone who
 * would have been refused.
 */
class PresignedRedirect
{
    /**
     * @param  array<string, string>  $headers  the response headers the bucket should send with the file (`ResponseContentType`, `ResponseContentDisposition`, ...)
     */
    public static function to(string $disk, string $path, array $headers = []): ?RedirectResponse
    {
        $filesystem = Storage::disk($disk);

        // Only a bucket (an `s3` disk) is presigned. `providesTemporaryUrls()` alone is not enough: Laravel's local disks can sign URLs too (and a faked disk always does).
        if (config("filesystems.disks.{$disk}.driver") !== 's3' || ! $filesystem->providesTemporaryUrls()) {
            return null;
        }

        $url = $filesystem->temporaryUrl($path, now()->addMinutes((int) config('bookflix.storage.link_minutes')), $headers);

        // The link is a bearer credential until it expires: never cached, and kept out of a cross-origin Referer by the global `Referrer-Policy: same-origin`.
        return redirect()->away($url, 302, ['Cache-Control' => 'private, no-store']);
    }
}
