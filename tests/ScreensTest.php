<?php

/**
 * What people see and may do: the editor's panel, the list's column, the area
 * with its rules, and the banner while the plugin isn't set up.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use KraftySprouts\AppleNews\Jobs\SendChosen;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\Rules;
use KraftySprouts\AppleNews\Store\Sections;
use KraftySprouts\AppleNews\Store\State;
use KraftySprouts\AppleNews\Tests\Support\FakeApple;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\Jobs;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/FakeApple.php';

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->apple = new FakeApple($this->outbound());
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    $this->panel = fn ($item): string => json_encode($this->plugin->panel('status')->view($item), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $this->term = fn (string $name, string $taxonomy = 'category'): string => app('App\\Domain\\Taxonomy\\Models\\Term')::query()->where('taxonomy', $taxonomy)->where('name', $name)->value('slug');
});

it('checks the connection by itself when the key is saved, and brings the sections', function (): void {
    expect(Sections::all())->toBe([]);
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    expect(Sections::all())->toBe(['s-1' => 'News', 's-2' => 'Sport']);
});

it('says on every admin page what is still to do, and stops when it is done', function (): void {
    expect($this->plugin->statusChecks()[0]['message'])->toContain('channel');

    $this->plugin->changeSettings(FakeApple::SETTINGS);
    expect($this->plugin->statusChecks())->toBe([]);

    $this->apple->next = [[401, 'UNAUTHORIZED']];
    $this->publish('One', options: ['body' => ['x']]);
    expect($this->plugin->statusChecks()[0]['message'])->toContain('API key');
});

it('shows in the editor where an article stands, and why', function (): void {
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $item = $this->draft('Ferries return');
    expect(($this->panel)($item))->toContain('Not on Apple News');

    Articles::change($item->id, ['state' => State::Live, 'apple_id' => 'a-1', 'address' => 'https://apple.news/a-1', 'left_out' => ['3 pictures'], 'sent_at' => now()]);
    expect(($this->panel)($item))->toContain('Live on Apple News', '3 pictures', 'https://apple.news/a-1');

    Articles::change($item->id, ['state' => State::Refused, 'reason' => 'The article has no text.']);
    expect(($this->panel)($item))->toContain('The article has no text.', 'earlier version');
});

it('has words of its own for every state', function (): void {
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $item = $this->draft('Ferries return');
    $statuses = [];

    foreach (State::cases() as $state) {
        Articles::change($item->id, ['state' => $state]);
        $statuses[] = $this->plugin->panel('status')->view($item)['status'];
    }

    expect(array_unique($statuses))->toHaveCount(count(State::cases()))->not->toContain(null);
});

it('lists the articles Apple has, and lets no author change the rules', function (): void {
    Articles::change('01k5z9p2qh7n3x4c8v6b0m1t3a', ['title' => 'Ferries return', 'state' => State::Live, 'apple_id' => 'a-1', 'address' => 'https://apple.news/a-1']);
    Articles::lock('01k5z9p2qh7n3x4c8v6b0m1t3b');
    $rows = $this->plugin->area()->rows('articles', as: $this->person('editor'));
    $rule = ['position' => 1, 'categories' => [], 'tags' => [], 'section' => '', 'sponsored' => 'yes', 'ai' => 'unset', 'never' => true];

    expect($rows['rows'])->toHaveCount(1);
    $this->plugin->area()->save('rules', null, $rule, as: $this->person('author'));
})->throws(AssertionFailedError::class, 'Not permitted');

it('keeps a rule a person writes, by the names they chose', function (): void {
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $this->publish('One', options: ['body' => ['x'], 'category' => 'Politics']);
    $area = $this->plugin->area();
    $saved = $area->save('rules', null, ['position' => 5, 'categories' => [($this->term)('Politics')], 'tags' => [], 'section' => 's-2', 'sponsored' => 'yes', 'ai' => 'unset', 'never' => false]);

    expect(Rules::all())->toHaveCount(1)
        ->and(Rules::get($saved['id'])->categories)->toBe(['politics'])
        ->and(Rules::get($saved['id'])->sponsored)->toBeTrue()
        ->and(Rules::get($saved['id'])->ai)->toBeNull()
        ->and($area->values('rules', $saved['id'])['section'])->toBe('s-2');

    $this->publish('Two', options: ['body' => ['x'], 'category' => 'Politics']);
    expect($this->apple->creates[1]['metadata']['links'])->toBe(['sections' => ['https://news-api.apple.com/sections/s-2']]);

    $area->act('rules', 'delete', [$saved['id']]);
    expect(Rules::all())->toBe([]);
});

it('refuses a rule that matches nothing, does nothing, or names no section of the channel', function (array $values): void {
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $this->publish('One', options: ['body' => ['x'], 'category' => 'Politics']);

    expect(fn () => $this->plugin->area()->save('rules', null, $values + ['position' => 5, 'categories' => ['politics'], 'tags' => [], 'section' => 's-1', 'sponsored' => 'unset', 'ai' => 'unset', 'never' => false]))
        ->toThrow(Exception::class)
        ->and(Rules::all())->toBe([]);
})->with(['no category or tag' => [['categories' => []]], 'nothing to do' => [['section' => '']], 'another section' => [['section' => 's-99']]]);

it('refuses to send chosen articles for someone without the permission', function (): void {
    $item = $this->publish('One', options: ['body' => ['x']]);
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $payload = ['action' => 'send-chosen', 'items' => [$item->id]];
    $handler = new SendChosen($jobs = Mockery::spy(Jobs::class));
    $context = fn (array $permissions) => Mockery::mock(JobContext::class, ['payload' => $payload, 'permissions' => $permissions, 'summary' => null, 'progress' => null]);

    expect(fn () => $handler->handle($context([])))->toThrow(RuntimeException::class);
    $jobs->shouldNotHaveReceived('queue');

    $handler->handle($context(['publish']));
    $jobs->shouldHaveReceived('queue')->once();
});

it('lets an article’s own choices through to Apple', function (): void {
    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $item = $this->draft('Ferries return');
    $handle = DB::table('contents')->where('id', $item->id)->value('working_revision_id');
    DB::table('content_revisions')->where('id', $handle)->update([
        'document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'x']]]]]),
        'fields' => json_encode(['plugin_apple_news' => ['is_hidden' => true, 'is_ai' => true, 'audience' => 'MATURE']]),
    ]);
    $this->publish($item);
    $sent = $this->apple->creates[0];

    expect($sent['metadata'])->toMatchArray(['isHidden' => true, 'maturityRating' => 'MATURE'])
        ->and($sent['article']['metadata']['contentGenerationType'])->toBe('AI');
});

it('keeps the banner up while the key it was given is wrong', function (): void {
    $this->plugin->changeSettings(['key_secret' => 'not base64!'] + FakeApple::SETTINGS);
    expect($this->plugin->statusChecks()[0]['message'])->toContain('secret isn’t right');

    $this->plugin->changeSettings(['channel_id' => 'c-9', 'key_secret' => FakeApple::SETTINGS['key_secret']]);
    expect($this->plugin->statusChecks())->toHaveCount(1);

    $this->plugin->changeSettings(['channel_id' => 'c-1']);
    expect($this->plugin->statusChecks())->toBe([]);
});
