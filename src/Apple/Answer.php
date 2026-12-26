<?php

/**
 * What Apple says about one article.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

/**
 * What Apple says about one article it holds.
 *
 * @since 0.1.0
 */
final readonly class Answer
{
    /**
     * Holds Apple's words as they came.
     *
     * @param  string  $state  Apple's own word, such as PROCESSING or LIVE
     * @param  bool  $applied  false when Apple kept its own optimized copy and left the update out
     *
     * @since 0.1.0
     */
    public function __construct(
        public string $id,
        public string $revision,
        public string $state,
        public ?string $address,
        public bool $applied = true,
    ) {}
}
