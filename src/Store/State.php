<?php

/**
 * Where an article stands on Apple News.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

/**
 * Where an article stands on Apple News, as the plugin last knew it.
 *
 * @since 0.1.0
 */
enum State: string
{
    /** Never sent. @since 0.1.0 */
    case NotSent = 'not-sent';

    /** Taken off, here or at Apple; not sent again by itself. @since 0.1.0 */
    case Removed = 'removed';

    /** Apple has it and hasn't finished. @since 0.1.0 */
    case Processing = 'processing';

    /** Apple says it is live. @since 0.1.0 */
    case Live = 'live';

    /** Still there, but a rule, category or type now says never. @since 0.1.0 */
    case NotUpdated = 'not-updated';

    /** Apple or the plugin refused it. @since 0.1.0 */
    case Refused = 'refused';

    /** A create got no answer, so it may have arrived. @since 0.1.0 */
    case NotSure = 'not-sure';

    /** It should be gone, and isn't yet. @since 0.1.0 */
    case StillThere = 'still-there';

    /** Apple took it down. @since 0.1.0 */
    case TakenDown = 'taken-down';
}
