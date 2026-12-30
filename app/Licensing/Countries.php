<?php

namespace App\Licensing;

use Collator;
use Locale;

/**
 * The countries a reader or a licence may name: the assigned ISO 3166-1 alpha-2 codes in `config('bookflix.licensing.countries')`.
 */
final class Countries
{
    /** @var array<string, string>|null */
    private static ?array $names = null;

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        /** @var list<string> */
        return config()->array('bookflix.licensing.countries');
    }

    /**
     * Code => English name, sorted by name.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$names === null) {
            $names = [];

            foreach (self::codes() as $code) {
                $names[$code] = (string) Locale::getDisplayRegion('-'.$code, 'en');
            }

            // "Åland Islands" belongs under A.
            (new Collator('en'))->asort($names);
            self::$names = $names;
        }

        return self::$names;
    }

    /**
     * Whether it is an assigned code, in capitals.
     */
    public static function isValid(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }
}
