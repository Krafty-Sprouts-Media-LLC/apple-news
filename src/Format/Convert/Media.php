<?php

/**
 * Pictures, galleries, audio and video.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format\Convert;

use KraftySprouts\AppleNews\Format\Converter;
use KraftySprouts\AppleNews\Format\Html;
use KraftySprouts\AppleNews\Format\LeftOut;
use KraftySprouts\AppleNews\Format\MediaAddresses;

/**
 * Pictures, galleries, audio and video. Apple fetches each from its address.
 *
 * @since 0.1.0
 */
final readonly class Media implements Converter
{
    /**
     * Takes what writes captions and what finds a file's address.
     *
     * @since 0.1.0
     */
    public function __construct(private Html $html, private MediaAddresses $media) {}

    /**
     * The media blocks.
     *
     * @since 0.1.0
     */
    public function types(): array
    {
        return ['image', 'gallery', 'audio', 'video'];
    }

    /**
     * One media block's components.
     *
     * @since 0.1.0
     */
    public function convert(array $node, LeftOut $leftOut): array
    {
        $attrs = (array) ($node['attrs'] ?? []);
        $components = match ($node['type']) {
            'image' => $this->picture($attrs, $leftOut),
            'gallery' => $this->gallery($attrs, $leftOut),
            default => $this->file($node['type'], $attrs, $leftOut),
        };

        // Apple shows a picture's own caption only full screen, so it also stands under it.
        $caption = $this->captionOf($attrs);

        return $components === [] || $caption === ''
            ? $components
            : [...$components, ['role' => 'caption', 'text' => $caption, 'format' => 'html', 'textStyle' => 'caption', 'layout' => 'text']];
    }

    /**
     * Whether Apple can read a picture, by its address. It takes JPEG, PNG, GIF
     * and WebP, and refuses the whole article for one it can't read. An address
     * that doesn't say what it is gets the benefit of the doubt.
     *
     * @since 0.1.1
     */
    public static function readable(string $address): bool
    {
        return preg_match('/\.(?:svgz?|avif|hei[cf]|bmp|tiff?|ico)$/i', (string) parse_url($address, PHP_URL_PATH)) !== 1;
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function picture(array $attrs, LeftOut $leftOut): array
    {
        $mediaId = $attrs['mediaId'] ?? null;
        // A picture kept on another site has its own address already.
        $image = is_string($mediaId) && $mediaId !== ''
            ? $this->media->image($mediaId)
            : (is_string($attrs['source'] ?? null) && preg_match('~^https?://~i', $attrs['source']) === 1 ? ['address' => $attrs['source'], 'alt' => null] : null);

        if ($image === null || ! self::readable($image['address'])) {
            $leftOut->add('picture');

            return [];
        }

        $alt = ($attrs['decorative'] ?? false) === true ? '' : (string) ($attrs['alt'] ?? $image['alt'] ?? '');
        $caption = $this->captionOf($attrs);

        return [['role' => 'photo', 'URL' => $image['address'], 'layout' => 'media']
            + ($alt === '' ? [] : ['accessibilityCaption' => $alt])
            + ($caption === '' ? [] : ['caption' => ['text' => $caption, 'format' => 'html', 'textStyle' => 'caption']])];
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function gallery(array $attrs, LeftOut $leftOut): array
    {
        $items = [];

        foreach ((array) ($attrs['mediaIds'] ?? []) as $mediaId) {
            $image = $this->media->image((string) $mediaId);

            if ($image === null || ! self::readable($image['address'])) {
                $leftOut->add('picture');
            } else {
                $items[] = ['URL' => $image['address']] + ((string) $image['alt'] === '' ? [] : ['accessibilityCaption' => $image['alt']]);
            }
        }

        return $items === [] ? [] : [['role' => 'gallery', 'items' => $items, 'layout' => 'media']];
    }

    /**
     * @param  array<string, mixed>  $attrs
     *
     * @return list<array<string, mixed>>
     */
    private function file(string $kind, array $attrs, LeftOut $leftOut): array
    {
        $address = $this->media->file((string) ($attrs['mediaId'] ?? ''));

        if ($address === null) {
            $leftOut->add($kind);

            return [];
        }

        $still = $kind === 'video' && is_string($attrs['posterMediaId'] ?? null) ? $this->media->image($attrs['posterMediaId']) : null;

        return [['role' => $kind, 'URL' => $address, 'layout' => $kind === 'video' ? 'media' : 'text'] + ($still === null ? [] : ['stillURL' => $still['address']])];
    }

    /** @param  array<string, mixed>  $attrs */
    private function captionOf(array $attrs): string
    {
        $caption = $this->html->caption($attrs['caption'] ?? null);
        $credit = Html::escape(trim((string) ($attrs['credit'] ?? '')));

        return trim($caption.($credit === '' ? '' : ($caption === '' ? $credit : " ({$credit})")));
    }
}
