<?php

/**
 * Apple asked to wait.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

use RuntimeException;

/**
 * Apple has had too many requests and says when to come back.
 *
 * @since next
 */
final class AppleBusy extends RuntimeException
{
    /**
     * Holds how long to wait.
     *
     * @param  int  $seconds  1 to 86,400, the longest a job can be put off
     *
     * @since next
     */
    public function __construct(public readonly int $seconds)
    {
        parent::__construct(__('Apple News is busy. Try again in a few minutes.'));
    }
}
