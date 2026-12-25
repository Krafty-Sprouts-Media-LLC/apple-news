<?php

/**
 * The one thing taking an article down needs from Apple.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

/**
 * Removes an article from Apple News.
 *
 * @since next
 */
interface RemovesArticles
{
    /**
     * Removes the article for good. An article that is already gone counts as removed.
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since next
     */
    public function delete(string $appleId): void;
}
