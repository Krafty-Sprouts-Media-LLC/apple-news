<?php

/**
 * Each of Teme's article blocks becomes the right Apple News component, and no
 * markup of the article's own gets through.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Format\Blocks;
use KraftySprouts\AppleNews\Format\LeftOut;
use KraftySprouts\AppleNews\Format\LinkAddresses;
use KraftySprouts\AppleNews\Format\MediaAddresses;
use KraftySprouts\AppleNews\Format\MediaNotYet;
use KraftySprouts\AppleNews\Tests\Support\Doc;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Site\SiteInfo;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/Doc.php';

uses(TemeTestCase::class);

const PUBLIC_ITEM = '01k5z9p2qh7n3x4c8v6b0m1t3a';
const DRAFT_ITEM = '01k5z9p2qh7n3x4c8v6b0m1t3b';

beforeEach(function (): void {
    $cards = Mockery::mock(ItemCardReader::class);
    $cards->shouldReceive('card')->with(PUBLIC_ITEM)->andReturn(new ItemCard(new ItemRef(PUBLIC_ITEM, 'post', 'Ferries', 'published', 'https://example.com/ferries/', 'en'), null, null));
    $cards->shouldReceive('card')->with(DRAFT_ITEM)->andThrow(new ReadRefused('Not public.'));

    $this->leftOut = new LeftOut;
    $this->turn = fn (array $blocks, ?MediaAddresses $media = null): array => (new Blocks(new LinkAddresses($cards, Mockery::mock(SiteInfo::class, ['address' => 'https://example.com'])), $media ?? new MediaNotYet))->components($blocks, $this->leftOut);
    $this->media = new class implements MediaAddresses
    {
        public function image(string $mediaId): array
        {
            return ['address' => "https://example.com/{$mediaId}.webp", 'alt' => 'A ferry'];
        }

        public function file(string $mediaId): string
        {
            return "https://example.com/{$mediaId}.mp3";
        }
    };
});

it('joins neighbouring paragraphs and lists into one body', function (): void {
    $components = ($this->turn)([
        Doc::p('One'),
        Doc::p(Doc::t('two', 'bold'), Doc::t(' and '), Doc::t('three', 'italic', 'strike')),
        Doc::list('bulletList', Doc::p('a'), [Doc::p('b'), Doc::list('orderedList', Doc::p('c'))]),
    ]);

    expect($components)->toBe([[
        'role' => 'body', 'text' => '<p>One</p><p><strong>two</strong> and <s><em>three</em></s></p><ul><li>a</li><li>b<ol><li>c</li></ol></li></ul>',
        'format' => 'html', 'textStyle' => 'body', 'layout' => 'text',
    ]]);
});

it('never lets the article’s own characters become markup', function (): void {
    $text = ($this->turn)([Doc::p('<script>alert("1")</script> R&D')])[0]['text'];

    expect($text)->toBe('<p>&lt;script&gt;alert(&quot;1&quot;)&lt;/script&gt; R&amp;D</p>');
});

it('keeps only links a reader can follow, and the words of the rest', function (string $href, ?string $address): void {
    $text = ($this->turn)([Doc::p(Doc::link('here', $href))])[0]['text'];

    expect($text)->toBe($address === null ? '<p>here</p>' : '<p><a href="'.$address.'">here</a></p>');
})->with([
    'outside' => ['https://example.org/?a=1&b=2', 'https://example.org/?a=1&amp;b=2'],
    'an article' => ['teme:content/'.PUBLIC_ITEM.'#times', 'https://example.com/ferries/#times'],
    'mail' => ['mailto:a@example.org', 'mailto:a@example.org'],
    'a path on this site' => ['/about/?x=1#team', 'https://example.com/about/?x=1#team'],
    'another site in disguise' => ['//evil.example/x', null],
    'a draft' => ['teme:content/'.DRAFT_ITEM, null],
    'a category' => ['teme:term/'.PUBLIC_ITEM, null],
    'a script' => ['javascript:alert(1)', null],
    'a script in capitals' => [' JavaScript:alert(1)', null],
    'a place on the page' => ['#times', null],
]);

it('shows a task list’s ticks', function (): void {
    $list = ['type' => 'taskList', 'content' => [
        ['type' => 'taskItem', 'attrs' => ['checked' => true], 'content' => [Doc::p('Done')]],
        ['type' => 'taskItem', 'attrs' => ['checked' => false], 'content' => [Doc::p('To do')]],
    ]];

    expect(($this->turn)([$list])[0]['text'])->toBe('<ul><li>☑ Done</li><li>☐ To do</li></ul>');
});

it('turns headings, quotes, code and dividers into their own components', function (): void {
    $components = ($this->turn)([
        ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [Doc::t('Times & tides')]],
        ['type' => 'blockquote', 'content' => [Doc::p('Said so')]],
        ['type' => 'codeBlock', 'content' => [Doc::t('a < b')]],
        ['type' => 'horizontalRule'],
    ]);

    expect(array_column($components, 'role'))->toBe(['heading3', 'quote', 'body', 'divider'])
        ->and($components[0])->toMatchArray(['text' => 'Times &amp; tides', 'format' => 'html', 'textStyle' => 'heading3'])
        ->and($components[1]['text'])->toBe('<p>Said so</p>')
        ->and($components[2]['text'])->toBe('<pre><code>a &lt; b</code></pre>');
});

it('turns a table into Apple’s, with its headings and spans', function (): void {
    $cell = fn (string $type, string $text, array $attrs = []): array => ['type' => $type, 'attrs' => $attrs, 'content' => [Doc::p($text)]];
    $components = ($this->turn)([['type' => 'table', 'content' => [
        ['type' => 'tableRow', 'content' => [$cell('tableHeader', 'Route', ['colspan' => 2])]],
        ['type' => 'tableRow', 'content' => [$cell('tableCell', 'A&B'), $cell('tableCell', '9:00')]],
    ]]]);

    expect($components)->toBe([['role' => 'htmltable', 'html' => '<table><tr><th colspan="2">Route</th></tr><tr><td>A&amp;B</td><td>9:00</td></tr></table>', 'layout' => 'text']]);
});

it('turns the cards that hold words', function (): void {
    $components = ($this->turn)([
        ['type' => 'callout', 'attrs' => ['tone' => 'warning', 'text' => "Mind\nthe gap"]],
        ['type' => 'button', 'attrs' => ['label' => 'Read on', 'contentId' => PUBLIC_ITEM]],
        ['type' => 'button', 'attrs' => ['label' => 'Nowhere', 'contentId' => DRAFT_ITEM]],
        ['type' => 'snippet', 'attrs' => ['code' => '1 < 2', 'caption' => 'Sums']],
        ['type' => 'faq', 'attrs' => ['items' => [['question' => 'When?', 'answer' => 'At nine.']]]],
        ['type' => 'steps', 'attrs' => ['summary' => 'Easy', 'materials' => ['Rope'], 'steps' => [['title' => 'Tie', 'body' => ['type' => 'doc', 'content' => [Doc::p('Twice')]]]]]],
    ]);

    expect($components[0]['role'])->toBe('container')
        ->and($components[0]['components'][0]['text'])->toBe('<p>Mind<br>the gap</p>')
        ->and($components[1])->toMatchArray(['role' => 'link_button', 'text' => 'Read on', 'URL' => 'https://example.com/ferries/'])
        ->and($components[2]['text'])->toBe('<pre><code>1 &lt; 2</code></pre>')
        ->and($components[3])->toMatchArray(['role' => 'caption', 'text' => 'Sums'])
        ->and($components[4]['text'])->toBe('<p><strong>When?</strong></p><p>At nine.</p><p>Easy</p><ul><li>Rope</li></ul><ol><li><strong>Tie</strong><br>Twice</li></ol>')
        ->and($this->leftOut->words())->toBe(['1 button']);
});

it('sends an embed as Apple’s own kind when it has one, and as a link when not', function (string $url, array $expected): void {
    expect(($this->turn)([['type' => 'embed', 'attrs' => ['url' => $url]]])[0])->toMatchArray($expected);
})->with([
    ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3', ['role' => 'embedwebvideo', 'URL' => 'https://www.youtube.com/embed/dQw4w9WgXcQ']],
    ['https://youtu.be/dQw4w9WgXcQ', ['role' => 'embedwebvideo', 'URL' => 'https://www.youtube.com/embed/dQw4w9WgXcQ']],
    ['https://www.youtube.com/shorts/dQw4w9WgXcQ', ['role' => 'embedwebvideo', 'URL' => 'https://www.youtube.com/embed/dQw4w9WgXcQ']],
    ['https://vimeo.com/76979871', ['role' => 'embedwebvideo', 'URL' => 'https://player.vimeo.com/video/76979871']],
    ['https://www.dailymotion.com/video/x8abc12', ['role' => 'embedwebvideo', 'URL' => 'https://geo.dailymotion.com/player.html?video=x8abc12']],
    ['https://x.com/teme/status/123456', ['role' => 'tweet', 'URL' => 'https://x.com/teme/status/123456']],
    ['https://instagram.com/reel/AbC_1/?igsh=1', ['role' => 'instagram', 'URL' => 'https://www.instagram.com/reel/AbC_1/']],
    ['https://www.facebook.com/teme/posts/123', ['role' => 'facebook_post', 'URL' => 'https://www.facebook.com/teme/posts/123']],
    ['https://www.tiktok.com/@teme/video/123', ['role' => 'tiktok', 'URL' => 'https://www.tiktok.com/@teme/video/123']],
    ['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ', ['role' => 'body', 'text' => '<p><a href="https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ">youtube.com.evil.example</a></p>']],
]);

it('lists what it cannot send, and never stops for it', function (): void {
    $components = ($this->turn)([
        Doc::p('Words'),
        ['type' => 'image', 'attrs' => ['mediaId' => 'M1']],
        ['type' => 'gallery', 'attrs' => ['mediaIds' => ['M2', 'M3']]],
        ['type' => 'audio', 'attrs' => ['mediaId' => 'M4']],
        ['type' => 'video', 'attrs' => ['mediaId' => 'M5']],
        ['type' => 'site-code', 'attrs' => ['code' => '<b>x</b>']],
        ['type' => 'something-new', 'attrs' => []],
    ]);

    expect($components)->toHaveCount(1)
        ->and($this->leftOut->words())->toBe(['3 pictures', '1 audio file', '1 video', '1 piece of custom HTML', '1 card (something-new)']);
});

it('sends media once it knows its address, and a picture from another site already', function (): void {
    $components = ($this->turn)([
        ['type' => 'image', 'attrs' => ['mediaId' => 'M1', 'alt' => 'The quay', 'caption' => 'At <dawn>', 'credit' => 'Ada']],
        ['type' => 'gallery', 'attrs' => ['mediaIds' => ['M2', 'M3']]],
        ['type' => 'audio', 'attrs' => ['mediaId' => 'M4']],
        ['type' => 'image', 'attrs' => ['source' => 'https://example.org/p.jpg', 'decorative' => true]],
    ], $this->media);

    expect($components[0])->toMatchArray(['role' => 'photo', 'URL' => 'https://example.com/M1.webp', 'accessibilityCaption' => 'The quay', 'caption' => ['text' => 'At &lt;dawn&gt; (Ada)', 'format' => 'html', 'textStyle' => 'caption']])
        ->and($components[1])->toMatchArray(['role' => 'caption', 'text' => 'At &lt;dawn&gt; (Ada)'])
        ->and($components[2]['items'])->toHaveCount(2)
        ->and($components[3])->toMatchArray(['role' => 'audio', 'URL' => 'https://example.com/M4.mp3'])
        ->and($components[4])->toMatchArray(['role' => 'photo', 'URL' => 'https://example.org/p.jpg'])
        ->and($this->leftOut->words())->toBe([]);
});

it('never sends a component with nothing to read in it, which Apple refuses the whole article for', function (array $block): void {
    // Between two dividers, so it can't hide inside a neighbour's text.
    $components = ($this->turn)([['type' => 'horizontalRule'], $block, ['type' => 'horizontalRule']]);

    expect(array_column($components, 'role'))->toBe(['divider', 'divider']);
})->with([
    'a space' => [Doc::p(' ')],
    'a non-breaking space' => [Doc::p("\u{00A0}")],
    'a zero-width space' => [Doc::p("\u{200B}")],
    'a line break' => [['type' => 'paragraph', 'content' => [['type' => 'hardBreak']]]],
    'a bold space' => [Doc::p(Doc::t(' ', 'bold'))],
    'a linked space' => [Doc::p(Doc::link(' ', 'https://example.org/'))],
    'an empty heading' => [['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [Doc::t("\u{00A0}")]]],
    'an empty quote' => [['type' => 'blockquote', 'content' => [Doc::p(' ')]]],
    'an empty list' => [Doc::list('bulletList', Doc::p(' '))],
    'an empty callout' => [['type' => 'callout', 'attrs' => ['text' => ' ']]],
    'empty code' => [['type' => 'snippet', 'attrs' => ['code' => "\n ", 'caption' => "\u{00A0}"]]],
    'a button with no words' => [['type' => 'button', 'attrs' => ['label' => ' ', 'url' => 'https://example.org/']]],
]);

it('keeps the space between words when only the space is bold', function (): void {
    expect(($this->turn)([Doc::p('one', Doc::t(' ', 'bold'), 'two')])[0]['text'])->toBe('<p>one two</p>');
});

it('leaves out a picture Apple cannot read, and lists it', function (string $address): void {
    expect(($this->turn)([['type' => 'image', 'attrs' => ['source' => $address]]]))->toBe([])
        ->and($this->leftOut->words())->toBe(['1 picture']);
})->with(['https://example.org/logo.svg', 'https://example.org/p.AVIF?x=1', 'https://example.org/p.heic']);
