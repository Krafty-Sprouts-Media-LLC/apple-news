<?php

/**
 * How one attempt to send or remove an article ended.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

/**
 * How one attempt ended, in words for whoever asked for it.
 *
 * @since 0.1.0
 */
final readonly class Outcome
{
    /**
     * Holds how it ended.
     *
     * @param  bool  $done  whether it did what was asked, or there was nothing left to do
     *
     * @since 0.1.0
     */
    public function __construct(public bool $done, public string $words) {}
}
