<?php

/**
 * The plugin's own tables: what is kept comes back as it was, and one
 * article's lock is only ever held once.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\Rule;
use KraftySprouts\AppleNews\Store\Rules;
use KraftySprouts\AppleNews\Store\Sections;
use KraftySprouts\AppleNews\Store\State;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->plugin(dirname(__DIR__))->enable();
    $this->id = '01k5z9p2qh7n3x4c8v6b0m1t3a';
});

it('keeps what it is told about an article, and changes only what it is given', function (): void {
    Articles::change($this->id, ['title' => 'Ferries return', 'apple_id' => 'a-1', 'state' => State::Live, 'left_out' => ['1 picture'], 'was_sent' => true]);
    Articles::change($this->id, ['revision' => 'r-2']);
    $article = Articles::get($this->id);

    expect($article->title)->toBe('Ferries return')
        ->and($article->appleId)->toBe('a-1')
        ->and($article->revision)->toBe('r-2')
        ->and($article->state)->toBe(State::Live)
        ->and($article->leftOut)->toBe(['1 picture'])
        ->and($article->wasSent)->toBeTrue()
        ->and($article->removedByHand)->toBeFalse()
        ->and(Articles::get('01k5z9p2qh7n3x4c8v6b0m1t3b'))->toBeNull();
});

it('gives an article’s lock to one at a time', function (): void {
    $first = Articles::lock($this->id);

    expect($first)->toBeString()->and(Articles::lock($this->id))->toBeNull();

    Articles::unlock($this->id, 'someone else');
    expect(Articles::lock($this->id))->toBeNull();

    Articles::unlock($this->id, $first);
    expect(Articles::lock($this->id))->toBeString();
});

it('lets a lock left behind be taken once it expires', function (): void {
    Articles::lock($this->id, 60);
    $this->travel(61)->seconds();

    expect(Articles::lock($this->id))->toBeString();
});

it('keeps rules in their order', function (): void {
    $late = Rules::save(null, new Rule('', 20, ['sport'], [], 's-2', null, null, false));
    $early = Rules::save(null, new Rule('', 10, ['news'], ['live'], 's-1', true, false, false));

    expect(array_map(fn (Rule $rule): string => $rule->id, Rules::all()))->toBe([$early, $late])
        ->and(Rules::get($early)->tags)->toBe(['live'])
        ->and(Rules::get($early)->sponsored)->toBeTrue()
        ->and(Rules::get($early)->ai)->toBeFalse()
        ->and(Rules::get($late)->sponsored)->toBeNull();

    Rules::delete([$early]);
    expect(Rules::all())->toHaveCount(1);
});

it('replaces the channel’s sections whole', function (): void {
    Sections::replace([['id' => 's-1', 'name' => 'News', 'default' => true], ['id' => 's-2', 'name' => 'Sport', 'default' => false]]);
    Sections::replace([['id' => 's-2', 'name' => 'Sports', 'default' => false]]);

    expect(Sections::all())->toBe(['s-2' => 'Sports']);
});
