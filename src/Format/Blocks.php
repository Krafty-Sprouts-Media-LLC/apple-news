<?php

/**
 * Turns an article's blocks into Apple News components, in order.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

use KraftySprouts\AppleNews\Format\Convert\Cards;
use KraftySprouts\AppleNews\Format\Convert\Embeds;
use KraftySprouts\AppleNews\Format\Convert\Media;
use KraftySprouts\AppleNews\Format\Convert\Words;

/**
 * Turns an article's blocks into Apple News components, in order.
 *
 * @since 0.1.0
 */
final readonly class Blocks
{
    /** @var array<string, Converter> by block type */
    private array $converters;

    /**
     * Takes what finds the addresses of links and of media.
     *
     * @since 0.1.0
     */
    public function __construct(LinkAddresses $links, MediaAddresses $media)
    {
        $html = new Html($links);
        $converters = [];

        foreach ([new Words($html), new Cards($html, $links), new Media($html, $media), new Embeds] as $converter) {
            foreach ($converter->types() as $type) {
                $converters[$type] = $converter;
            }
        }

        $this->converters = $converters;
    }

    /**
     * A body component holding this HTML.
     *
     * @return array<string, mixed>
     *
     * @since 0.1.0
     */
    public static function body(string $html): array
    {
        return ['role' => 'body', 'text' => $html, 'format' => 'html', 'textStyle' => 'body', 'layout' => 'text'];
    }

    /**
     * The components these blocks become.
     *
     * @param  array<array-key, mixed>  $blocks
     *
     * @return list<array<string, mixed>>
     *
     * @since 0.1.0
     */
    public function components(array $blocks, LeftOut $leftOut): array
    {
        $components = [];

        foreach ($blocks as $node) {
            if (! is_array($node) || ! is_string($node['type'] ?? null)) {
                continue;
            }

            $converter = $this->converters[$node['type']] ?? null;

            if ($converter === null) {
                $leftOut->add($this->nameOf($node));

                continue;
            }

            foreach ($converter->convert($node, $leftOut) as $component) {
                $last = array_key_last($components);

                // Neighbouring text reads better, and selects better, as one component.
                if ($last !== null && $component['role'] === 'body' && $components[$last]['role'] === 'body') {
                    $components[$last]['text'] .= $component['text'];
                } else {
                    $components[] = $component;
                }
            }
        }

        return $components;
    }

    /** @param  array<string, mixed>  $node */
    private function nameOf(array $node): string
    {
        return match ($node['type']) {
            'site-code' => 'html',
            'imported', 'imported-block' => 'imported',
            // A plugin's card says which: seo:score.
            'plugin-card', 'theme-card' => (string) ($node['attrs']['card'] ?? $node['type']),
            default => $node['type'],
        };
    }
}
