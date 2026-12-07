<?php

namespace App\Harvest;

/**
 * Whether a file address may be fetched: https on the default port, no credentials in it, a host on the adapter's own list (compared the way
 * the exclusion list compares hosts), and that host not on the exclusion list either, whatever a source's vetting says.
 */
final class FileHosts
{
    /**
     * @param  list<string>  $hosts
     */
    public static function allows(string $url, array $hosts): bool
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = ExcludedSources::hostOf($url);
        $allowed = array_map(ExcludedSources::normalizeHost(...), $hosts);

        return $host !== null && in_array($host, $allowed, true) && ExcludedSources::hostReason($host) === null;
    }
}
