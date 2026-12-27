<?php

/**
 * Teme's cards that hold words: callouts, buttons, code, questions and steps.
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
use KraftySprouts\AppleNews\Format\LinkAddresses;

/**
 * Teme's cards that hold words.
 *
 * @since 0.1.0
 */
final readonly class Cards implements Converter
{
    /** A quiet background for each tone; Apple darkens them itself in dark mode. */
    private const array TONES = ['note' => '#eef3fb', 'tip' => '#edf7ee', 'warning' => '#fdf3e6'];

    /**
     * Takes what writes Apple's HTML and what finds a button's address.
     *
     * @since 0.1.0
     */
    public function __construct(private Html $html, private LinkAddresses $links) {}

    /**
     * The cards it takes.
     *
     * @since 0.1.0
     */
    public function types(): array
    {
        return ['callout', 'button', 'snippet', 'faq', 'steps'];
    }

    /**
     * One card's components.
     *
     * @since 0.1.0
     */
    public function convert(array $node, LeftOut $leftOut): array
    {
        $attrs = (array) ($node['attrs'] ?? []);

        return match ($node['type']) {
            'callout' => $this->callout($attrs),
            'button' => $this->button($attrs, $leftOut),
            'snippet' => $this->snippet($attrs),
            'faq' => $this->body($this->questions($attrs)),
            default => $this->body($this->steps($attrs)),
        };
    }

    /** @return list<array<string, mixed>> */
    private function body(string $html): array
    {
        return $html === '' ? [] : [Blocks::body($html)];
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function callout(array $attrs): array
    {
        $html = $this->html->prose($attrs['text'] ?? null);

        return $html === '' ? [] : [[
            'role' => 'container',
            'layout' => 'callout',
            'style' => ['backgroundColor' => self::TONES[$attrs['tone'] ?? 'note'] ?? self::TONES['note']],
            'components' => [['layout' => 'callout-text'] + Blocks::body($html)],
        ]];
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function button(array $attrs, LeftOut $leftOut): array
    {
        $itemId = $attrs['contentId'] ?? null;
        $address = is_string($itemId) && $itemId !== '' ? $this->links->item($itemId) : $this->links->of((string) ($attrs['url'] ?? ''));

        $label = trim((string) ($attrs['label'] ?? ''));

        if ($address !== null && Html::blank(Html::escape($label))) {
            return [];
        }

        if ($address === null) {
            $leftOut->add('button');

            return [];
        }

        return [['role' => 'link_button', 'text' => $label, 'URL' => $address, 'layout' => 'text']];
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function snippet(array $attrs): array
    {
        $caption = $this->html->caption($attrs['caption'] ?? null);

        return [
            ...$this->body($this->html->code((string) ($attrs['code'] ?? ''))),
            ...($caption === '' ? [] : [['role' => 'caption', 'text' => $caption, 'format' => 'html', 'textStyle' => 'caption', 'layout' => 'text']]),
        ];
    }

    /** @param  array<string, mixed>  $attrs */
    private function questions(array $attrs): string
    {
        $html = '';

        foreach ((array) ($attrs['items'] ?? []) as $item) {
            $question = Html::escape(trim((string) ($item['question'] ?? '')));
            $html .= $question === '' ? '' : "<p><strong>{$question}</strong></p>".$this->html->prose($item['answer'] ?? null);
        }

        return $html;
    }

    /** @param  array<string, mixed>  $attrs */
    private function steps(array $attrs): string
    {
        $html = $this->html->prose((string) ($attrs['summary'] ?? ''));

        foreach (['materials', 'tools'] as $list) {
            $things = array_filter((array) ($attrs[$list] ?? []), fn (mixed $thing): bool => is_string($thing) && trim($thing) !== '');
            $html .= Html::wrap('ul', implode('', array_map(fn (string $thing): string => '<li>'.Html::escape(trim($thing)).'</li>', $things)));
        }

        $steps = '';

        foreach ((array) ($attrs['steps'] ?? []) as $step) {
            $title = Html::escape(trim((string) ($step['title'] ?? '')));
            $body = is_string($step['body'] ?? null) ? Html::lines($step['body']) : $this->html->tight((array) ($step['body']['content'] ?? []));
            $steps .= $title === '' ? '' : "<li><strong>{$title}</strong>".($body === '' ? '' : '<br>'.$body).'</li>';
        }

        return $html.Html::wrap('ol', $steps);
    }
}
