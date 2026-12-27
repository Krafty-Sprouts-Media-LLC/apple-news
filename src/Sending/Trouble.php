<?php

/**
 * Tells people what they need to put right.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Connection;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;

/**
 * Tells people what they need to put right. Callers keep what happened
 * first, so a notice that fails can't lose it.
 *
 * @since 0.1.0
 */
final readonly class Trouble
{
    /**
     * Takes Teme's door to notices.
     *
     * @since 0.1.0
     */
    public function __construct(private Notices $notices) {}

    /**
     * The key was refused: says so once, until a request works again.
     *
     * @since 0.1.0
     */
    public function key(AppleRefused $refused): void
    {
        if (Connection::refuse($refused->getMessage())) {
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
     * An article should be gone and isn't, so someone must delete it in News Publisher.
     *
     * @since 0.1.0
     */
    public function stillThere(string $title, string $why): void
    {
        $this->tell(__('An article is still on Apple News'), __('“:title” should be gone from Apple News, but it is still there.', ['title' => self::short($title)]), $why);
    }

    /**
     * An article was taken down here, and whether Apple has it isn't known.
     *
     * @since 0.1.0
     */
    public function mayBeThere(string $title, string $why): void
    {
        $this->tell(__('An article may still be on Apple News'), __('“:title” was taken down here.', ['title' => self::short($title)]), $why);
    }

    /**
     * An article someone published didn't go, so whoever published it can put it right.
     *
     * @since 0.1.1
     */
    public function notSent(string $itemId, string $title, string $why): void
    {
        // This kind goes to the person the work acts for, and to no one else.
        $this->notices->sendToAudience('not_sent', new NoticeMessage(
            __('An article couldn’t be sent to Apple News'),
            [__('“:title” is published on your site.', ['title' => self::short($title)]), $why],
            __('Open the article'),
            'content.edit',
            ['content' => $itemId],
        ));
    }

    private function tell(string $subject, string $what, string $why): void
    {
        $this->notices->sendToAudience('still_there', new NoticeMessage(
            $subject,
            [$what, $why],
            __('See your articles'),
            'plugins.area.show',
            ['code' => 'apple-news'],
        ));
    }

    private static function short(string $title): string
    {
        return mb_substr($title, 0, 200);
    }
}
