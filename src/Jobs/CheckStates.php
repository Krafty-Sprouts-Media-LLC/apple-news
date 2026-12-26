<?php

/**
 * Asks Apple about articles it hadn't finished with.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Jobs;

use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Sending\Checker;
use KraftySprouts\AppleNews\Store\Articles;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Asks Apple about articles it hadn't finished with, a few each time. After
 * a day it stops asking; a person can still check one from the editor.
 *
 * @since 0.1.0
 */
final readonly class CheckStates implements JobHandler
{
    /** Few enough for one run's 75 seconds, even when Apple is slow. */
    private const int A_RUN = 6;

    /**
     * Takes the settings and what asks about one article.
     *
     * @since 0.1.0
     */
    public function __construct(private Options $options, private Checker $checker) {}

    /**
     * Asks about the ones that have waited longest.
     *
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        if (! $this->options->ready()) {
            return;
        }

        foreach (Articles::processing(self::A_RUN) as $article) {
            try {
                $this->checker->check($article->itemId);
            } catch (AppleBusy|AppleAway) {
                // The next run asks again.
                return;
            } catch (AppleRefused $refused) {
                if ($refused->aboutTheKey()) {
                    return;
                }

                // To the back of the line, so it doesn't keep the others waiting.
                Articles::change($article->itemId, []);
            }
        }
    }
}
