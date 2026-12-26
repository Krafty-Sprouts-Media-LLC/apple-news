<?php

/**
 * Turns a link as Teme stores it into an address a reader on Apple News can
 * follow.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Site\SiteInfo;

/**
 * Turns a link as Teme stores it into an address a reader on Apple News can
 * follow, or null when there is none.
 *
 * @since 0.1.0
 */
final readonly class LinkAddresses
{
    /**
     * Takes Teme's door to published items' cards, and the site's address.
     *
     * @since 0.1.0
     */
    public function __construct(private ItemCardReader $cards, private SiteInfo $site) {}

    /**
     * The address of a link's target. Only http, https and mailto pass, so a
     * script can't; a link to an article is followed only while it is public.
     *
     * @since 0.1.0
     */
    public function of(string $href): ?string
    {
        if (preg_match('~^(?:https?://|mailto:)[^\s"<>]+$~i', $href) === 1) {
            return $href;
        }

        // A path on this site; two slashes would name another one.
        if (preg_match('~^/(?!/)[^\s"<>\\\\]*$~D', $href) === 1) {
            return $this->site->address().$href;
        }

        if (preg_match('~^teme:content/([0-9a-z]{26})(#\S+)?$~D', $href, $link) === 1) {
            $address = $this->item($link[1]);

            return $address === null ? null : $address.($link[2] ?? '');
        }

        // Teme gap: temecms/teme#1771
        // teme:term, teme:user and teme:media links end here. When Teme gives one address for any
        // stored link, ask it for all of them, items included, and drop item() below.
        return null;
    }

    /**
     * An article's address, or null while readers can't open it.
     *
     * @since 0.1.0
     */
    public function item(string $itemId): ?string
    {
        try {
            return $this->cards->card($itemId)->item->url;
        } catch (ReadRefused) {
            return null;
        }
    }
}
