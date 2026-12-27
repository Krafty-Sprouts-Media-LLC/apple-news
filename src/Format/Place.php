<?php

/**
 * Says where in an article Apple found a fault, in the article's own words.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.1
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * Says where in an article Apple found a fault, in the article's own words.
 * Apple names a place as a path into the document it was sent, such as
 * components, 12, text, which means nothing to a writer.
 *
 * @since 0.1.1
 */
final class Place
{
    private const int MOST = 60;

    /**
     * The words at that place, or those just before it when it has none;
     * null when the path leads nowhere in the article's components.
     *
     * @param  array<string, mixed>  $document  Apple News Format, as sent
     * @param  list<string|int>  $path  as Apple gives it
     *
     * @since 0.1.1
     */
    public static function words(array $document, array $path): ?string
    {
        if (($path[0] ?? null) !== 'components' || ! is_numeric($path[1] ?? null)) {
            return null;
        }

        $components = array_values((array) ($document['components'] ?? []));

        for ($at = min((int) $path[1], count($components) - 1); $at >= 0; $at--) {
            $words = self::of((array) $components[$at]);

            if ($words !== '') {
                return $words;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $component */
    private static function of(array $component): string
    {
        $html = $component['text'] ?? $component['html'] ?? '';

        if (! is_string($html) || Html::blank($html)) {
            foreach ((array) ($component['components'] ?? []) as $inner) {
                $words = self::of((array) $inner);

                if ($words !== '') {
                    return $words;
                }
            }

            return '';
        }

        // A tag ends a word: "<p>One</p><p>Two</p>" reads "One Two".
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return mb_strlen($text) > self::MOST ? rtrim(mb_substr($text, 0, self::MOST)).'…' : $text;
    }
}
