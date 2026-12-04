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
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a media's own cover from our origin, so WebGL can texture it without CORS, a host that refuses its images to other sites
 * (MangaDex) still shows, and every source with the `cache` cover policy (all of them, P6-R20) loads from one place. Not an open proxy:
 * the URL is never taken from the request, only from the media row, and only https hosts the providers allow are fetched. A redirect is
 * followed by hand, at most three hops, and only to a host the providers allow or one of their `cover_redirect_hosts`.
 *
 * A public cover may be kept by a shared cache (`s-maxage`, Vercel's CDN), so most requests never reach PHP; a mature or adult one may not.
 */
class CoverController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Open Library answers with two: covers.openlibrary.org, then archive.org, then one of its iaNNNNNN.us.archive.org hosts.
     */
    private const MAX_REDIRECTS = 3;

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
        $body = $this->stored($disk, $path);

        if ($body === null) {
            $body = $this->fetch($url);
            $this->store($disk, $path, $body);
        }

        $width = $request->query('w');

        if ($request->query('size') === 'backdrop') {
            $body = $this->resized($disk, $path, $body, self::BACKDROP_WIDTH, self::BACKDROP_QUALITY, '-backdrop');
        } elseif (is_string($width) && in_array((int) $width, Media::COVER_WIDTHS, true) && (string) (int) $width === $width) {
            // A tile's srcset (Task 6.6): one of the fixed widths only, so a request cannot make the server write a file per width.
            $body = $this->resized($disk, $path, $body, (int) $width, self::WIDTH_QUALITY, '-w'.$width);
        }

        // The type comes from the bytes (verified as a raster image on the way in), never from the upstream header.
        $info = getimagesizefromstring($body);

        abort_unless($info !== false && in_array($info['mime'], self::MIME_TYPES, true), 404);

        return response($body, 200, [
            'Content-Type' => $info['mime'],
            'Cache-Control' => $restricted ? 'private, max-age=86400, immutable' : 'public, max-age=86400, s-maxage=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function stored(Filesystem $disk, string $path): ?string
    {
        $body = $disk->exists($path) ? $disk->get($path) : null;

        return is_string($body) && $body !== '' ? $body : null;
    }

    /**
     * Written to a temp name and moved into place, so a concurrent request never reads a half-written file. A disk that cannot be written
     * (a read-only host such as Vercel, where only /tmp is writable) keeps nothing: the cover is served from memory and fetched again on the
     * next miss, which the shared cache in front of us makes rare.
     */
    private function store(Filesystem $disk, string $path, string $body): void
    {
        $temp = $path.'.'.Str::random(12).'.tmp';

        try {
            if (! $disk->put($temp, $body) || ! $disk->move($temp, $path)) {
                $disk->delete($temp);
            }
        } catch (FilesystemException) {
            // The local disk does not throw on a failed write, but Flysystem does when it cannot make the covers directory.
        }
    }

    /**
     * The cover scaled down to `$width` (never up) as a WebP, kept beside it as `{path}{suffix}` and made once (pruned with it). The
     * cover itself when GD cannot read or write it.
     */
    private function resized(Filesystem $disk, string $path, string $bytes, int $width, int $quality, string $suffix): string
    {
        $resized = $path.$suffix;
        $stored = $this->stored($disk, $resized);

        if ($stored !== null) {
            return $stored;
        }

        $info = getimagesizefromstring($bytes);

        if (! function_exists('imagewebp') || $info === false || max($info[0], $info[1]) > self::BACKDROP_MAX_SIDE) {
            return $bytes;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false || ! imagepalettetotruecolor($image)) {
            return $bytes;
        }

        $scaled = imagescale($image, min($width, imagesx($image)));

        ob_start();
        $encoded = $scaled !== false && imagewebp($scaled, null, $quality);
        $body = (string) ob_get_clean();

        if (! $encoded || $body === '') {
            return $bytes;
        }

        $this->store($disk, $resized, $body);

        return $body;
    }

    /**
     * An https URL on port 443 with no user part, on a host a provider allows. A redirect may also land on one of the providers'
     * `cover_redirect_hosts` or a subdomain of one (`ia800100.us.archive.org` under `archive.org`, never `evilarchive.org`).
     */
    private function isAllowed(string $url, bool $redirect = false): bool
    {
        $parts = filter_var($url, FILTER_VALIDATE_URL) === false ? false : parse_url($url);

        if (! is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        if (in_array($host, $this->providerHosts('allowed_hosts'), true)) {
            return true;
        }

        return $redirect && collect($this->providerHosts('cover_redirect_hosts'))
            ->contains(fn (string $allowed): bool => $host === $allowed || str_ends_with($host, '.'.$allowed));
    }

    /**
     * @return list<string>
     */
    private function providerHosts(string $key): array
    {
        $hosts = [];

        foreach (config('bookflix.providers', []) as $provider) {
            if (($provider['class'] ?? null) === null) {
                continue;
            }

            array_push($hosts, ...array_map(strtolower(...), array_values($provider[$key] ?? [])));
        }

        return $hosts;
    }

    private function fetch(string $url): string
    {
        for ($hop = 0; ; $hop++) {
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

            if (! $response->redirect()) {
                break;
            }

            // Each hop is checked like the first URL, so a redirect can never send the server to a host nobody allowed.
            $url = $this->location($url, (string) $response->header('Location'));

            abort_unless($hop < self::MAX_REDIRECTS && $url !== null && $this->isAllowed($url, redirect: true), 404);
        }

        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        $body = $response->body();

        abort_unless($response->successful() && in_array($type, self::MIME_TYPES, true) && $body !== '' && strlen($body) <= self::MAX_BYTES, 404);

        // The header is the host's claim; the bytes must be a real raster image too (never SVG or HTML under an image type).
        $info = getimagesizefromstring($body);

        abort_unless($info !== false && in_array($info['mime'], self::MIME_TYPES, true), 404);

        return $body;
    }

    /**
     * The absolute URL a `Location` header points to: a full URL as it is, `//host/path` and `/path` against the URL that answered. Null for
     * anything else (an empty header, a relative path).
     */
    private function location(string $from, string $location): ?string
    {
        $location = trim($location);

        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }

        if (str_starts_with($location, '/')) {
            return 'https://'.parse_url($from, PHP_URL_HOST).$location;
        }

        return preg_match('/^[a-z][a-z0-9+.-]*:/i', $location) === 1 ? $location : null;
    }
}
