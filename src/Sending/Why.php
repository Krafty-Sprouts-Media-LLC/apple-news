<?php

/**
 * Why an article is being sent, which decides what may stop it.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

/**
 * Why an article is being sent. What happens by itself is held to more than
 * what a person asks for.
 *
 * @since 0.1.0
 */
enum Why: string
{
    /** It was just published for the first time. @since 0.1.0 */
    case First = 'first';

    /** It was published again, or can be read again. @since 0.1.0 */
    case Changed = 'changed';

    /** Its categories or tags changed, maybe only in a draft. @since 0.1.0 */
    case Filed = 'filed';

    /** Someone asked for every article that was never sent. @since 0.1.0 */
    case Everything = 'everything';

    /** A person asked for this one. @since 0.1.0 */
    case Hand = 'hand';

    /** A person asked, knowing Apple may have a copy already. @since 0.1.0 */
    case Again = 'again';

    /**
     * Whether a person asked for this very article.
     *
     * @since 0.1.0
     */
    public function byHand(): bool
    {
        return $this === self::Hand || $this === self::Again;
    }
}
