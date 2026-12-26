<?php

/**
 * Queues every published article that was never sent.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Sending\Why;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use RuntimeException;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Queues every published article that was never sent, a page in each run,
 * so a site with many thousands never outruns a job's time.
 *
 * @since 0.1.0
 */
final readonly class SendExisting implements JobHandler
{
    private const int A_PAGE = 100;

    /**
     * Takes the settings, Teme's door to published articles, and the queue.
     *
     * @since 0.1.0
     */
    public function __construct(private Options $options, private ContentReader $content, private Jobs $jobs) {}

    /**
     * Queues one page, and the next run when there is more.
     *
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        // Counts as started: see SendArticle.
        $context->progress(0, 1);

        if (! $this->options->ready()) {
            throw new RuntimeException(__('Fill in the channel and its API key in the plugin’s settings first.'));
        }

        // A query with no type would mean every type.
        if ($this->options->types() === []) {
            throw new RuntimeException(__('Choose which content types to send first.'));
        }

        $payload = $context->payload();
        $page = $this->content->published(new ItemQuery(
            types: array_slice($this->options->types(), 0, 10),
            after: is_string($payload['after'] ?? null) ? $payload['after'] : null,
            limit: self::A_PAGE,
        ));
        $known = Articles::getMany(array_map(fn ($item): string => $item->id, $page->items));
        $queued = (int) ($payload['queued'] ?? 0);

        foreach ($page->items as $item) {
            $kept = $known[$item->id] ?? null;

            if ($kept === null || ($kept->appleId === null && ! $kept->removedByHand && $kept->state !== State::NotSure)) {
                $this->jobs->queue('send-article', ['itemId' => $item->id, 'why' => Why::Everything->value], options: new QueueOptions(uniqueKey: 'item:'.$item->id));
                $queued++;
            }
        }

        if ($page->next !== null) {
            $this->jobs->queue('send-existing', ['after' => $page->next, 'queued' => $queued]);
        }

        $context->summary(__(':count articles are waiting to be sent.', ['count' => $queued]));
    }
}
