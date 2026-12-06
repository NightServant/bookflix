<?php

namespace App\Reader;

use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The only way a reader's browser gets to a file: a short-lived signed address bound to one reader. The signature is relative (no host), so the
 * address works behind any proxy; the `user` value is what ties it to a person, and the stream route checks it against who is signed in. A guest's
 * address (P7-R13) carries `guest` instead: a hash of their session id (never the id itself), which the route checks against the session it is
 * asked from, so the address is no use outside that browser.
 */
class ContentUrl
{
    public static function for(?User $user, ContentSource $source): string
    {
        return URL::temporarySignedRoute(
            'reader.stream',
            now()->addMinutes((int) config('bookflix.reader.url_ttl_minutes')),
            ['source' => $source->id, ...self::holder($user)],
            absolute: false,
        );
    }

    /**
     * Who an address is for: `['user' => id]` for a reader, `['guest' => session hash]` for a guest. A guest's session is marked so that it is
     * kept (and its cookie sent) for as long as they read.
     *
     * @return array{user: int}|array{guest: string}
     */
    public static function holder(?User $user): array
    {
        if ($user !== null) {
            return ['user' => $user->id];
        }

        session()->put('reader.guest', true);

        return ['guest' => self::guestHash()];
    }

    /**
     * The hash a guest's addresses carry, for the current session: HMAC-SHA256 of the session id under the app key.
     */
    public static function guestHash(): string
    {
        return hash_hmac('sha256', session()->getId(), (string) config('app.key'));
    }

    /**
     * Whether a signed reader address is for whoever is asking: the signed-in reader it names, or, with nobody signed in, the guest whose session
     * it was made in. Anything else (a guest's address to a reader, a reader's to a guest, another session) is not.
     */
    public static function isFor(Request $request): bool
    {
        $user = $request->user();

        if ($user !== null) {
            return ! $request->query->has('guest') && (string) $request->query('user') === (string) $user->id;
        }

        $guest = $request->query('guest');

        return ! $request->query->has('user') && is_string($guest) && hash_equals(self::guestHash(), $guest);
    }

    /**
     * The admin's own address to a file awaiting verification, bound to the admin the same way a reader's is.
     */
    public static function preview(User $admin, ContentSource $source): string
    {
        return URL::temporarySignedRoute(
            'admin.content.preview',
            now()->addMinutes((int) config('bookflix.reader.url_ttl_minutes')),
            ['source' => $source->id, 'user' => $admin->id],
            absolute: false,
        );
    }
}
