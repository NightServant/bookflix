<?php

namespace App\Support;

/**
 * A short name for the device behind a session, from its user agent, for Settings › Security › Sessions (P4-R6): "Chrome on Mac". The browser is
 * the first of Edge, Opera, Firefox, Chrome and Safari whose token is in the agent (Edge and Opera also carry "Chrome", and Chrome carries
 * "Safari", so the order matters), else "Browser"; the system is the first of iPhone, iPad, Android, Mac, Windows and Linux (an iPhone also says
 * "Mac OS X" and Android says "Linux"), else "device". It is a label, not a fingerprint: nothing else is read from the agent.
 */
final class DeviceLabel
{
    /** @var array<string, string> token in the agent => browser */
    private const BROWSERS = ['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'];

    /** @var list<string> */
    private const SYSTEMS = ['iPhone', 'iPad', 'Android', 'Mac', 'Windows', 'Linux'];

    /** The systems that are phones or tablets, for the row's icon. */
    private const MOBILE = ['iPhone', 'iPad', 'Android'];

    public static function fromUserAgent(?string $userAgent): string
    {
        return __(':browser on :system', ['browser' => self::browser($userAgent), 'system' => self::system($userAgent)]);
    }

    public static function isMobile(?string $userAgent): bool
    {
        return in_array(self::system($userAgent), self::MOBILE, true);
    }

    private static function browser(?string $userAgent): string
    {
        foreach (self::BROWSERS as $token => $browser) {
            if (str_contains((string) $userAgent, $token)) {
                return $browser;
            }
        }

        return __('Browser');
    }

    private static function system(?string $userAgent): string
    {
        foreach (self::SYSTEMS as $system) {
            if (str_contains((string) $userAgent, $system)) {
                return $system;
            }
        }

        return __('device');
    }
}
