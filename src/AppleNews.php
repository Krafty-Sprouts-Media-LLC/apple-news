<?php

/**
 * Publishes a site's articles to its Apple News channel, keeps them up to
 * date, and takes them down.
 *
 * @package krafty-sprouts/apple-news
 * @since   next
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * The plugin itself: what it hears, the work it queues and the screens it adds.
 *
 * @since next
 */
final readonly class AppleNews implements Plugin
{
    /**
     * Subscribes to what happens to the site's articles.
     *
     * @since next
     */
    public function register(Hooks $hooks): void {}
}
