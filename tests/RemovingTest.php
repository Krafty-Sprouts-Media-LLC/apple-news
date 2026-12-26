<?php

/**
 * Taking articles down: what asks for it, what Apple's answers mean, and that
 * the jobs' order never matters.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\RemovesArticles;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Sending\Remover;
use KraftySprouts\AppleNews\Sending\Trouble;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use KraftySprouts\AppleNews\Tests\Support\FakeApple;
use KraftySprouts\AppleNews\Tests\Support\Plain;
use KraftySprouts\AppleNews\Tests\Support\Told;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Notices\Notices;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/FakeApple.php';
require_once __DIR__.'/Support/Plain.php';
require_once __DIR__.'/Support/Told.php';

uses(TemeTestCase::class);

const TAKEN_DOWN_ITEM = '01k5z9p2qh7n3x4c8v6b0m1t3a';

beforeEach(function (): void {
    $this->apple = new FakeApple($this->outbound());
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    $this->plugin->changeSettings(FakeApple::SETTINGS);

    // Teme can't send DELETE yet (temecms/teme#1762), so what follows Apple's answer is tested with a stand-in.
    $this->remove = function (?Throwable $answer = null, bool $public = false, bool $byHand = false, bool $last = false) {
        $apple = new class($answer) implements RemovesArticles
        {
            /** @var list<string> */
            public array $asked = [];

            public function __construct(private readonly ?Throwable $answer) {}

            public function delete(string $appleId): void
            {
                $this->asked[] = $appleId;
                $this->answer === null || throw $this->answer;
            }
        };
        $bodies = Mockery::mock(ItemBodyReader::class);
        $read = $bodies->shouldReceive('body');
        $public ? $read->andReturn(new ItemBody(new ItemRef(TAKEN_DOWN_ITEM, 'post', 'T', 'published', 'https://example.com/t/', 'en'), 'r', [], [])) : $read->andThrow(new ReadRefused('No.'));
        $notices = Mockery::mock(Notices::class);
        $notices->shouldReceive('sendToAudience')->andReturnUsing(function (string $kind): void {
            $this->notices[] = $kind;
        });
        $this->notices ??= [];
        $this->asked = $apple;

        return (new Remover(new Options(Plain::settings(), Plain::secrets('x')), $apple, $bodies, new Trouble($notices)))->remove(TAKEN_DOWN_ITEM, $byHand, $last);
    };
    Articles::change(TAKEN_DOWN_ITEM, ['title' => 'Ferries', 'apple_id' => 'a-9', 'revision' => 'r-1', 'state' => State::Live, 'was_sent' => true]);
});

it('asks for an article to come down however it was taken down here', function (string $how): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    Told::watch();

    match ($how) {
        'unpublished' => $this->unpublish($item),
        'trashed' => $this->trash($item),
        'deleted' => [$this->trash($item), $this->deleteForGood($item)],
    };

    // With no DELETE to send, it is said to be there still, and people are told once.
    expect(Articles::get($item->id)->state)->toBe(State::StillThere)
        ->and(Articles::get($item->id)->appleId)->toBe('a-1')
        ->and(Articles::get($item->id)->title)->toBe('Ferries return')
        ->and(Told::times('still on Apple News'))->toBe(1);
})->with(['unpublished', 'trashed', 'deleted']);

it('leaves it there when the settings say so', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->plugin->changeSettings(['send_removals' => false]);
    $this->unpublish($item);

    expect(Articles::get($item->id)->state)->toBe(State::Processing);
});

it('brings a copy that was meant to come down up to date when the article is published again', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->publish($this->unpublish($item));

    expect($this->apple->creates)->toHaveCount(1)
        ->and($this->apple->updates)->toHaveCount(1)
        ->and(Articles::get($item->id)->state)->toBe(State::Processing);
});

it('forgets Apple’s copy once Apple says it is gone', function (?string $code): void {
    $outcome = ($this->remove)($code === null ? null : AppleRefused::because($code, 404));
    $article = Articles::get(TAKEN_DOWN_ITEM);

    expect($outcome->done)->toBeTrue()
        ->and($article->appleId)->toBeNull()
        ->and($article->state)->toBe(State::Removed)
        ->and($article->removedByHand)->toBeFalse()
        ->and($article->wasSent)->toBeTrue();
})->with(['removed' => [null], 'already gone' => ['NOT_FOUND']]);

it('keeps Apple’s ID when it cannot be removed, and tells people once', function (): void {
    ($this->remove)(AppleRefused::because('CANNOT_DELETE', 0));
    ($this->remove)(AppleRefused::because('CANNOT_DELETE', 0));

    expect(Articles::get(TAKEN_DOWN_ITEM)->appleId)->toBe('a-9')
        ->and(Articles::get(TAKEN_DOWN_ITEM)->state)->toBe(State::StillThere)
        ->and($this->notices)->toBe(['still_there']);
});

it('tries again while Apple is away, and tells people only when it gives up', function (): void {
    expect(fn () => ($this->remove)(new AppleAway('Away.')))->toThrow(AppleAway::class)
        ->and($this->notices)->toBe([]);

    expect(fn () => ($this->remove)(new AppleAway('Away.'), last: true))->toThrow(AppleAway::class)
        ->and($this->notices)->toBe(['still_there'])
        ->and(Articles::get(TAKEN_DOWN_ITEM)->state)->toBe(State::StillThere);
});

it('does nothing when the article is public again by the time it runs', function (): void {
    ($this->remove)(public: true);

    expect($this->asked->asked)->toBe([])->and(Articles::get(TAKEN_DOWN_ITEM)->state)->toBe(State::Live);
});

it('removes a public article when a person asks, and remembers that they did', function (): void {
    ($this->remove)(public: true, byHand: true);

    expect($this->asked->asked)->toBe(['a-9'])->and(Articles::get(TAKEN_DOWN_ITEM)->removedByHand)->toBeTrue();
});

it('keeps an article off once a person removed it, whatever happens to it next', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    // Apple can't be asked to remove it yet, so the person is told to, and does.
    $this->plugin->runJob('remove-now', ['itemId' => $item->id]);
    $this->publish($this->unpublish($item));
    expect($this->apple->updates)->toBe([])->and(Articles::get($item->id)->state)->toBe(State::StillThere);

    $this->apple->articles = [];
    $this->plugin->runJob('check-now', ['itemId' => $item->id]);
    $this->publish($this->unpublish($item));
    expect($this->apple->creates)->toHaveCount(1)->and(Articles::get($item->id)->state)->toBe(State::Removed);
});

it('remembers that a person asked, even when Apple was away', function (): void {
    expect(fn () => ($this->remove)(new AppleAway('Away.'), public: true, byHand: true))->toThrow(AppleAway::class)
        ->and(Articles::get(TAKEN_DOWN_ITEM)->removedByHand)->toBeTrue();
});

it('tells people when Apple is away first and then refuses', function (): void {
    expect(fn () => ($this->remove)(new AppleAway('Away.')))->toThrow(AppleAway::class);
    ($this->remove)(AppleRefused::because('CANNOT_DELETE', 0));

    expect($this->notices)->toBe(['still_there']);
});

it('tells people when an article Apple may have is taken down here', function (): void {
    Articles::change(TAKEN_DOWN_ITEM, ['apple_id' => null, 'state' => State::NotSure]);
    ($this->remove)();
    ($this->remove)();

    expect($this->notices)->toBe(['still_there'])->and($this->asked->asked)->toBe([]);
});

it('tells people when an article is taken down while the key is missing', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->plugin->changeSettings(['channel_id' => '']);
    Told::watch();
    $this->unpublish($item);

    expect(Articles::get($item->id)->state)->toBe(State::StillThere)->and(Told::times('still on Apple News'))->toBe(1);
});

it('tells people when an article is taken down after a send that was cut off', function (): void {
    Articles::change(TAKEN_DOWN_ITEM, ['apple_id' => null, 'state' => State::NotSent, 'was_sent' => false, 'creating_at' => now()]);
    ($this->remove)();

    expect($this->notices)->toBe(['still_there'])
        ->and(Articles::get(TAKEN_DOWN_ITEM)->state)->toBe(State::NotSure)
        ->and(Articles::get(TAKEN_DOWN_ITEM)->creating)->toBeFalse();
});
