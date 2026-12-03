<?php

namespace App\Ai\Safety;

use Illuminate\Http\Request;

/**
 * The reply Ask gives a person who may harm themselves: warm, short, a person to talk to in their region, then a helpline directory (P3-R8).
 * The helplines are config('bookflix.crisis_resources'), each read from the service's own page.
 */
class CrisisResources
{
    /**
     * The region whose helplines to show: the first region in the browser's languages that has an entry, else 'default'. Browser language is
     * not location, which is why every reply also lists the directory. The only place the region is read (Phase 9 prefers the profile's country).
     */
    public static function regionFor(?Request $request = null): string
    {
        $resources = (array) config('bookflix.crisis_resources');
        $header = (string) ($request ?? request())->header('Accept-Language', '');

        foreach (explode(',', $header) as $tag) {
            // A language tag is language[-script][-region]; the region is the two-letter part after the language (and script).
            $parts = explode('-', trim(explode(';', $tag)[0]));

            foreach (array_slice($parts, 1) as $part) {
                if (preg_match('/^[A-Za-z]{2}$/', $part) === 1 && isset($resources[strtoupper($part)]) && strtoupper($part) !== 'DEFAULT') {
                    return strtoupper($part);
                }
            }
        }

        return 'default';
    }

    /**
     * The region's helplines, then the directory, each once.
     *
     * @return list<array{name: string, contact: string, url: string}>
     */
    public static function for(string $region): array
    {
        $resources = (array) config('bookflix.crisis_resources');
        $entries = [];

        foreach ([...($region === 'default' ? [] : (array) ($resources[$region] ?? [])), ...(array) ($resources['default'] ?? [])] as $entry) {
            $entry = ['name' => (string) $entry['name'], 'contact' => (string) $entry['contact'], 'url' => (string) $entry['url']];

            if (! in_array($entry, $entries, true)) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    public static function reply(string $region): string
    {
        $lines = array_map(
            fn (array $entry): string => '- '.$entry['name'].': '.__($entry['contact']).' ('.$entry['url'].')',
            self::for($region),
        );

        return implode("\n\n", [
            __("I'm really sorry you're going through this, and I'm glad you said it. You deserve support from a person right now. If you might act on these thoughts or you are in danger, call your local emergency number now."),
            __('You can talk to someone who is trained to help:')."\n".implode("\n", $lines),
            __("I'm a book assistant, so I can't give you that kind of support. If it would help to talk about something else, or to find a gentle story to keep you company, I'm here for that too."),
        ]);
    }
}
