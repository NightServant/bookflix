<?php

namespace App\Platforms;

use App\Models\PlatformLink;
use Illuminate\Database\Eloquent\Collection;

/**
 * The official platforms Bookflix knows (`config('bookflix.platforms')`). Every page, job and notice that names a platform or links to one asks here
 * first: a platform is shown to readers only while it is `confirmed`, whatever rows the database holds. Config is read on each call.
 *
 * @phpstan-type Platform array{name: string, confirmed: bool, url_patterns: list<string>, feed_url_template: string|null}
 */
class PlatformRegistry
{
    /**
     * @return array<string, Platform>
     */
    public function all(): array
    {
        /** @var array<string, Platform> */
        return config()->array('bookflix.platforms');
    }

    /**
     * The platforms readers may see.
     *
     * @return array<string, Platform>
     */
    public function confirmed(): array
    {
        return array_filter($this->all(), fn (array $platform): bool => $platform['confirmed'] === true);
    }

    /**
     * @return Platform|null
     */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    public function name(string $key): ?string
    {
        return $this->find($key)['name'] ?? null;
    }

    public function isConfirmed(string $key): bool
    {
        return ($this->find($key)['confirmed'] ?? false) === true;
    }

    /**
     * Whether an address is an https page on one of the platform's own hosts (or a subdomain of one), confirmed or not.
     */
    public function matches(string $key, string $url): bool
    {
        $parts = parse_url($url);

        // A user part is how a listed host is made to look like the site ("https://webtoons.com@elsewhere.example").
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        foreach ($this->find($key)['url_patterns'] ?? [] as $pattern) {
            if ($host === $pattern || str_ends_with($host, '.'.$pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The story's links a page may show: on a confirmed platform and on one of its hosts, in the registry's order.
     *
     * @param  Collection<int, PlatformLink>  $links
     * @return Collection<int, PlatformLink>
     */
    public function visible(Collection $links): Collection
    {
        $order = array_flip(array_keys($this->confirmed()));

        return $links
            ->filter(fn (PlatformLink $link): bool => isset($order[$link->platform]) && $this->matches($link->platform, $link->series_url))
            ->sortBy(fn (PlatformLink $link): int => $order[$link->platform])
            ->values();
    }

    /**
     * Where "Continue on" goes: the episode, or the series page when there is no episode address or it leads off the platform's own hosts.
     *
     * @return array{url: string, direct: bool}
     */
    public function destination(PlatformLink $link, int $episode): array
    {
        $url = $link->episodeUrl($episode);

        return $url !== null && $this->matches($link->platform, $url)
            ? ['url' => $url, 'direct' => true]
            : ['url' => $link->series_url, 'direct' => false];
    }

    /**
     * The first platform whose hosts an address is on, confirmed or not; null when it is on none.
     */
    public function keyFor(string $url): ?string
    {
        foreach (array_keys($this->all()) as $key) {
            if ($this->matches($key, $url)) {
                return $key;
            }
        }

        return null;
    }
}
