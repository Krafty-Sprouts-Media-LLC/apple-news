<?php

/**
 * Answers no address for any file, until Teme gives them.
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
 * Knows no address, so pictures, audio and video inside an article are left
 * out and listed.
 *
 * @since next
 */
final readonly class MediaNotYet implements MediaAddresses
{
    // Teme gap: temecms/teme#1763
    // An article's blocks hold only media IDs, and no contract turns one into an address. When one
    // does, replace this class with one that asks it, and give AppleNews that one instead.

    /**
     * Always null.
     *
     * @since next
     */
    public function image(string $mediaId): null
    {
        return null;
    }

    /**
     * Always null.
     *
     * @since next
     */
    public function file(string $mediaId): null
    {
        return null;
    }
}
