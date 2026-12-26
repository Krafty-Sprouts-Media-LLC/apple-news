<?php

/**
 * What an article gets on Apple News: its own choices first, then the rules,
 * then the settings.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Sending\Choices;
use KraftySprouts\AppleNews\Sending\Decision;
use KraftySprouts\AppleNews\Sending\Facts;
use KraftySprouts\AppleNews\Store\Rule;
use KraftySprouts\AppleNews\Tests\Support\Plain;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\ReadRefused;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/Plain.php';

uses(TemeTestCase::class);

/** The decision for an article in these terms, with these choices, rules and settings. */
function decide(array $own = [], array $terms = ['category' => ['news']], array $rules = [], array $settings = [], ?string $default = null): Decision
{
    return Decision::of(Choices::from($own), $terms, $rules, new Options(Plain::settings($settings), Plain::secrets('x')), $default);
}

/** A rule for one category. */
function ruleFor(string $category, ?string $section = null, ?bool $sponsored = null, ?bool $ai = null, bool $never = false): Rule
{
    return new Rule('r', 1, [$category], [], $section, $sponsored, $ai, $never);
}

it('collects the sections of every rule that matches, once each', function (): void {
    $rules = [ruleFor('news', 's-1'), ruleFor('sport', 's-9'), ruleFor('news', 's-2'), ruleFor('news', 's-1'), new Rule('r', 5, [], ['live'], 's-3', null, null, false)];

    expect(decide(terms: ['category' => ['news'], 'tag' => ['live']], rules: $rules)->metadata['links'])
        ->toBe(['sections' => ['https://news-api.apple.com/sections/s-1', 'https://news-api.apple.com/sections/s-2', 'https://news-api.apple.com/sections/s-3']]);
});

it('goes back to the channel’s own section when no rule gives one', function (): void {
    expect(decide(default: 's-0')->metadata['links'])->toBe(['sections' => ['https://news-api.apple.com/sections/s-0']])
        ->and(decide()->metadata)->not->toHaveKey('links');
});

it('lets the first rule that says decide, and the article itself over it', function (): void {
    $rules = [ruleFor('news'), ruleFor('news', sponsored: false, ai: true), ruleFor('news', sponsored: true, ai: false)];
    $ruled = decide(rules: $rules);
    $own = decide(['is_sponsored' => true], rules: $rules);

    expect($ruled->metadata['isSponsored'])->toBeFalse()->and($ruled->ai)->toBeTrue()
        ->and($own->metadata['isSponsored'])->toBeTrue();
});

it('says yes or no outright, because Apple keeps what an update leaves out', function (): void {
    expect(decide()->metadata)->toBe(['isHidden' => false, 'isPreview' => false, 'isSponsored' => false])
        ->and(decide(['is_hidden' => true, 'is_preview' => true, 'audience' => 'MATURE'])->metadata)
        ->toBe(['isHidden' => true, 'isPreview' => true, 'isSponsored' => false, 'maturityRating' => 'MATURE']);
});

it('keeps an article off when anything says never, unless the article says always', function (array $own, array $never, array $settings, bool $send): void {
    $decision = decide($own, rules: array_map(fn (string $category): Rule => ruleFor($category, never: true), $never), settings: $settings);

    expect($decision->send)->toBe($send)->and($decision->why === '')->toBe($send);
})->with([
    'nothing said' => [[], [], [], true],
    'the article' => [['send' => 'never'], [], [], false],
    'a rule' => [[], ['news'], [], false],
    'another category’s rule' => [[], ['sport'], [], true],
    'a category' => [[], [], ['excluded' => ['news']], false],
    'always, over both' => [['send' => 'always'], ['news'], ['excluded' => ['news']], true],
]);

it('knows the published categories only when nothing unpublished waits, and the person may read them', function (): void {
    $item = new ItemRef('i-1', 'post', 'T', 'published', 'https://example.com/t/', 'en');
    $reader = Mockery::mock(ContentReader::class);
    $reader->shouldReceive('draft')->with('i-1', '7')->andReturn(new ItemSnapshot($item, 'r-2', 't', [], [], ['category' => ['news']], [], []));
    $reader->shouldReceive('draft')->with('i-1', '8')->andThrow(new ReadRefused('No.'));
    $facts = new Facts($reader);

    expect($facts->terms('i-1', 'r-2', '7'))->toBe(['category' => ['news']])
        ->and($facts->terms('i-1', 'r-1', '7'))->toBeNull()
        ->and($facts->terms('i-1', 'r-2', '8'))->toBeNull();
});
