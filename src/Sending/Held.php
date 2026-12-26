<?php

/**
 * Another job has the article.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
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
 * @since 0.1.0
 */
final class Held extends RuntimeException
{
    /**
     * Says so.
     *
     * @since 0.1.0
     */
    public function __construct()
    {
        parent::__construct(__('Another job is working on this article. Try again in a minute.'));
    }
}
