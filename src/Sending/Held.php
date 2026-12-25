<?php

/**
 * Another job has the article.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use RuntimeException;

/**
 * Another job is sending or removing the article. The job that meets it
 * fails, and Teme tries it again after its usual wait.
 *
 * @since next
 */
final class Held extends RuntimeException
{
    /**
     * Says so.
     *
     * @since next
     */
    public function __construct()
    {
        parent::__construct(__('Another job is working on this article. It will be tried again.'));
    }
}
