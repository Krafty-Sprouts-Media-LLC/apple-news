<?php

/**
 * Apple, or the plugin on its behalf, said no.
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
 * Apple said no, and asking the same again would get the same answer. The
 * message is a sentence for the person who reads it; it never holds a key.
 *
 * @since 0.1.0
 */
final class AppleRefused extends RuntimeException
{
    /** The refusals that are about the key or the clock, not one article. */
    private const array ABOUT_THE_KEY = ['BAD_SECRET', 'UNAUTHORIZED', 'WRONG_SIGNATURE', 'INVALID_SIGNATURE', 'FORBIDDEN', 'DATE_NOT_RECENT', 'HOST'];

    private function __construct(public readonly string $reason, string $sentence, public readonly int $status)
    {
        parent::__construct($sentence);
    }

    /**
     * The refusal Apple's code stands for, with a sentence that says what to do.
     *
     * @since 0.1.0
     */
    public static function because(string $code, int $status): self
    {
        return new self($code, match ($code) {
            'BAD_SECRET' => __('That API key secret isn’t right. Copy it again from News Publisher, or make a new key.'),
            'UNAUTHORIZED', 'WRONG_SIGNATURE', 'INVALID_SIGNATURE' => __('Apple News didn’t accept the API key. Check the key ID and its secret.'),
            'FORBIDDEN' => __('This API key may not use that channel. Check the channel ID.'),
            'DATE_NOT_RECENT' => __('This server’s clock is more than five minutes wrong, so Apple News refuses its requests.'),
            'HOST' => __('This plugin may not reach Apple News yet. Review its access on the Plugins page.'),
            'NO_CHANNEL' => __('Apple News has no channel with that ID. Check the channel ID.'),
            'NOT_FOUND' => __('Apple News doesn’t have it any more.'),
            'WRONG_REVISION' => __('The article was changed at Apple News at the same time. Send it again.'),
            'DUPLICATE_ARTICLE_FOUND' => __('Apple News already has an article like this one: the same title, address or picture.'),
            'TITLE_TOO_LONG' => __('The title is too long for Apple News, which takes 200 characters.'),
            'ONLY_PREVIEW_ALLOWED' => __('Apple hasn’t approved this channel yet, so it takes only previews. Tick Preview only on the article.'),
            'TOO_MANY_PREVIEW_ARTICLES' => __('The channel has too many preview articles. Delete some in News Publisher.'),
            'CANNOT_DELETE' => __('Teme can’t remove articles from Apple News yet. Delete it in News Publisher.'),
            default => __('Apple News refused it: :code.', ['code' => $code]),
        }, $status);
    }

    /**
     * Whether the key, the clock or the channel is wrong, so every article would be refused.
     *
     * @since 0.1.0
     */
    public function aboutTheKey(): bool
    {
        return in_array($this->reason, self::ABOUT_THE_KEY, true);
    }
}
