<?php

/**
 * The panel in the editor: where the open article stands on Apple News.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Admin;

use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Article;
use KraftySprouts\AppleNews\Store\Articles;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelRow;
use Teme\Contracts\Editor\PanelView;

/**
 * The panel in the editor. It reads only what the plugin already keeps: Teme
 * asks it every few seconds while a job runs, and it must never ask Apple.
 *
 * @since 0.1.0
 */
final readonly class Panel implements EditorPanel
{
    // Teme gap: temecms/teme#1768
    // The manifest can name only types the site surely has, so the panel is on posts and pages. When
    // it can follow the Content types setting, point editorPanels and columns there.

    /**
     * Takes the settings, to say when the plugin isn't set up.
     *
     * @since 0.1.0
     */
    public function __construct(private Options $options) {}

    /**
     * Where the article stands, and why.
     *
     * @since 0.1.0
     */
    public function view(EditorPanelContext $context): PanelView
    {
        $article = Articles::get($context->itemId);

        if (! $this->options->ready()) {
            return new PanelView(__('Your channel isn’t connected yet. An administrator can do that in the plugin’s settings.'), 'warn');
        }

        return new PanelView(Standing::sentence($article), Standing::tone($article?->state), rows: $article === null ? [] : self::rows($article));
    }

    /**
     * The panel makes no suggestions, so there is nothing to hear.
     *
     * @since 0.1.0
     */
    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void {}

    /** @return list<PanelRow> */
    private static function rows(Article $article): array
    {
        $rows = [];

        // A row holds 120 characters, and a reason may be longer.
        foreach (self::pieces((string) $article->reason) as $number => $piece) {
            $rows[] = new PanelRow($number === 0 ? __('Why') : __('Why, continued'), $piece);
        }

        if ($article->leftOut !== []) {
            $rows[] = new PanelRow(__('Left out'), self::cut(implode(', ', $article->leftOut)));
        }

        if ($article->address !== null) {
            $rows[] = new PanelRow(__('Address'), self::cut($article->address));
        }

        if ($article->sentAt !== null) {
            $rows[] = new PanelRow(__('Last sent'), $article->sentAt);
        }

        return $rows;
    }

    /** @return list<string> */
    private static function pieces(string $text): array
    {
        return $text === '' ? [] : array_slice(explode("\n", wordwrap($text, PanelRow::MOST_VALUE, "\n", true)), 0, 5);
    }

    private static function cut(string $text): string
    {
        return mb_strlen($text) > PanelRow::MOST_VALUE ? mb_substr($text, 0, PanelRow::MOST_VALUE - 1).'…' : $text;
    }
}
