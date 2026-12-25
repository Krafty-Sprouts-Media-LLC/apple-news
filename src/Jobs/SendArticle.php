<?php

/**
 * Sends one article, by itself or because a person asked.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Sending\Sender;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Sends one article. When Apple asks to wait, it comes back when Apple said.
 *
 * @since next
 */
final readonly class SendArticle implements JobHandler
{
    /** How often it comes back for one article before it gives up. */
    private const int MOST_WAITS = 10;

    /**
     * Takes what sends, and the queue.
     *
     * @param  bool  $now  whether a person is waiting to hear, so a refusal fails the job
     *
     * @since next
     */
    public function __construct(private Sender $sender, private Jobs $jobs, private bool $now = false) {}

    /**
     * Sends the article in the payload.
     *
     * @since next
     */
    public function handle(JobContext $context): void
    {
        $payload = $context->payload();
        $itemId = (string) ($payload['itemId'] ?? '');
        $byHand = $this->now || ($payload['byHand'] ?? false) === true;
        $first = ($payload['first'] ?? false) === true;
        $waits = (int) ($payload['waits'] ?? 0);

        try {
            $outcome = $this->sender->send($itemId, $context->personId(), $byHand, $first);
        } catch (AppleBusy $busy) {
            if ($waits >= self::MOST_WAITS) {
                throw $busy;
            }

            $this->jobs->queue(
                'send-article',
                ['itemId' => $itemId, 'byHand' => $byHand, 'first' => $first, 'waits' => $waits + 1],
                options: new QueueOptions($busy->seconds, 'later:'.$itemId),
            );
            $context->summary($busy->getMessage());

            return;
        }

        if ($this->now && ! $outcome->done) {
            throw new RuntimeException($outcome->words);
        }

        $context->summary($outcome->words);
    }
}
