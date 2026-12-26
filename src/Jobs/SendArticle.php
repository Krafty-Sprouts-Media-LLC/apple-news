<?php

/**
 * Sends one article, by itself or because a person asked.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Sending\Sender;
use KraftySprouts\AppleNews\Sending\Why;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Sends one article. When Apple asks to wait, it comes back when Apple said.
 *
 * @since 0.1.0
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
     * @since 0.1.0
     */
    public function __construct(private Sender $sender, private Jobs $jobs, private bool $now = false) {}

    /**
     * Sends the article in the payload.
     *
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        // Teme gap: temecms/teme#1775
        // Until a job reports progress Teme counts it as waiting, and drops a new one with its key: a
        // change made while this runs would never be sent. Once Teme marks a run as started itself,
        // this line and the same one in the other jobs can go.
        $context->progress(0, 1);

        $payload = $context->payload();
        $itemId = (string) ($payload['itemId'] ?? '');
        $why = match (true) {
            // The box in the panel, ticked by someone who has looked in News Publisher.
            $this->now && filter_var($payload['values']['again'] ?? false, FILTER_VALIDATE_BOOLEAN) => Why::Again,
            $this->now => Why::Hand,
            default => Why::tryFrom((string) ($payload['why'] ?? '')) ?? Why::Changed,
        };
        $waits = (int) ($payload['waits'] ?? 0);

        try {
            $outcome = $this->sender->send($itemId, $context->personId(), $why);
        } catch (AppleBusy $busy) {
            if ($waits >= self::MOST_WAITS) {
                throw $busy;
            }

            $this->jobs->queue(
                'send-article',
                ['itemId' => $itemId, 'why' => $why->value, 'waits' => $waits + 1],
                options: new QueueOptions($busy->seconds, 'later:'.$itemId),
            );
            $context->summary(__('Apple News is busy, so it will be sent later.'));

            return;
        }

        if ($this->now && ! $outcome->done) {
            throw new RuntimeException($outcome->words);
        }

        $context->summary($outcome->words);
    }
}
