<?php

/**
 * The blocks people write in: paragraphs, lists, headings, quotes, tables,
 * code and dividers.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format\Convert;

use KraftySprouts\AppleNews\Format\Blocks;
use KraftySprouts\AppleNews\Format\Converter;
use KraftySprouts\AppleNews\Format\Html;
use KraftySprouts\AppleNews\Format\LeftOut;

/**
 * The blocks people write in.
 *
 * @since 0.1.0
 */
final readonly class Words implements Converter
{
    /**
     * Takes what writes Apple's HTML.
     *
     * @since 0.1.0
     */
    public function __construct(private Html $html) {}

    /**
     * Teme's own text blocks.
     *
     * @since 0.1.0
     */
    public function types(): array
    {
        return ['paragraph', 'bulletList', 'orderedList', 'taskList', 'codeBlock', 'heading', 'blockquote', 'table', 'horizontalRule'];
    }

    /**
     * One text block's component.
     *
     * @since 0.1.0
     */
    public function convert(array $node, LeftOut $leftOut): array
    {
        $content = (array) ($node['content'] ?? []);

        return match ($node['type']) {
            'heading' => $this->heading(max(1, min(6, (int) ($node['attrs']['level'] ?? 2))), $this->html->inline($content)),
            'blockquote' => $this->only('quote', $this->html->flow($content)),
            'table' => $this->table($content),
            'horizontalRule' => [['role' => 'divider', 'layout' => 'text', 'stroke' => ['width' => 1, 'color' => '#c7c7cc']]],
            default => ($html = $this->html->flow([$node])) === '' ? [] : [Blocks::body($html)],
        };
    }

    /** @return list<array<string, mixed>> */
    private function heading(int $level, string $html): array
    {
        return Html::blank($html) ? [] : [['role' => 'heading'.$level, 'text' => $html, 'format' => 'html', 'textStyle' => 'heading'.$level, 'layout' => 'text']];
    }

    /** @return list<array<string, mixed>> */
    private function only(string $role, string $html): array
    {
        return Html::blank($html) ? [] : [['role' => $role, 'text' => $html, 'format' => 'html', 'textStyle' => $role, 'layout' => 'text']];
    }

    /**
     * @param  array<array-key, mixed>  $rows
     *
     * @return list<array<string, mixed>>
     */
    private function table(array $rows): array
    {
        $html = '';

        foreach ($rows as $row) {
            $cells = '';

            foreach ((array) ($row['content'] ?? []) as $cell) {
                $tag = ($cell['type'] ?? null) === 'tableHeader' ? 'th' : 'td';
                $spans = '';

                foreach (['colspan', 'rowspan'] as $span) {
                    $over = (int) ($cell['attrs'][$span] ?? 1);
                    $spans .= $over > 1 ? " {$span}=\"{$over}\"" : '';
                }

                // An empty cell still holds its place.
                $cells .= "<{$tag}{$spans}>".$this->html->tight((array) ($cell['content'] ?? []))."</{$tag}>";
            }

            // A row with nothing in it still holds its place under a cell that spans it.
            $html .= $cells === '' ? '' : "<tr>{$cells}</tr>";
        }

        return $html === '' ? [] : [['role' => 'htmltable', 'html' => Html::wrap('table', $html), 'layout' => 'text']];
    }
}
