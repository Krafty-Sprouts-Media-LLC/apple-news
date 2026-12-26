<?php

/**
 * How the site's articles look on Apple News.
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
 * How the site's articles look on Apple News, from the plugin's settings.
 * Dark mode is left to Apple, which works out darker colors by itself.
 *
 * @since 0.1.0
 */
final readonly class Look
{
    private function __construct(
        private ?string $bodyFont,
        private ?string $headingFont,
        private int $size,
        private string $text,
        private string $heading,
        private string $link,
        private string $background,
        /** Whether the date shows. @since 0.1.0 */
        public bool $date,
        /** Whether the excerpt shows. @since 0.1.0 */
        public bool $excerpt,
        /** Whether the featured image shows. @since 0.1.0 */
        public bool $image,
        /** The words added at the end, or ''. @since 0.1.0 */
        public string $ending,
    ) {}

    /**
     * The look these settings describe; one that is missing takes its default.
     *
     * @param  array<string, mixed>  $settings
     *
     * @since 0.1.0
     */
    public static function from(array $settings): self
    {
        $font = fn (string $key): ?string => in_array($settings[$key] ?? 'system', ['system', ''], true) ? null : (string) $settings[$key];
        $color = fn (string $key, string $default): string => preg_match('/^#[0-9a-f]{6}$/i', (string) ($settings[$key] ?? '')) === 1 ? (string) $settings[$key] : $default;

        return new self(
            $font('body_font'),
            $font('heading_font'),
            max(12, min(30, (int) ($settings['body_size'] ?? 18))),
            $color('text_color', '#1c1c1e'),
            $color('heading_color', '#000000'),
            $color('link_color', '#0a60c2'),
            $color('background_color', '#ffffff'),
            (bool) ($settings['show_date'] ?? true),
            (bool) ($settings['show_excerpt'] ?? true),
            (bool) ($settings['show_image'] ?? true),
            trim((string) ($settings['ending'] ?? '')),
        );
    }

    /**
     * What every document says about its look.
     *
     * @return array<string, mixed>
     *
     * @since 0.1.0
     */
    public function document(): array
    {
        $between = ['top' => 10, 'bottom' => 10];

        return [
            'layout' => ['columns' => 7, 'width' => 1024, 'margin' => 60, 'gutter' => 20],
            'documentStyle' => ['backgroundColor' => $this->background],
            'componentLayouts' => [
                'text' => ['margin' => $between],
                'media' => ['margin' => $between],
                'header' => ['ignoreDocumentMargin' => true, 'margin' => ['bottom' => 15]],
                'callout' => ['margin' => $between],
                'callout-text' => ['margin' => ['top' => 15, 'bottom' => 15], 'contentInset' => true],
            ],
            'componentTextStyles' => [
                'default' => $this->style($this->bodyFont, 1.0, $this->text),
                'title' => $this->style($this->headingFont, 1.9, $this->heading),
                'intro' => $this->style($this->bodyFont, 1.2, $this->text),
                'byline' => $this->style($this->bodyFont, 0.8, $this->text),
                'body' => $this->style($this->bodyFont, 1.0, $this->text) + ['linkStyle' => ['textColor' => $this->link]],
                'quote' => $this->style($this->bodyFont, 1.2, $this->text) + ['linkStyle' => ['textColor' => $this->link]],
                'caption' => $this->style($this->bodyFont, 0.8, $this->text) + ['linkStyle' => ['textColor' => $this->link]],
                'heading1' => $this->style($this->headingFont, 1.6, $this->heading),
                'heading2' => $this->style($this->headingFont, 1.4, $this->heading),
                'heading3' => $this->style($this->headingFont, 1.2, $this->heading),
                'heading4' => $this->style($this->headingFont, 1.1, $this->heading),
                'heading5' => $this->style($this->headingFont, 1.0, $this->heading),
                'heading6' => $this->style($this->headingFont, 1.0, $this->heading),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function style(?string $font, float $scale, string $color): array
    {
        $size = (int) round($this->size * $scale);

        return ($font === null ? [] : ['fontName' => $font]) + ['fontSize' => $size, 'lineHeight' => (int) round($size * 1.4), 'textColor' => $color];
    }
}
