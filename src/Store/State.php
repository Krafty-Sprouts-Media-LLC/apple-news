<?php

/**
 * Where an article stands on Apple News.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

/**
 * Where an article stands on Apple News, as the plugin last knew it.
 *
 * @since next
 */
enum State: string
{
    /** Never sent. @since next */
    case NotSent = 'not-sent';

    /** Taken off, here or at Apple; not sent again by itself. @since next */
    case Removed = 'removed';

    /** Apple has it and hasn't finished. @since next */
    case Processing = 'processing';

    /** Apple says it is live. @since next */
    case Live = 'live';

    /** Still there, but a rule, category or type now says never. @since next */
    case NotUpdated = 'not-updated';

    /** Apple or the plugin refused it. @since next */
    case Refused = 'refused';

    /** A create got no answer, so it may have arrived. @since next */
    case NotSure = 'not-sure';

    /** It should be gone, and isn't yet. @since next */
    case StillThere = 'still-there';

    /** Apple took it down. @since next */
    case TakenDown = 'taken-down';
}
