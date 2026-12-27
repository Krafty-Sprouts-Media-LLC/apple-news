<?php

/**
 * Builds a whole article in Apple News Format from a published one.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use KraftySprouts\AppleNews\Format\Convert\Media;
use Teme\Contracts\Content\FeaturedImage;
use Teme\Contracts\Content\ImageSize;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Site\SiteInfo;

/**
 * Builds a whole article in Apple News Format from a published one. It
 * knows nothing of Apple's API, and sends nothing.
 *
 * @see https://developer.apple.com/documentation/applenewsformat/articledocument
 * @since 0.1.0
 */
final readonly class ArticleBuilder
{
    /** The version of Apple News Format it writes. */
    private const string VERSION = '1.31';

    /** The widest picture Apple takes, in pixels a side. */
    private const int WIDEST = 6000;

    private Blocks $blocks;

    /**
     * Takes Teme's door to cards, what finds media, and the site's time zone.
     *
     * @since 0.1.0
     */
    public function __construct(ItemCardReader $cards, MediaAddresses $media, private SiteInfo $site)
    {
        $this->blocks = new Blocks(new LinkAddresses($cards, $site), $media);
    }

    /**
     * The article in Apple's format, with what had to be left out.
     *
     * @param  bool  $ai  whether readers are told it was made with AI
     *
     * @throws CannotBuild when it has no title, or nothing a reader could read
     *
     * @since 0.1.0
     */
    public function build(ItemBody $body, ItemCard $card, Look $look, bool $ai): Built
    {
        $item = $body->item;
        $title = trim($item->title);

        if (Html::blank(Html::escape($title))) {
            throw new CannotBuild(__('The article has no title.'));
        }

        $leftOut = new LeftOut;
        $components = $this->blocks->components((array) ($body->document['content'] ?? []), $leftOut);

        if ($components === []) {
            throw new CannotBuild($leftOut->words() === []
                ? __('The article has no text.')
                : __('Nothing in this article can be shown on Apple News.'));
        }

        $picture = $this->picture($card->featuredImage, $leftOut);

        // Teme gap: temecms/teme#1766
        // The names belong in the byline, before the date. When Teme gives a published article's
        // byline, pass it in here and write "By Ada Obi · 25 December 2026".
        $date = $look->date ? $this->date($item->publishedAt, $item->language) : '';
        $excerpt = $look->excerpt ? trim((string) $card->excerpt) : '';

        return new Built([
            'version' => self::VERSION,
            'identifier' => $item->id,
            'title' => $title,
            'language' => $item->language,
            ...$look->document(),
            'metadata' => array_filter([
                'canonicalURL' => $item->url,
                'thumbnailURL' => $picture,
                'contentGenerationType' => $ai ? 'AI' : null,
            ], fn (?string $value): bool => $value !== null),
            'components' => [
                ...($picture === null || ! $look->image ? [] : [['role' => 'photo', 'URL' => $picture, 'layout' => 'header']
                    + ((string) $card->featuredImage?->alt === '' ? [] : ['accessibilityCaption' => $card->featuredImage?->alt])]),
                $this->line('title', $title),
                ...(Html::blank(Html::escape($excerpt)) ? [] : [$this->line('intro', $excerpt)]),
                ...($date === '' ? [] : [$this->line('byline', $date)]),
                ...$components,
                ...(Html::blank(Html::escape($look->ending)) ? [] : [Blocks::body('<p>'.Html::lines($look->ending).'</p>')]),
            ],
        ], $leftOut->words());
    }

    /**
     * A line of plain text, which Apple shows as written, so it isn't escaped.
     *
     * @return array<string, mixed>
     */
    private function line(string $role, string $text): array
    {
        return ['role' => $role, 'text' => $text, 'textStyle' => $role, 'layout' => 'text'];
    }

    /** The widest copy of the featured image that Apple takes. */
    private function picture(?FeaturedImage $image, LeftOut $leftOut): ?string
    {
        if ($image === null) {
            return null;
        }

        $fit = array_filter($image->sizes, fn (ImageSize $size): bool => max($size->width, $size->height) <= self::WIDEST);
        $address = $fit === [] ? $image->address : end($fit)->address;

        if (! Media::readable($address)) {
            $leftOut->add('picture');

            return null;
        }

        return $address;
    }

    /** The day it was first published, as the site's readers would write it. */
    private function date(?string $publishedAt, string $language): string
    {
        if ($publishedAt === null) {
            return '';
        }

        $format = new IntlDateFormatter($language, IntlDateFormatter::LONG, IntlDateFormatter::NONE, new DateTimeZone($this->site->timeZone()));

        return (string) $format->format(new DateTimeImmutable($publishedAt));
    }
}
