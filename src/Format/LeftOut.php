<?php

/**
 * Counts what couldn't be sent, for the person to read.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * Counts what couldn't be sent while one article is built, and says it in words.
 *
 * @since 0.1.0
 */
final class LeftOut
{
    /** @var array<string, int> */
    private array $counts = [];

    /**
     * Notes one thing left out: picture, audio, video, html, button, imported, or a card's own name.
     *
     * @since 0.1.0
     */
    public function add(string $kind): void
    {
        $this->counts[$kind] = ($this->counts[$kind] ?? 0) + 1;
    }

    /**
     * What was left out, one phrase for each kind, such as "3 pictures".
     *
     * @return list<string>
     *
     * @since 0.1.0
     */
    public function words(): array
    {
        $words = [];

        foreach ($this->counts as $kind => $count) {
            $one = $count === 1;
            $words[] = match ((string) $kind) {
                'picture' => $one ? __('1 picture') : __(':count pictures', ['count' => $count]),
                'audio' => $one ? __('1 audio file') : __(':count audio files', ['count' => $count]),
                'video' => $one ? __('1 video') : __(':count videos', ['count' => $count]),
                'html' => $one ? __('1 piece of custom HTML') : __(':count pieces of custom HTML', ['count' => $count]),
                'button' => $one ? __('1 button') : __(':count buttons', ['count' => $count]),
                'imported' => $one ? __('1 imported block') : __(':count imported blocks', ['count' => $count]),
                default => $one ? __('1 card (:kind)', ['kind' => $kind]) : __(':count cards (:kind)', ['count' => $count, 'kind' => $kind]),
            };
        }

        return $words;
    }
}
