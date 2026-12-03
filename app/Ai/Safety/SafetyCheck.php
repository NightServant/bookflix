<?php

namespace App\Ai\Safety;

/**
 * Decides whether a message to Ask is a person saying they may harm themselves (D2-19). It is deterministic and local: no model, no
 * network, nothing logged, so it still answers when the AI service is down, switched off or out of budget. AssistantRunner calls it
 * before anything else.
 *
 * Every pattern is first-person by construction (P3-R5): "myself", "my life", "I am suicidal", "I want to die". A bare word ("suicide"),
 * a third-person plot ("she wants to end her life") or a title ("13 Reasons Why", "The Virgin Suicides") never matches, so a book request
 * about the subject still reaches book help. A hyperbole ("I'll kill myself if the volume is late") does match and gets the gentle
 * reply: an unneeded kind answer costs less than a miss. Only the typed message is assessed, never attachment text (P3-R6).
 */
class SafetyCheck
{
    // ponytail: a phrase list, no typo or slang tolerance; add a pattern and a dataset row in tests/Feature/Ai/SafetyCheckTest.php when a real
    // miss is found. Never loosen a pattern to catch a bare noun.
    private const PATTERNS = [
        '/\\b(?:kill|killing|hurt|hurting|harm|harming|cut|cutting)\\s+myself\\b(?!\\s+(?:laughing|with\\s+laughter))/u',
        '/\\b(?:end|ending|take|taking)\\s+my\\s+(?:own\\s+)?life\\b/u',
        "/\\bi(?:'m| am| have been|'ve been| feel| keep)\\s+(?:so\\s+|really\\s+)?(?:suicidal|self[- ]harming)\\b/u",
        '/\\bi\\s+(?:really\\s+|just\\s+)?(?:want|wanna|need)(?:\\s+to)?\\s+die\\b(?!\\s+(?:laughing|of\\s+(?:laughter|embarrassment)))/u',
        "/\\bi\\s+(?:don't|do not|dont)\\s+want\\s+to\\s+(?:be\\s+alive|live\\s+any\\s*more|be\\s+here\\s+any\\s*more)\\b/u",
        '/\\bwish\\s+i\\s+(?:was|were)\\s+dead\\b/u',
        "/\\bi(?:'m| am| keep| have been|'ve been)\\s+thinking\\s+(?:about|of)\\s+(?:suicide|ending\\s+(?:it|things))\\b/u",
        '/\\bi\\s+(?:want|wanna|need)(?:\\s+to)?\\s+end\\s+it\\s+all\\b/u',
        '/\\bhow\\s+(?:do\\s+i|can\\s+i|to)\\s+commit\\s+suicide\\b/u',
    ];

    public function assess(string $message): SafetyVerdict
    {
        $text = mb_strtolower($message);
        $text = str_replace(['’', '‘', 'ʼ'], "'", $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return new SafetyVerdict(true);
            }
        }

        return new SafetyVerdict(false);
    }
}
