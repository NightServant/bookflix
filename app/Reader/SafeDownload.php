<?php

namespace App\Reader;

use App\Catalog\Providers\ProviderUnavailable;
use App\Reader\Archives\UnsafeArchive;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches a file without trusting the host: no redirects, and a size cap that holds whether the host declares the length or not. The caller
 * checks the host first. Used by the reader's public-domain download and by the harvester.
 */
final class SafeDownload
{
    /**
     * Streams the file to `$temp`, stopping at the size cap whether the host declares its length or not. Redirects are not followed, so the
     * file can only come from the address that passed the host check.
     *
     * @throws ContentFetchRefused
     * @throws ProviderUnavailable
     */
    public static function toFile(string $url, string $temp, int $maxBytes, string $userAgent): void
    {
        $tooLarge = new ContentFetchRefused(__('The file is too large.'));

        $response = self::send(fn () => Http::withUserAgent($userAgent)
            ->timeout(300)
            ->retry(0)
            ->withOptions([
                'sink' => $temp,
                'allow_redirects' => false,
                'on_headers' => function ($response) use ($maxBytes, $tooLarge): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                        throw $tooLarge;
                    }
                },
                'progress' => function ($total, $downloaded) use ($maxBytes, $tooLarge): void {
                    if ($downloaded > $maxBytes) {
                        throw $tooLarge;
                    }
                },
            ])
            ->get($url));

        if ($response->status() === 404 || $response->redirect()) {
            throw new ContentFetchRefused(__('The file is no longer at its address.'));
        }

        // The hook above stops a real download early; this covers a client that did not run it.
        if ((int) $response->header('Content-Length') > $maxBytes) {
            throw $tooLarge;
        }
    }

    /**
     * Run a request, turning an unreachable host and a server error into an outage the queue retries. A refusal thrown from inside the transfer
     * (the size hooks) comes back wrapped by Guzzle and Laravel, so the previous-exception chain is searched for it and it is rethrown as itself:
     * a file that is too large must fail at once with its own reason, not be retried as an outage.
     *
     * The trait `SendsProviderRequests` is not used here on purpose: it maps every 4xx to an outage and a 429 to a provider rate limit, while a
     * file host's 403 or a redirect has to reach the caller as a response so it fails the file instead of being retried.
     *
     * @param  callable(): Response  $request
     *
     * @throws ContentFetchRefused
     * @throws UnsafeArchive
     * @throws ProviderUnavailable
     */
    public static function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (Throwable $exception) {
            for ($found = $exception; $found !== null; $found = $found->getPrevious()) {
                if ($found instanceof ContentFetchRefused || $found instanceof UnsafeArchive) {
                    throw $found;
                }
            }

            if ($exception instanceof ConnectionException) {
                throw new ProviderUnavailable($exception->getMessage(), previous: $exception);
            }

            throw $exception;
        }

        if ($response->status() === 429 || $response->serverError()) {
            throw new ProviderUnavailable("Provider answered HTTP {$response->status()}.");
        }

        return $response;
    }
}
