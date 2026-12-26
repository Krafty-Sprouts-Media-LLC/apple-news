<?php

/**
 * Coming from the WordPress plugin: the key, the switches, and which article
 * is which at Apple.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Import\FromWordPress;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use KraftySprouts\AppleNews\Tests\Support\FakeApple;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\WordPressRecord;
use Teme\Contracts\Settings\PluginSettingsWriter;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/FakeApple.php';

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->apple = new FakeApple($this->outbound());
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    $this->writer = Mockery::spy(PluginSettingsWriter::class);
    $this->importer = new FromWordPress($this->writer);
    $this->scope = Mockery::mock(ImportScope::class);
    $this->scope->shouldReceive('personId')->andReturn('1')->byDefault();
    $this->post = fn (array $meta): WordPressRecord => new WordPressRecord(WordPressRecord::POST, 7, 'post', [], array_map(fn (mixed $value): array => [$value], $meta));
    $this->old = ['api_channel' => 'c-1', 'api_key' => 'k-1', 'api_secret' => 's3cret', 'api_autosync' => 'yes', 'api_autosync_update' => 'no', 'api_autosync_delete' => 'yes', 'api_autosync_unpublish' => 'no', 'api_autosync_trash' => 'yes', 'component_alerts' => 'fail'];
});

it('brings the channel, the key and the switches', function (): void {
    $outcome = $this->importer->optionsOutcome(['apple_news_settings' => $this->old], $this->scope);

    expect($outcome->status)->toBe(ImportOutcome::IMPORTED);
    $this->writer->shouldHaveReceived('write')->once()->with([
        'channel_id' => 'c-1', 'key_id' => 'k-1', 'key_secret' => 's3cret',
        // Three switches there are one here, and it is on only when all three were.
        'send_new' => true, 'send_updates' => false, 'send_removals' => false, 'unsendable' => 'hold',
    ], '1');
});

it('says what a person still has to do', function (): void {
    $outcome = $this->importer->optionsOutcome([
        'apple_news_settings' => $this->old + ['api_autosync_skip' => '[4]', 'post_types' => ['post', 'page']],
        'apple_news_automation' => [['field' => 'links.sections'], ['field' => 'isSponsored']],
    ], $this->scope);

    expect($outcome->words)->toContain('2 automation rules', 'content types', 'never sent');
});

it('says to enter the key by hand when no one is running the import', function (): void {
    $this->scope->shouldReceive('personId')->andThrow(new WriteRefused('No one.'));
    $outcome = $this->importer->optionsOutcome(['apple_news_settings' => $this->old], $this->scope);

    expect($outcome->status)->toBe(ImportOutcome::FAILED)->and($outcome->words)->toContain('by hand')->not->toContain('s3cret');
});

it('skips a site that never had the plugin', function (): void {
    expect($this->importer->optionsOutcome([], $this->scope)->status)->toBe(ImportOutcome::SKIPPED);
});

it('knows an imported article at Apple, so its next change updates that copy', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->scope->shouldReceive('itemFor')->with(7)->andReturn($item);
    $this->scope->shouldReceive('fillOwn')->once()->with(7, ['audience' => 'MATURE', 'is_hidden' => true]);
    $this->apple->articles['a-77'] = ['revision' => 4, 'state' => 'LIVE'];

    $outcome = $this->importer->record(($this->post)([
        'apple_news_api_id' => 'a-77', 'apple_news_api_revision' => 'r-4', 'apple_news_api_share_url' => 'https://apple.news/a-77',
        'apple_news_is_hidden' => '1', 'apple_news_is_sponsored' => '', 'apple_news_maturity_rating' => 'MATURE',
    ]), $this->scope);

    expect($outcome->status)->toBe(ImportOutcome::IMPORTED)
        ->and(Articles::get($item->id)->appleId)->toBe('a-77')
        ->and(Articles::get($item->id)->state)->toBe(State::Live)
        ->and($this->apple->creates)->toBe([]);

    $this->plugin->changeSettings(FakeApple::SETTINGS);
    $this->plugin->runJob('send-article', ['itemId' => $item->id]);
    expect($this->apple->creates)->toBe([])->and($this->apple->updates[0]['metadata']['revision'])->toBe('r-4');
});

it('remembers an article that was deleted at Apple', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    $this->scope->shouldReceive('itemFor')->andReturn($item);
    $this->importer->record(($this->post)(['apple_news_api_deleted' => '1700000000']), $this->scope);

    expect(Articles::get($item->id)->state)->toBe(State::Removed)->and(Articles::get($item->id)->removedByHand)->toBeTrue();
});

it('leaves what has happened here since alone when an import catches up', function (): void {
    $item = $this->publish('Ferries return', options: ['body' => ['x']]);
    Articles::change($item->id, ['apple_id' => 'a-new', 'state' => State::Live, 'was_sent' => true]);
    $this->scope->shouldReceive('itemFor')->andReturn($item);
    $this->importer->record(($this->post)(['apple_news_api_id' => 'a-old']), $this->scope);

    expect(Articles::get($item->id)->appleId)->toBe('a-new');
});

it('gives one Apple article to one item', function (): void {
    [$one, $two] = [$this->publish('One', options: ['body' => ['x']]), $this->publish('Two', options: ['body' => ['x']])];
    $this->scope->shouldReceive('itemFor')->andReturn($one, $two);
    $this->importer->record(($this->post)(['apple_news_api_id' => 'a-77']), $this->scope);

    expect($this->importer->record(($this->post)(['apple_news_api_id' => 'a-77']), $this->scope)->status)->toBe(ImportOutcome::FAILED)
        ->and(Articles::get($two->id))->toBeNull();
});

it('skips a post that has nothing to do with Apple News, or was not brought', function (): void {
    $this->scope->shouldReceive('itemFor')->andReturn(null);

    expect($this->importer->record(($this->post)([]), $this->scope)->status)->toBe(ImportOutcome::SKIPPED)
        ->and($this->importer->record(($this->post)(['apple_news_api_id' => 'a-1']), $this->scope)->status)->toBe(ImportOutcome::SKIPPED);
});
