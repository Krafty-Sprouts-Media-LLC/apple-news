<?php

/**
 * Sends the articles a person ticked in a content list.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Sending\Why;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Sends the articles a person ticked in a content list, one job for each.
 *
 * @since 0.1.0
 */
final readonly class SendChosen implements JobHandler
{
    /**
     * Takes the queue.
     *
     * @since 0.1.0
     */
    public function __construct(private Jobs $jobs) {}

    /**
     * Queues each article, once the person's permission is checked.
     *
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        // Counts as started: see SendArticle.
        $context->progress(0, 1);

        // Teme gap: temecms/teme#1767
        // A list action can't name a permission, so everyone who may edit sees the button. When it
        // can, put "permission": "publish" on it in the manifest; this check may stay.
        if (! in_array('publish', $context->permissions(), true)) {
            throw new RuntimeException(__('You don’t have permission to publish to Apple News.'));
        }

        $items = array_filter((array) ($context->payload()['items'] ?? []), is_string(...));

        foreach ($items as $itemId) {
            $this->jobs->queue('send-article', ['itemId' => $itemId, 'why' => Why::Hand->value], options: new QueueOptions(uniqueKey: 'hand:'.$itemId));
        }

        $context->summary(__(':count articles are waiting to be sent.', ['count' => count($items)]));
    }
}
