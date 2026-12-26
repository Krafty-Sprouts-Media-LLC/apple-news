<?php

/**
 * Says where an article stands, in words and a tone.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Admin;

use KraftySprouts\AppleNews\Store\Article;
use KraftySprouts\AppleNews\Store\State;

/**
 * Says where an article stands, in the same words on every screen.
 *
 * @since 0.1.0
 */
final class Standing
{
    /** What each state's pill looks like: one of Teme's tones. */
    private const array TONES = ['live' => 'ok', 'processing' => 'info', 'refused' => 'danger', 'not-sure' => 'warn', 'still-there' => 'warn', 'not-updated' => 'warn', 'taken-down' => 'danger'];

    /**
     * A word or two, for a pill in a list.
     *
     * @since 0.1.0
     */
    public static function short(State $state): string
    {
        return match ($state) {
            State::NotSent => __('Never sent'),
            State::Removed => __('Removed'),
            State::Processing => __('Processing'),
            State::Live => __('Live'),
            State::NotUpdated => __('Live, not updated'),
            State::Refused => __('Not sent'),
            State::NotSure => __('Not sure'),
            State::StillThere => __('Still on Apple News'),
            State::TakenDown => __('Taken down by Apple'),
        };
    }

    /**
     * A sentence, for the editor.
     *
     * @since 0.1.0
     */
    public static function sentence(?Article $article): string
    {
        return match ($article?->state) {
            null, State::NotSent => __('Not on Apple News.'),
            State::Removed => __('Removed from Apple News.'),
            State::Processing => __('Apple News has it and is preparing it.'),
            State::Live => __('Live on Apple News.'),
            State::NotUpdated => __('On Apple News, but no longer updated.'),
            State::Refused => $article->appleId === null
                ? __('It couldn’t be sent.')
                : __('The last update couldn’t be sent. An earlier version is on Apple News.'),
            State::NotSure => __('It may be on Apple News.'),
            State::StillThere => __('Still on Apple News, though it should be gone.'),
            State::TakenDown => __('Apple took it down.'),
        };
    }

    /**
     * The state's tone: ok, neutral, info, warn or danger.
     *
     * @since 0.1.0
     */
    public static function tone(?State $state): string
    {
        return self::TONES[$state->value ?? ''] ?? 'neutral';
    }
}
