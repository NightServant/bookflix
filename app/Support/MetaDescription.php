<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A page's meta description from free text such as a synopsis (Task 6.1): tags stripped, entities decoded, whitespace squished, and cut to
 * `$limit` characters on a word boundary with an ellipsis. Blank text has no description, so the caller falls back to its own sentence.
 */
final class MetaDescription
{
    public static function make(?string $text, int $limit = 155): ?string
    {
        if ($text === null) {
            return null;
        }

        // Block tags become spaces first, so "<p>One.</p><p>Two.</p>" reads "One. Two." rather than "One.Two.".
        $spaced = (string) preg_replace('#<(?:/?(?:p|div|li|ul|ol|h[1-6]|blockquote|tr|td|th|section|article)\b[^>]*|br\s*/?)>#i', ' $0', $text);
        $plain = Str::of(html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8'))->squish();

        if ($plain->isEmpty()) {
            return null;
        }

        if ($plain->length() <= $limit) {
            return $plain->toString();
        }

        // The last space within one character past the limit ends the last whole word that fits (Str::limit drops a word that ends exactly
        // on the limit). One unbroken word longer than the limit is cut at the limit.
        $window = $plain->substr(0, $limit + 1)->toString();
        $space = mb_strrpos($window, ' ');
        $kept = $space === false ? mb_substr($window, 0, $limit) : mb_substr($window, 0, $space);

        return rtrim($kept, ' ,;:').'…';
    }
}
