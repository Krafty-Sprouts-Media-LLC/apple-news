<?php

/**
 * Apple asked to wait.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

use RuntimeException;

/**
 * Apple has had too many requests and says when to come back.
 *
 * @since 0.1.0
 */
final class AppleBusy extends RuntimeException
{
    /**
     * Holds how long to wait.
     *
     * @param  int  $seconds  1 to 86,400, the longest a job can be put off
     *
     * @since 0.1.0
     */
    public function __construct(public readonly int $seconds)
    {
        parent::__construct(__('Apple News is busy. Try again in a few minutes.'));
    }
}
