<?php

/**
 * Checks the channel and key, and brings the channel's sections.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\Sections;
use RuntimeException;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Checks the channel and key, and brings the channel's sections for the rules.
 *
 * @since next
 */
final readonly class CheckConnection implements JobHandler
{
    /**
     * Takes the settings and the way to Apple.
     *
     * @since next
     */
    public function __construct(private Options $options, private Client $apple) {}

    /**
     * Asks Apple for the channel. What Apple refuses fails the job, with why.
     *
     * @since next
     */
    public function handle(JobContext $context): void
    {
        if (! $this->options->ready()) {
            throw new RuntimeException(__('Fill in the channel and its API key in the plugin’s settings first.'));
        }

        $name = $this->apple->channelName();
        $sections = $this->apple->sections();
        Sections::replace($sections);
        Articles::clearKeyRefused();

        $context->summary(__('Connected to :channel, with :count sections.', ['channel' => $name, 'count' => count($sections)]));
    }
}
