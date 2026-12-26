<?php

/**
 * One article's standing on Apple News, as the plugin keeps it.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

use DateTimeImmutable;

/**
 * One article's standing on Apple News. An Apple ID means Apple has, or had,
 * a copy; the plugin forgets it only when Apple confirms the copy is gone.
 *
 * @since 0.1.0
 */
final readonly class Article
{
    /**
     * Holds one row of the plugin's table.
     *
     * @param  list<string>  $leftOut  what couldn't be sent, in words
     * @param  bool  $wasSent  whether it was ever on Apple News
     * @param  bool  $removedByHand  whether a person asked for it to come off, here or at Apple
     * @param  bool  $meant  whether it was to be sent, and wasn't public yet
     * @param  bool  $creating  whether a create left and its answer was never recorded
     *
     * @since 0.1.0
     */
    public function __construct(
        public string $itemId,
        public string $title,
        public ?string $appleId,
        public ?string $revision,
        public ?string $address,
        public State $state,
        public ?string $reason,
        public array $leftOut,
        public ?string $checksum,
        public bool $wasSent,
        public bool $removedByHand,
        public bool $meant,
        public bool $creating,
        public ?DateTimeImmutable $sentAt,
    ) {}
}
