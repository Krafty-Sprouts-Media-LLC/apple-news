<?php

/**
 * Asks Apple about the one article a person is looking at.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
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
 * @since 0.1.0
 */
final readonly class CheckNow implements JobHandler
{
    /**
     * Takes what asks.
     *
     * @since 0.1.0
     */
    public function __construct(private Checker $checker) {}

    /**
     * Asks about the article in the payload.
     *
     * @since 0.1.0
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
