<?php

/**
 * Tells people what they need to put right.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Articles;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;

/**
 * Tells people what they need to put right, and doesn't repeat itself.
 *
 * @since next
 */
final readonly class Trouble
{
    /**
     * Takes Teme's door to notices.
     *
     * @since next
     */
    public function __construct(private Notices $notices) {}

    /**
     * The key was refused: says so once, until a request works again.
     *
     * @since next
     */
    public function key(string $itemId, AppleRefused $refused): void
    {
        $known = Articles::keyRefused();
        Articles::change($itemId, ['key_refused' => true]);

        if (! $known) {
            $this->notices->sendToAudience('wrong_key', new NoticeMessage(
                __('Apple News refused your API key'),
                [$refused->getMessage(), __('No article can be sent until this is put right in the plugin’s settings.')],
                __('Open the settings'),
                'settings.show',
                ['group' => Options::GROUP],
            ));
        }
    }

    /**
     * An article can't be taken down, so someone must do it in News Publisher.
     *
     * @since next
     */
    public function stillThere(string $title, string $why): void
    {
        $this->notices->sendToAudience('still_there', new NoticeMessage(
            __('An article is still on Apple News'),
            [__('“:title” was taken down here, but not from Apple News.', ['title' => mb_substr($title, 0, 200)]), $why],
            __('See your articles'),
            'plugins.area.show',
            ['code' => 'apple-news'],
        ));
    }
}
