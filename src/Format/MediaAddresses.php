<?php

/**
 * Where the pictures and files inside an article can be fetched.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * Where the pictures and files inside an article can be fetched. Apple
 * fetches them itself, so they need a public address.
 *
 * @since next
 */
interface MediaAddresses
{
    /**
     * A picture's address and alt text, or null when it has none to give.
     *
     * @return array{address: string, alt: string|null}|null
     *
     * @since next
     */
    public function image(string $mediaId): ?array;

    /**
     * An audio or video file's address, or null when it has none to give.
     *
     * @since next
     */
    public function file(string $mediaId): ?string;
}
