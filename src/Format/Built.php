<?php

/**
 * A finished article, and what was left out of it.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * A finished article in Apple News Format, and what was left out of it.
 *
 * @since 0.1.0
 */
final readonly class Built
{
    /**
     * Holds one finished article.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $leftOut  in words, such as "3 pictures"
     *
     * @since 0.1.0
     */
    public function __construct(public array $document, public array $leftOut) {}
}
