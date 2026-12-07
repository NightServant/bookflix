<?php

namespace App\Harvest;

/**
 * The brief's F4 exclusion list (`bookflix.harvest.excluded_hosts` and `excluded_names`, P8-R8). A host is excluded when it is a listed domain or a
 * subdomain of one, compared on the whole host after lowercasing, dropping a trailing dot and converting an international name to its ASCII form,
 * so `WWW.LibGen.is.` is caught and `notlibgen.is.example.org` is not. A name or key is excluded when it contains a listed name, case ignored.
 * An address without an https host is refused too: the harvester never fetches anything else.
 */
final class ExcludedSources
{
    /**
     * Why a source with this address and name may not be used, or null when it may.
     */
    public static function reason(string $baseUrl, string $name): ?string
    {
        $host = self::hostOf($baseUrl);

        if ($host === null || strtolower((string) parse_url(trim($baseUrl), PHP_URL_SCHEME)) !== 'https') {
            return __('A source needs an https address.');
        }

        return self::hostReason($host) ?? self::nameReason($name);
    }

    /**
     * Why this host may not be fetched from, or null when it may.
     */
    public static function hostReason(string $host): ?string
    {
        $host = self::normalizeHost($host);

        if ($host === '') {
            return __('A source needs an https address.');
        }

        foreach (config()->array('bookflix.harvest.excluded_hosts', []) as $domain) {
            $domain = self::normalizeHost((string) $domain);

            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.'.$domain))) {
                return __(':host is on the list of sites Bookflix never uses.', ['host' => $domain]);
            }
        }

        return null;
    }

    /**
     * Why a source with this name (or key) may not be used, or null when it may.
     */
    public static function nameReason(string $name): ?string
    {
        $name = mb_strtolower($name);

        foreach (config()->array('bookflix.harvest.excluded_names', []) as $excluded) {
            $excluded = mb_strtolower(trim((string) $excluded));

            if ($excluded !== '' && str_contains($name, $excluded)) {
                return __('":name" is on the list of tools and sites Bookflix never uses.', ['name' => $excluded]);
            }
        }

        return null;
    }

    /**
     * The normalized host of a URL, or null when it has none.
     */
    public static function hostOf(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) && self::normalizeHost($host) !== '' ? self::normalizeHost($host) : null;
    }

    /**
     * A host lowercased, without a trailing dot, and in ASCII form when it is an international name.
     */
    public static function normalizeHost(string $host): string
    {
        $host = rtrim(strtolower(trim($host)), '.');

        if ($host !== '' && preg_match('/[^\x20-\x7e]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $host = is_string($ascii) ? $ascii : $host;
        }

        return $host;
    }
}
