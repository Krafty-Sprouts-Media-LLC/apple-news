<?php

/**
 * Sending and updating on a real Teme, against a stand-in for Apple News: what
 * goes by itself, what each answer means, and that nothing is ever posted
 * twice.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Format\ArticleBuilder;
use KraftySprouts\AppleNews\Format\MediaNotYet;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Sending\Facts;
use KraftySprouts\AppleNews\Sending\Sender;
use KraftySprouts\AppleNews\Sending\Trouble;
use KraftySprouts\AppleNews\Sending\Why;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use KraftySprouts\AppleNews\Tests\Support\FakeApple;
use KraftySprouts\AppleNews\Tests\Support\Plain;
use KraftySprouts\AppleNews\Tests\Support\Told;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobStopped;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Taxonomy\TermAssigned;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/FakeApple.php';
require_once __DIR__.'/Support/Plain.php';
require_once __DIR__.'/Support/Told.php';

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->apple = new FakeApple($this->outbound());
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    $this->connect = fn (array $with = []) => $this->plugin->changeSettings($with + FakeApple::SETTINGS);
    // Publishes a new version of an article, as an editor who changed it.
    $this->again = function ($item, string $title) {
        $editor = $this->person();
        $content = app('App\\Domain\\Contents\\Models\\Content')::query()->findOrFail($item->id);
        DB::table('content_revisions')->where('id', $content->working_revision_id)->update(['title' => $title]);
        DB::table('contents')->where('id', $item->id)->update(['title' => $title]);

        return $this->publish($item, by: $editor);
    };
    $this->state = fn ($item): ?State => Articles::get($item->id)?->state;
});

it('sends a new article, and keeps what Apple says of it', function (): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['They are back.']]);
    $article = Articles::get($item->id);
    $sent = $this->apple->creates[0];

    expect($this->apple->creates)->toHaveCount(1)
        ->and($sent['article']['title'])->toBe('Ferries return')
        ->and($sent['article']['identifier'])->toBe($item->id)
        ->and($sent['metadata'])->toBe(['isHidden' => false, 'isPreview' => false, 'isSponsored' => false, 'links' => ['sections' => ['https://news-api.apple.com/sections/s-1']]])
        ->and($article->state)->toBe(State::Processing)
        ->and($article->appleId)->toBe('a-1')
        ->and($article->address)->toBe('https://apple.news/a-1')
        ->and($article->wasSent)->toBeTrue()
        ->and($article->creating)->toBeFalse();
});

it('sends nothing until a channel and key are filled in', function (): void {
    $this->publish('Too early', options: ['body' => ['x']]);
    $this->outbound()->assertNothingSent();
});

it('sends nothing for a content type that is not chosen', function (): void {
    ($this->connect)();
    $this->publish('About us', 'page', options: ['body' => ['x']]);

    expect($this->apple->creates)->toBe([]);
});

it('updates a changed article with the revision Apple has now, and not one that is the same', function (): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['They are back.']]);
    $this->plugin->runJob('send-article', ['itemId' => $item->id]);
    expect($this->apple->updates)->toBe([]);

    ($this->again)($item, 'Ferries return at last');
    expect($this->apple->creates)->toHaveCount(1)
        ->and($this->apple->updates)->toHaveCount(1)
        ->and($this->apple->updates[0]['metadata']['revision'])->toBe('r-1')
        ->and($this->apple->updates[0]['article']['title'])->toBe('Ferries return at last');
});

it('never posts an old article because someone fixed it', function (): void {
    $item = $this->publish('From years ago', options: ['body' => ['x']]);
    ($this->connect)();
    ($this->again)($item, 'From years ago, fixed');

    expect($this->apple->creates)->toBe([]);

    $this->plugin->runJob('send-now', ['itemId' => $item->id]);
    expect($this->apple->creates)->toHaveCount(1);
});

it('does what the switches say', function (array $settings, int $creates, int $updates): void {
    ($this->connect)($settings);
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    ($this->again)($item, 'Ferries return again');

    expect($this->apple->creates)->toHaveCount($creates)->and($this->apple->updates)->toHaveCount($updates);
})->with(['both' => [[], 1, 1], 'no updates' => [['send_updates' => false], 1, 0], 'nothing new' => [['send_new' => false], 0, 0]]);

it('keeps an excluded category off, and one that is live is left as it is', function (): void {
    ($this->connect)();
    $item = $this->publish('Budget', options: ['body' => ['x'], 'category' => 'Politics']);
    $this->plugin->changeSettings(['excluded' => ['politics']]);
    $this->publish('Another budget', options: ['body' => ['x'], 'category' => 'Politics']);
    ($this->again)($item, 'Budget, changed');

    expect($this->apple->creates)->toHaveCount(1)
        ->and($this->apple->updates)->toBe([])
        ->and(($this->state)($item))->toBe(State::NotUpdated);
});

it('holds an article back when its published categories cannot be known', function (): void {
    ($this->connect)(['excluded' => []]);
    $item = $this->publish('Budget', options: ['body' => ['x'], 'category' => 'Politics']);
    $this->plugin->changeSettings(['excluded' => ['politics']]);
    // Someone has begun a new version: the working copy is no longer the published one.
    $content = DB::table('contents')->where('id', $item->id)->first();
    $draft = (array) DB::table('content_revisions')->where('id', $content->working_revision_id)->first();
    DB::table('content_revisions')->insert(['id' => $new = strtolower((string) Str::ulid())] + $draft);
    DB::table('contents')->where('id', $item->id)->update(['working_revision_id' => $new]);

    $run = $this->plugin->runJob('send-now', ['itemId' => $item->id]);

    expect($run->state)->toBe('failed')
        ->and($this->apple->updates)->toBe([])
        ->and(($this->state)($item))->toBe(State::Refused);
});

it('says why it cannot send an article with nothing to read', function (): void {
    ($this->connect)();
    $item = $this->publish('Only a title');

    expect($this->apple->creates)->toBe([])
        ->and(Articles::get($item->id)->state)->toBe(State::Refused)
        ->and(Articles::get($item->id)->reason)->toBe('The article has no text.');
});

it('sends nothing for an article that is not published', function (): void {
    ($this->connect)();
    $run = $this->plugin->runJob('send-now', ['itemId' => $this->draft('Not yet')->id]);

    expect($run->state)->toBe('failed')->and($run->message)->toContain('Publish')->and($this->apple->creates)->toBe([]);
});

it('does not know whether a create with no answer arrived, and never tries it again by itself', function (): void {
    ($this->connect)();
    $this->apple->next = [503];
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    expect(($this->state)($item))->toBe(State::NotSure)->and($this->apple->creates)->toHaveCount(1);

    ($this->again)($item, 'Ferries return again');
    expect($this->apple->creates)->toHaveCount(1);

    $this->plugin->runJob('send-now', ['itemId' => $item->id, 'values' => ['again' => true]]);
    expect($this->apple->creates)->toHaveCount(2)->and(($this->state)($item))->toBe(State::Processing);
});

it('does not create again after a run that was cut off while creating', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    ($this->connect)();
    Articles::change($item->id, ['creating_at' => now()]);
    $this->plugin->runJob('send-article', ['itemId' => $item->id, 'why' => 'first']);

    expect($this->apple->creates)->toBe([])->and(($this->state)($item))->toBe(State::NotSure);
});

it('leaves an article alone while another job has it', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    ($this->connect)();
    Articles::lock($item->id);

    expect($this->plugin->runJob('send-article', ['itemId' => $item->id, 'why' => 'first'])->state)->toBe('failed')
        ->and($this->apple->creates)->toBe([]);
});

it('reads the revision again when Apple says it was the wrong one, once', function (int $status): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->apple->next = [[$status, 'WRONG_REVISION']];
    ($this->again)($item, 'Second');
    expect($this->apple->updates)->toHaveCount(2)->and(($this->state)($item))->toBe(State::Processing);

    $this->apple->next = [[$status, 'WRONG_REVISION'], [$status, 'WRONG_REVISION']];
    ($this->again)($item, 'Third');
    expect($this->apple->updates)->toHaveCount(4)->and(($this->state)($item))->toBe(State::Refused);
})->with([400, 409]);

it('does not post an article again by itself once it was deleted at Apple', function (): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->apple->articles = [];
    ($this->again)($item, 'Second');
    ($this->again)($item, 'Third');

    expect($this->apple->creates)->toHaveCount(1)
        ->and(($this->state)($item))->toBe(State::Removed)
        ->and(Articles::get($item->id)->appleId)->toBeNull();
});

it('waits as long as Apple asks', function (): void {
    ($this->connect)();
    $this->apple->next = [429];
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);

    expect($this->apple->creates)->toHaveCount(2)->and(($this->state)($item))->toBe(State::Processing);
});

it('says so when Apple kept its own copy and left the update out', function (): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->apple->next = [202];
    ($this->again)($item, 'Second');

    expect(Articles::get($item->id)->reason)->toContain('own version')->and($this->apple->updates)->toHaveCount(1);
});

it('tells the people who manage plugins about a wrong key once, until one works', function (): void {
    ($this->connect)();
    Told::watch();
    $told = fn (): int => Told::times('refused your API key');
    $this->apple->next = [[401, 'UNAUTHORIZED'], [401, 'UNAUTHORIZED']];
    $first = $this->publish('One', options: ['body' => ['x']]);
    $this->publish('Two', options: ['body' => ['x']]);

    expect($told())->toBe(1)->and(Articles::get($first->id)->reason)->toContain('API key');

    $this->publish('Three', options: ['body' => ['x']]);
    $this->apple->next = [[401, 'UNAUTHORIZED']];
    $this->publish('Four', options: ['body' => ['x']]);
    expect($told())->toBe(2);
});

it('asks Apple about articles still processing', function (string $apple, string $state): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->apple->articles['a-1']['state'] = $apple;
    $this->plugin->runSchedules(now()->addMinutes(6));

    expect(($this->state)($item)->value)->toBe($state);
})->with([['LIVE', 'live'], ['PROCESSING', 'processing'], ['TAKEN_DOWN', 'taken-down'], ['FAILED_PROCESSING', 'refused'], ['DUPLICATE', 'refused']]);

it('sends the articles that were there before, when asked, and none twice', function (): void {
    $this->publish('One', options: ['body' => ['x']]);
    $this->publish('Two', options: ['body' => ['x']]);
    ($this->connect)();
    $this->publish('Three', options: ['body' => ['x']]);
    $this->plugin->runJob('send-existing');
    $this->plugin->runJob('send-existing');

    expect(array_map(fn (array $sent): string => $sent['article']['title'], $this->apple->creates))->toHaveCount(3)->toContain('One', 'Two', 'Three');
});

it('reads the channel’s name and sections when the connection is checked', function (): void {
    ($this->connect)();
    $run = $this->plugin->runJob('check-connection');

    expect($run->state)->toBe('finished')->and($run->message)->toContain('The Daily')
        ->and(DB::table('apple_news_sections')->pluck('name')->all())->toContain('News', 'Sport');
});

it('does not send an article that was unpublished while it was being built', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    // Public when first read, and gone by the time the create is about to leave. No removal was
    // queued for it, because nothing yet said it was going.
    $bodies = Mockery::mock(ItemBodyReader::class);
    $bodies->shouldReceive('body')->twice()->andReturnUsing(
        fn () => new ItemBody($item, 'r-1', ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'x']]]]], []),
        fn () => throw new ReadRefused('Not public.'),
    );
    $cards = Mockery::mock(ItemCardReader::class);
    $cards->shouldReceive('card')->andReturn(new ItemCard($item, null, null));
    $site = Mockery::mock(SiteInfo::class, ['timeZone' => 'UTC']);
    $http = Mockery::spy(OutboundHttp::class);
    $options = new Options(Plain::settings(), Plain::secrets('bm90LWEtcmVhbC1zZWNyZXQ='));
    $sender = new Sender($options, new Client($http, $options), new ArticleBuilder($cards, new MediaNotYet, $site), new Facts(Mockery::mock(ContentReader::class)), new Trouble(Mockery::mock(Notices::class)), $bodies, $cards);

    expect($sender->send($item->id, '1', Why::First)->done)->toBeFalse()
        ->and(Articles::get($item->id)->creating)->toBeFalse()
        ->and(Articles::get($item->id)->appleId)->toBeNull();
    $http->shouldNotHaveReceived('postRaw');
});

it('sends one Apple may already have only when a person says to, knowing that', function (): void {
    ($this->connect)();
    $this->apple->next = [503];
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);

    // A click made before anyone could know, and a tick in a list, are not that.
    expect($this->plugin->runJob('send-now', ['itemId' => $item->id])->state)->toBe('failed');
    $this->plugin->runJob('send-chosen', ['items' => [$item->id]]);
    expect($this->apple->creates)->toHaveCount(1);

    $this->plugin->runJob('send-now', ['itemId' => $item->id, 'values' => ['again' => true]]);
    expect($this->apple->creates)->toHaveCount(2);
});

it('counts as started from its first moment, so a change made meanwhile is not dropped', function (string $job): void {
    $context = Mockery::mock(JobContext::class, ['payload' => ['itemId' => 'x', 'items' => []], 'personId' => '1', 'permissions' => ['publish'], 'attempt' => 1, 'summary' => null]);
    $context->shouldReceive('progress')->once()->andThrow(new JobStopped('Started.'));

    expect(fn () => app('App\\Domain\\Plugins\\LoadedPlugins')->running()['krafty-sprouts/apple-news']->jobs()[$job]->handle($context))->toThrow(JobStopped::class);
    $this->outbound()->assertNothingSent();
})->with(['send-article', 'send-now', 'remove-article', 'remove-now', 'check-connection', 'send-existing', 'send-chosen']);

it('sends the existing articles when asked, though new ones do not go by themselves', function (): void {
    $this->publish('One', options: ['body' => ['x']]);
    ($this->connect)(['send_new' => false]);
    $this->plugin->runJob('send-existing');

    expect($this->apple->creates)->toHaveCount(1);
});

it('still sends an article that was not public yet when its first send ran', function (): void {
    ($this->connect)();
    $item = $this->draft('Ferries return');
    $this->plugin->runJob('send-article', ['itemId' => $item->id, 'why' => 'first']);
    DB::table('content_revisions')->where('content_id', $item->id)->update(['document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'x']]]]])]);
    $public = $this->publish($item);
    $this->apple->creates = [];
    DB::table('apple_news_articles')->where('item_id', $item->id)->update(['apple_id' => null, 'was_sent' => false, 'state' => 'not-sent', 'checksum' => null]);
    $this->plugin->runJob('send-article', ['itemId' => $public->id, 'why' => 'changed']);

    expect($this->apple->creates)->toHaveCount(1);
});

it('leaves a live article’s state alone when only a draft’s tags changed', function (): void {
    ($this->connect)(['excluded' => []]);
    $item = $this->publish('Budget', options: ['body' => ['x'], 'category' => 'Politics']);
    $this->plugin->changeSettings(['excluded' => ['politics']]);
    $content = DB::table('contents')->where('id', $item->id)->first();
    $draft = (array) DB::table('content_revisions')->where('id', $content->working_revision_id)->first();
    DB::table('content_revisions')->insert(['id' => $new = strtolower((string) Str::ulid())] + $draft);
    DB::table('contents')->where('id', $item->id)->update(['working_revision_id' => $new]);
    app('App\\Domain\\Hooks\\HookDispatcher')->notify(new TermAssigned($item, ['tag' => ['added' => ['t'], 'removed' => []]], null));

    expect(($this->state)($item))->toBe(State::Processing);
});

it('keeps saying an update was refused when a person asks where it stands', function (): void {
    ($this->connect)();
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    Articles::change($item->id, ['state' => State::Refused, 'reason' => 'The title is too long.']);
    $this->plugin->runJob('check-now', ['itemId' => $item->id]);

    expect(Articles::get($item->id)->state)->toBe(State::Refused)->and(Articles::get($item->id)->reason)->toBe('The title is too long.');
});

it('goes on to the next article when Apple refuses to say where one stands', function (): void {
    ($this->connect)();
    $stuck = $this->publish('One', options: ['body' => ['x']]);
    $item = $this->publish('Two', options: ['body' => ['x']]);
    $this->apple->articles['a-1']['refuse'] = [400, 'INVALID'];
    $this->apple->articles['a-2']['state'] = 'LIVE';
    $this->plugin->runSchedules(now()->addMinutes(6));

    expect(($this->state)($item))->toBe(State::Live)->and(($this->state)($stuck))->toBe(State::Processing);
});

it('says in the article’s own words where Apple found the fault, and tells who published it, once', function (): void {
    ($this->connect)();
    Told::watch();
    $wrong = [400, 'INVALID_DOCUMENT', '"text" is not allowed here', ['components', 2, 'text']];
    $this->apple->next = [$wrong, $wrong];
    $item = $this->publish('Ferries return', options: ['body' => ['Boats fill up early in the summer.']]);
    $reason = Articles::get($item->id)->reason;

    // Components 0 and 1 are the title and the date.
    expect($reason)->toContain('"text" is not allowed here')->toContain('Boats fill up early')
        ->and(Told::times('couldn’t be sent to Apple News'))->toBe(1);

    $this->plugin->runJob('send-article', ['itemId' => $item->id]);
    expect($this->apple->creates)->toHaveCount(2)->and(Told::times('couldn’t be sent to Apple News'))->toBe(1);
});

it('tells who published it when Apple never answered', function (): void {
    ($this->connect)();
    Told::watch();
    $this->apple->next = [503];
    $this->publish('Ferries return', options: ['body' => ['x']]);

    expect(Told::times('couldn’t be sent to Apple News'))->toBe(1);
});

it('does not send a notice for each article when a person asked for all of them', function (): void {
    $this->publish('Only a title');
    ($this->connect)();
    Told::watch();
    $this->plugin->runJob('send-existing');

    expect(Told::times('couldn’t be sent to Apple News'))->toBe(0);
});
