<?php

namespace App\Legal;

use App\Models\Media;

/**
 * The outside services this Bookflix sends data to, or that readers' browsers contact, read from config at the moment the privacy policy is shown
 * (P3-R3), so the list follows the deployment instead of going stale. A service that is switched off or not configured is not listed. The inventory
 * this follows is in docs/superpowers/plans/mp2-phase-3-ledger.md ("Third parties"); fonts are self-hosted (P3-R1) and there is no
 * error-tracking or CDN service. Analytics is Vercel Web Analytics, listed while it is on (P6-R24). The cover hosts are the ones a reader's
 * browser still loads covers from: every provider host whose source does not have its covers served by Bookflix (P6-R20).
 */
class ThirdParties
{
    /** Mail transports that never leave the app. */
    private const LOCAL_MAILERS = ['log', 'array'];

    /**
     * @return list<array{key: string, name: string, hosts: list<string>, role: string, data: string}>
     */
    public static function all(): array
    {
        return array_values(array_filter([
            self::ai(),
            self::mail(),
            self::storage(),
            self::logs(),
            self::ml(),
            self::analytics(),
            self::catalog(),
            self::covers(),
        ]));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function ai(): ?array
    {
        $host = self::host(config('bookflix.ai.base_url'));

        if (! config('bookflix.ai.enabled') || $host === null) {
            return null;
        }

        return self::entry('ai', __('AI service'), [$host],
            __('Answers Ask, helps with search, and writes summaries and explanations.'),
            __('What is listed under "What we send". Never your name or email.'));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function mail(): ?array
    {
        $names = [];
        $hosts = [];

        foreach (self::mailers((string) config('mail.default')) as $mailer) {
            $transport = (string) config("mail.mailers.{$mailer}.transport", $mailer);

            if (in_array($transport, self::LOCAL_MAILERS, true)) {
                continue;
            }

            if ($transport === 'smtp' && ($host = self::host('smtp://'.config("mail.mailers.{$mailer}.host"))) !== null) {
                $hosts[] = $host;
            } else {
                $names[] = $mailer;
            }
        }

        if ($names === [] && $hosts === []) {
            return null;
        }

        return self::entry('mail', $names === [] ? __('Email delivery') : __('Email delivery (:names)', ['names' => implode(', ', array_unique($names))]), array_values(array_unique($hosts)),
            __('Sends the emails you ask for: verifying your address, resetting your password, and your data export link.'),
            __('Your email address and the email itself.'));
    }

    /**
     * The mailers a mailer name stands for: itself, or each one a failover or round-robin mailer tries.
     *
     * @return list<string>
     */
    private static function mailers(string $mailer): array
    {
        $transport = config("mail.mailers.{$mailer}.transport");

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            return array_values(array_map('strval', (array) config("mail.mailers.{$mailer}.mailers", [])));
        }

        return $mailer === '' ? [] : [$mailer];
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function storage(): ?array
    {
        $disks = array_unique(array_map('strval', [
            config('bookflix.reader.disk'),
            config('bookflix.exports.disk'),
            config('bookflix.avatar_disk'),
            config('livewire.temporary_file_upload.disk'),
        ]));

        $buckets = array_filter($disks, fn (string $disk): bool => config("filesystems.disks.{$disk}.driver") === 's3');

        if ($buckets === []) {
            return null;
        }

        $hosts = array_values(array_unique(array_filter(array_map(fn (string $disk): ?string => self::host(config("filesystems.disks.{$disk}.endpoint")), $buckets))));

        return self::entry('storage', __('File storage'), $hosts,
            __('Stores files in a private bucket: uploaded books, data exports, avatars and files on their way in.'),
            __('The files themselves. Your browser fetches a file from it through a link that expires after a few minutes.'));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function logs(): ?array
    {
        $host = self::host(config('logging.channels.security.url'));

        if (config('logging.channels.security.driver') !== 'custom' || $host === null) {
            return null;
        }

        return self::entry('logs', __('Security log service'), [$host],
            __('Keeps the security log away from the app server, so it survives a restart and can be checked after an incident.'),
            __('Security events, such as failed sign-ins and admin actions, with the IP address and account number. No passwords or messages.'));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function ml(): ?array
    {
        $host = self::host(config('services.ml.url'));

        if ($host === null) {
            return null;
        }

        return self::entry('ml', __('Recommendation service'), [$host],
            __('Runs on Bookflix\'s own infrastructure. It works out popularity, similar stories and suggestions.'),
            __('It reads the same database as Bookflix, and receives the words you search for to match them by meaning.'));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function analytics(): ?array
    {
        if (! config('bookflix.analytics.vercel')) {
            return null;
        }

        return self::entry('analytics', __('Vercel Web Analytics'), [],
            __('Counts page views: which pages people open and where they came from, so Bookflix can see what to improve. It runs from Bookflix\'s own address, sets no cookies, and is not used on admin pages.'),
            __('For each page view: the page address without anything after "?" (with conversation, collection and link codes hidden), the page you came from, your country, region and city, and your device type, operating system and browser. Vercel tells visits apart by a code made from the request that it discards after a day, and does not tie a view to you or to your IP address.'));
    }

    /**
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}
     */
    private static function catalog(): array
    {
        return self::entry('catalog', __('Catalog sources'), self::providerHosts(),
            __('Catalog data: titles, creators, descriptions and covers. Bookflix fetches it on a schedule.'),
            __('Nothing about readers. Requests come from Bookflix\'s servers, not your browser.'));
    }

    /**
     * Only while some source's covers still load from its own host (P6-R20: every source's are served by Bookflix unless set back to hotlink).
     *
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}|null
     */
    private static function covers(): ?array
    {
        $hosts = array_values(array_diff(self::providerHosts(), Media::cachedCoverHosts()));

        if ($hosts === []) {
            return null;
        }

        return self::entry('covers', __('Cover images'), $hosts,
            __('Cover images load directly in your browser from these hosts. Bookflix serves every other cover itself.'),
            __('What any website receives when your browser loads an image: your IP address and browser details.'));
    }

    /**
     * The hosts of every catalog provider that has code behind it (a provider with no class is a placeholder and is never contacted).
     *
     * @return list<string>
     */
    private static function providerHosts(): array
    {
        $hosts = [];

        foreach ((array) config('bookflix.providers') as $provider) {
            if (is_array($provider) && ($provider['class'] ?? null) !== null) {
                foreach ((array) ($provider['allowed_hosts'] ?? []) as $host) {
                    $hosts[] = (string) $host;
                }
            }
        }

        return array_values(array_unique($hosts));
    }

    private static function host(mixed $url): ?string
    {
        $host = is_string($url) && $url !== '' ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    /**
     * @param  list<string>  $hosts
     * @return array{key: string, name: string, hosts: list<string>, role: string, data: string}
     */
    private static function entry(string $key, string $name, array $hosts, string $role, string $data): array
    {
        return ['key' => $key, 'name' => $name, 'hosts' => $hosts, 'role' => $role, 'data' => $data];
    }
}
