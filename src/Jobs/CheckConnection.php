<?php

/**
 * Checks the channel and key, and brings the channel's sections.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Connection;
use KraftySprouts\AppleNews\Store\Sections;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Checks the channel and key, and brings the channel's sections for the rules.
 *
 * @since 0.1.0
 */
final readonly class CheckConnection implements JobHandler
{
    /**
     * Takes the settings and the way to Apple.
     *
     * @since 0.1.0
     */
    public function __construct(private Options $options, private Client $apple) {}

    /**
     * Asks Apple for the channel. What Apple refuses fails the job, with why.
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

        try {
            $name = $this->apple->channelName();
            $sections = $this->apple->sections();
        } catch (AppleRefused $refused) {
            $why = $refused->reason === 'NOT_FOUND' ? AppleRefused::because('NO_CHANNEL', $refused->status) : $refused;
            // Kept, so the banner stays until it works.
            Connection::refuse($why->getMessage());

            throw new RuntimeException($why->getMessage());
        }

        Sections::replace($sections);
        Connection::works();

        $context->summary(__('Connected to :channel, with :count sections.', ['channel' => $name, 'count' => count($sections)]));
    }
}
