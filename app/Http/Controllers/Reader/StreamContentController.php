<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Models\ContentSource;
use App\Reader\ByteRangeResponse;
use App\Reader\ContentAccessGate;
use App\Reader\ContentUrl;
use App\Reader\PresignedRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a reader's file (or, from a private bucket, redirects to its short-lived presigned link). The address is signed and short-lived (see ContentUrl), but a signature alone is not trusted: the signed `user` must be the
 * person signed in (or, for a guest, the signed `guest` must be their session's hash), and the access gate is asked again now, so a source
 * unverified after the address was issued stops at once. The path comes from the source row, never from the request.
 */
class StreamContentController extends Controller
{
    public function __invoke(Request $request, ContentAccessGate $gate, ContentSource $source): Response
    {
        abort_unless(ContentUrl::isFor($request), 403);
        abort_unless($gate->allows($request->user(), $source), 403);

        if (! Storage::disk(ContentSource::disk())->exists((string) $source->storage_path)) {
            return response('This file is no longer available.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        // A private bucket serves the file itself (ranges included) through a short-lived presigned link; a disk that cannot is streamed from here.
        return PresignedRedirect::to(ContentSource::disk(), (string) $source->storage_path, [
            'ResponseContentType' => $source->format->mimeType(),
            'ResponseContentDisposition' => 'inline',
            'ResponseCacheControl' => 'private, no-store',
        ]) ?? ByteRangeResponse::make($request, $source);
    }
}
