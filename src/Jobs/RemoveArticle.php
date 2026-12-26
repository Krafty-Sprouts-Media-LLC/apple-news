<?php

/**
 * Takes one article down, by itself or because a person asked.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Sending\Remover;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Takes one article down. Teme tries it again when it throws.
 *
 * @since 0.1.0
 */
final readonly class RemoveArticle implements JobHandler
{
    /** How often Teme tries remove-article; the manifest leaves it at Teme's own three. */
    private const int TRIES = 3;

    /**
     * Takes what removes.
     *
     * @param  bool  $now  whether a person is waiting to hear, so a refusal fails the job
     *
     * @since 0.1.0
     */
    public function __construct(private Remover $remover, private bool $now = false) {}

    /**
     * Removes the article in the payload.
     *
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        // Counts as started: see SendArticle.
        $context->progress(0, 1);

        // The editor's panel names the article itemId; a row of the plugin's own table, record.
        $itemId = (string) ($context->payload()['itemId'] ?? $context->payload()['record'] ?? '');
        $outcome = $this->remover->remove($itemId, $this->now, $this->now || $context->attempt() >= self::TRIES);

        if ($this->now && ! $outcome->done) {
            throw new RuntimeException($outcome->words);
        }

        $context->summary($outcome->words);
    }
}
