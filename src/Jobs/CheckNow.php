<?php

/**
 * Asks Apple about the one article a person is looking at.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Sending\Checker;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Asks Apple about the one article a person is looking at.
 *
 * @since next
 */
final readonly class CheckNow implements JobHandler
{
    /**
     * Takes what asks.
     *
     * @since next
     */
    public function __construct(private Checker $checker) {}

    /**
     * Asks about the article in the payload.
     *
     * @since next
     */
    public function handle(JobContext $context): void
    {
        $outcome = $this->checker->check((string) ($context->payload()['itemId'] ?? ''));

        if (! $outcome->done) {
            throw new RuntimeException($outcome->words);
        }

        $context->summary($outcome->words);
    }
}
