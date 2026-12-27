<?php

/**
 * A whole article in Apple News Format, compared whole.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Format\ArticleBuilder;
use KraftySprouts\AppleNews\Format\CannotBuild;
use KraftySprouts\AppleNews\Format\Look;
use KraftySprouts\AppleNews\Format\MediaNotYet;
use KraftySprouts\AppleNews\Tests\Support\Doc;
use Teme\Contracts\Content\FeaturedImage;
use Teme\Contracts\Content\ImageSize;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Site\SiteInfo;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/Doc.php';

uses(TemeTestCase::class);

beforeEach(function (): void {
    $site = Mockery::mock(SiteInfo::class);
    $site->shouldReceive('timeZone')->andReturn('Africa/Lagos');
    $this->builder = new ArticleBuilder(Mockery::mock(ItemCardReader::class), new MediaNotYet, $site);
    $this->build = function (array $blocks, array $look = [], string $title = 'Ferries return', bool $ai = false, ?FeaturedImage $image = null) {
        $item = new ItemRef('01k5z9p2qh7n3x4c8v6b0m1t3a', 'post', $title, 'published', 'https://example.com/ferries/', 'en-GB', publishedAt: '2026-12-24T23:30:00+00:00');

        return $this->builder->build(new ItemBody($item, 'r-1', ['type' => 'doc', 'content' => $blocks], []), new ItemCard($item, 'Back at last.', $image), Look::from($look), $ai);
    };
    $this->picture = fn (string $end = 'webp'): FeaturedImage => new FeaturedImage('M1', "https://example.com/big.{$end}", [
        new ImageSize('w800', 800, 600, "https://example.com/w800.{$end}"), new ImageSize('w9000', 9000, 6000, "https://example.com/big.{$end}"),
    ], 'A ferry');
});

it('builds the whole document', function (): void {
    $document = ($this->build)([Doc::p('Hello')], ['ending' => 'The end'], image: ($this->picture)())->document;

    expect($document['version'])->toBe('1.31')
        ->and($document['identifier'])->toBe('01k5z9p2qh7n3x4c8v6b0m1t3a')
        ->and($document['title'])->toBe('Ferries return')
        ->and($document['language'])->toBe('en-GB')
        ->and($document['metadata'])->toBe(['canonicalURL' => 'https://example.com/ferries/', 'thumbnailURL' => 'https://example.com/w800.webp'])
        ->and(array_column($document['components'], 'role'))->toBe(['photo', 'title', 'intro', 'byline', 'body', 'body'])
        ->and($document['components'][0])->toMatchArray(['URL' => 'https://example.com/w800.webp', 'accessibilityCaption' => 'A ferry'])
        // Half past eleven at night in UTC is already the next day in Lagos.
        ->and($document['components'][3]['text'])->toBe('25 December 2026')
        ->and($document['components'][5]['text'])->toBe('<p>The end</p>');
});

it('names only layouts and styles it defines', function (): void {
    $document = ($this->build)([Doc::p('x'), ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [Doc::t('y')]], ['type' => 'blockquote', 'content' => [Doc::p('z')]], ['type' => 'callout', 'attrs' => ['text' => 'c']]], image: ($this->picture)())->document;
    $used = ['layout' => [], 'textStyle' => []];
    array_walk_recursive($document['components'], function (mixed $value, string|int $key) use (&$used): void {
        if (isset($used[$key])) {
            $used[$key][] = $value;
        }
    });

    expect(array_diff($used['layout'], array_keys($document['componentLayouts'])))->toBe([])
        ->and(array_diff($used['textStyle'], array_keys($document['componentTextStyles'])))->toBe([]);
});

it('follows the look a person chose', function (): void {
    $document = ($this->build)([Doc::p('x')], ['show_date' => false, 'show_excerpt' => false, 'show_image' => false, 'body_size' => 22, 'body_font' => 'Georgia', 'heading_font' => 'system', 'background_color' => '#fafafa'], image: ($this->picture)())->document;

    expect(array_column($document['components'], 'role'))->toBe(['title', 'body'])
        ->and($document['componentTextStyles']['body'])->toMatchArray(['fontName' => 'Georgia', 'fontSize' => 22])
        ->and($document['componentTextStyles']['title'])->not->toHaveKey('fontName')
        ->and($document['documentStyle'])->toBe(['backgroundColor' => '#fafafa'])
        // Hidden in the article, the picture still stands for it in lists.
        ->and($document['metadata'])->toHaveKey('thumbnailURL');
});

it('says an article was made with AI when it was', function (): void {
    expect(($this->build)([Doc::p('x')], ai: true)->document['metadata']['contentGenerationType'])->toBe('AI');
});

it('leaves out a picture in a format Apple does not take, and lists it', function (): void {
    $built = ($this->build)([Doc::p('x')], image: ($this->picture)('avif'));

    expect($built->leftOut)->toBe(['1 picture'])->and($built->document['metadata'])->not->toHaveKey('thumbnailURL');
});

it('refuses an article with no title or nothing to read', function (string $title, array $blocks): void {
    expect(fn () => ($this->build)($blocks, title: $title))->toThrow(CannotBuild::class);
})->with([
    'no title' => ['  ', [Doc::p('x')]], 'no body' => ['Title', []], 'only spacing' => ['Title', [['type' => 'paragraph']]],
    'only what cannot be sent' => ['Title', [['type' => 'image', 'attrs' => ['mediaId' => 'M1']]]],
]);

it('takes a title or excerpt that is only spacing for none', function (): void {
    expect(fn () => ($this->build)([Doc::p('x')], title: "\u{00A0}"))->toThrow(CannotBuild::class)
        ->and(array_column(($this->build)([Doc::p('x')], ['ending' => "\u{00A0}"])->document['components'], 'role'))->toBe(['title', 'intro', 'byline', 'body']);
});
