<?php

/**
 * Builds pieces of a Teme document for tests.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Tests\Support;

/** Short ways to write a document's nodes. */
final class Doc
{
    /** @return array<string, mixed> */
    public static function t(string $text, string ...$marks): array
    {
        return ['type' => 'text', 'text' => $text] + ($marks === [] ? [] : ['marks' => array_map(fn (string $mark): array => ['type' => $mark], $marks)]);
    }

    /** @return array<string, mixed> */
    public static function link(string $text, string $href): array
    {
        return ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'link', 'attrs' => ['href' => $href]]]];
    }

    /**
     * @param  string|array<string, mixed>  ...$inline
     *
     * @return array<string, mixed>
     */
    public static function p(string|array ...$inline): array
    {
        return ['type' => 'paragraph', 'content' => array_map(fn (string|array $node): array => is_string($node) ? self::t($node) : $node, $inline)];
    }

    /**
     * @param  array<array-key, mixed>  ...$items  a node, or a list of them, for each item
     *
     * @return array<string, mixed>
     */
    public static function list(string $type, array ...$items): array
    {
        return ['type' => $type, 'content' => array_map(fn (array $item): array => ['type' => 'listItem', 'content' => array_is_list($item) ? $item : [$item]], $items)];
    }
}
