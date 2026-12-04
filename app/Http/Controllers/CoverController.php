<?php

namespace App\Http\Controllers;

use App\Access\MatureAccess;
use App\Models\Media;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a media's own stored cover from our origin, so WebGL can texture it without CORS and a host that refuses its images to other
 * sites (MangaDex, whose source has the `cache` cover policy) still shows. Not an open proxy: the URL is never
 * taken from the request, only from the media row, and only https hosts the providers allow are fetched (without following redirects).
 */
class CoverController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    /**
     * The hero's phone backdrop (`?size=backdrop`) is drawn blurred, so a 320px WebP looks the same as the full cover at a fraction of the bytes.
     */
    private const BACKDROP_WIDTH = 320;

    private const BACKDROP_QUALITY = 50;

    /**
     * A tile's cover at one of `Media::COVER_WIDTHS` is seen sharp, so it keeps more detail than the blurred backdrop.
     */
    private const WIDTH_QUALITY = 80;

    /**
     * GD decodes to raw pixels, so a tiny file declaring a huge canvas would exhaust memory_limit; such covers are served as they are.
     */
    private const BACKDROP_MAX_SIDE = 4096;

    public function show(Request $request, Media $media): Response
    {
        $url = $media->coverSourceUrl();

        abort_unless(is_string($url) && $this->isAllowed($url), 404);

        // The cover of a mature or adult title is behind the same gate as the title, and is never kept in a shared cache.
        $restricted = $media->isRestricted();

        abort_if($restricted && ! MatureAccess::allows(auth()->user()), 404);

        $disk = Storage::disk('local');
        $path = 'covers/'.sha1($url);

        if (! $disk->exists($path)) {
            $this->store($disk, $path, $this->fetch($url));
        }

        $width = $request->query('w');

        if ($request->query('size') === 'backdrop') {
            $path = $this->resized($disk, $path, self::BACKDROP_WIDTH, self::BACKDROP_QUALITY, '-backdrop');
        } elseif (is_string($width) && in_array((int) $width, Media::COVER_WIDTHS, true) && (string) (int) $width === $width) {
            // A tile's srcset (Task 6.6): one of the fixed widths only, so a request cannot make the server write a file per width.
            $path = $this->resized($disk, $path, (int) $width, self::WIDTH_QUALITY, '-w'.$width);
        }

        // The type comes from the stored bytes (verified as a raster image on the way in), never from the upstream header.
        $info = getimagesize($disk->path($path));

        abort_unless($info !== false && in_array($info['mime'], self::MIME_TYPES, true), 404);

        return $disk->response($path, null, [
            'Content-Type' => $info['mime'],
            'Cache-Control' => ($restricted ? 'private' : 'public').', max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /**
     * Written to a temp name and moved into place, so a concurrent request never streams a half-written file.
     */
    private function store(Filesystem $disk, string $path, string $body): void
    {
        $temp = $path.'.'.Str::random(12).'.tmp';

        $disk->put($temp, $body);
        $disk->move($temp, $path);
    }

    /**
     * The stored cover scaled down to `$width` (never up) as a WebP, kept beside it as `{path}{suffix}` and made once (pruned with it). The
     * cover itself when GD cannot read or write it.
     */
    private function resized(Filesystem $disk, string $path, int $width, int $quality, string $suffix): string
    {
        $resized = $path.$suffix;

        if ($disk->exists($resized)) {
            return $resized;
        }

        $bytes = (string) $disk->get($path);
        $info = getimagesizefromstring($bytes);

        if (! function_exists('imagewebp') || $info === false || max($info[0], $info[1]) > self::BACKDROP_MAX_SIDE) {
            return $path;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false || ! imagepalettetotruecolor($image)) {
            return $path;
        }

        $scaled = imagescale($image, min($width, imagesx($image)));

        ob_start();
        $encoded = $scaled !== false && imagewebp($scaled, null, $quality);
        $body = (string) ob_get_clean();

        if (! $encoded || $body === '') {
            return $path;
        }

        $this->store($disk, $resized, $body);

        return $resized;
    }

    private function isAllowed(string $url): bool
    {
        $parts = filter_var($url, FILTER_VALIDATE_URL) === false ? false : parse_url($url);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && (! isset($parts['port']) || $parts['port'] === 443)
            && in_array(strtolower($parts['host'] ?? ''), $this->allowedHosts(), true);
    }

    /**
     * @return list<string>
     */
    private function allowedHosts(): array
    {
        $hosts = [];

        foreach (config('bookflix.providers', []) as $provider) {
            if (($provider['class'] ?? null) === null) {
                continue;
            }

            array_push($hosts, ...array_values($provider['allowed_hosts'] ?? []));
        }

        return $hosts;
    }

    private function fetch(string $url): string
    {
        try {
            $response = Http::withUserAgent((string) config('bookflix.provider_user_agent'))
                ->connectTimeout(3)
                ->timeout(8)
                ->withoutRedirecting()
                ->accept('image/*')
                ->get($url);
        } catch (ConnectionException) {
            abort(404);
        }

        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        $body = $response->body();

        abort_unless($response->successful() && in_array($type, self::MIME_TYPES, true) && $body !== '' && strlen($body) <= self::MAX_BYTES, 404);

        // The header is the host's claim; the bytes must be a real raster image too (never SVG or HTML under an image type).
        $info = getimagesizefromstring($body);

        abort_unless($info !== false && in_array($info['mime'], self::MIME_TYPES, true), 404);

        return $body;
    }
}
