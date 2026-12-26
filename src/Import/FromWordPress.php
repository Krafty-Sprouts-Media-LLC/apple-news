<?php

/**
 * Brings across what the WordPress plugin Publish To Apple News kept.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Import;

use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\ReportsOptions;
use Teme\Contracts\Import\WordPressImporter;
use Teme\Contracts\Import\WordPressRecord;
use Teme\Contracts\Settings\PluginSettingsWriter;

/**
 * Brings across what the WordPress plugin Publish To Apple News kept: the
 * channel and its key, the switches, and which Apple article each post is,
 * so the next change updates that copy instead of posting a second one.
 *
 * @since 0.1.0
 */
final readonly class FromWordPress implements ReportsOptions, WordPressImporter
{
    /**
     * Takes Teme's door to the plugin's own settings.
     *
     * @since 0.1.0
     */
    public function __construct(private PluginSettingsWriter $settings) {}

    /**
     * Teme calls optionsOutcome() instead, so this only passes on.
     *
     * @since 0.1.0
     */
    public function options(array $options, ImportScope $scope): void
    {
        $this->optionsOutcome($options, $scope);
    }

    /**
     * Saves the settings, and says what a person still has to do.
     *
     * @since 0.1.0
     */
    public function optionsOutcome(array $options, ImportScope $scope): ImportOutcome
    {
        $old = $options['apple_news_settings'] ?? null;

        if (! is_array($old) || $old === []) {
            return ImportOutcome::skipped(__('The site had no Apple News settings.'));
        }

        $on = fn (string $key): bool => ($old[$key] ?? 'yes') === 'yes';
        $values = array_filter([
            'channel_id' => trim((string) ($old['api_channel'] ?? '')),
            'key_id' => trim((string) ($old['api_key'] ?? '')),
            'key_secret' => trim((string) ($old['api_secret'] ?? '')),
        ], fn (string $value): bool => $value !== '') + [
            'send_new' => $on('api_autosync'),
            'send_updates' => $on('api_autosync_update'),
            // Three switches there are one here. Off unless all were on, so nothing is taken down by surprise.
            'send_removals' => $on('api_autosync_delete') && $on('api_autosync_unpublish') && $on('api_autosync_trash'),
            'unsendable' => ($old['component_alerts'] ?? '') === 'fail' ? 'hold' : 'send',
        ];

        try {
            $this->settings->write($values, $scope->personId());
        } catch (WriteRefused) {
            // A run from the command line has no person to save for.
            return ImportOutcome::failed(__('The Apple News settings couldn’t be saved. Enter the channel, its key and your choices by hand.'));
        }

        $toDo = $this->toDo($old, $options['apple_news_automation'] ?? null);

        return $toDo === []
            ? ImportOutcome::imported()
            : ImportOutcome::skipped(__('The channel, its key and the switches were brought. Set these again by hand: :list.', ['list' => implode(', ', $toDo)]));
    }

    /**
     * Notes which Apple article a post is, and the choices made on it. No
     * hook is told, so importing sends nothing.
     *
     * @since 0.1.0
     */
    public function record(WordPressRecord $record, ImportScope $scope): ImportOutcome
    {
        $meta = fn (string $key): string => is_scalar($record->meta['apple_news_'.$key][0] ?? null) ? trim((string) $record->meta['apple_news_'.$key][0]) : '';
        $appleId = $meta('api_id');
        $deleted = $meta('api_deleted') !== '';
        $own = self::choices($meta);

        if ($record->kind !== WordPressRecord::POST || ($appleId === '' && ! $deleted && $own === [])) {
            return ImportOutcome::skipped(__('It has nothing to do with Apple News.'));
        }

        $item = $scope->itemFor($record->sourceId);

        if ($item === null) {
            return ImportOutcome::skipped(__('The article itself wasn’t brought.'));
        }

        if ($own !== []) {
            $scope->fillOwn($record->sourceId, $own);
        }

        $kept = Articles::get($item->id);

        // A later import must not undo what was sent or removed here since.
        if ($kept !== null && ($kept->wasSent || $kept->removedByHand)) {
            return ImportOutcome::imported();
        }

        if ($deleted) {
            Articles::change($item->id, ['title' => $item->title, 'state' => State::Removed, 'was_sent' => true, 'removed_by_hand' => true]);
        } elseif ($appleId !== '') {
            if (Articles::hasAppleId($appleId)) {
                return ImportOutcome::failed(__('Another article already stands for the same one at Apple News.'));
            }

            Articles::change($item->id, [
                'title' => $item->title,
                'apple_id' => $appleId,
                'revision' => $meta('api_revision') ?: null,
                'address' => $meta('api_share_url') ?: null,
                'state' => State::Live,
                'was_sent' => true,
            ]);
        }

        return ImportOutcome::imported();
    }

    /**
     * @param  callable(string): string  $meta
     *
     * @return array<string, mixed> by the plugin's own field keys
     */
    private static function choices(callable $meta): array
    {
        $audience = strtoupper($meta('maturity_rating'));
        $own = in_array($audience, ['KIDS', 'GENERAL', 'MATURE'], true) ? ['audience' => $audience] : [];

        foreach (['is_hidden', 'is_preview', 'is_sponsored'] as $key) {
            if (in_array($meta($key), ['1', 'true'], true)) {
                $own[$key] = true;
            }
        }

        // Teme gap: temecms/teme#1764
        // apple_news_sections holds the post's own sections. Bring them here once a field on an
        // article can hold a section, and name that meta key under imports in the manifest.
        return $own;
    }

    /**
     * @param  array<string, mixed>  $old
     *
     * @return list<string>
     */
    private function toDo(array $old, mixed $automation): array
    {
        $toDo = [];

        // Teme gap: temecms/teme#1773
        // Each automation rule names a term by its WordPress ID. The import gives the ID it became
        // here, but rules hold slugs. When a term can be read by its ID, save them with Rules::save().
        $rules = is_array($automation) ? count($automation) : 0;

        if ($rules > 0) {
            $toDo[] = $rules === 1 ? __('1 automation rule') : __(':count automation rules', ['count' => $rules]);
        }

        // Teme gap: temecms/teme#1774
        // An importer can't write `types` or `excluded`, a type and a term setting. When it can, add
        // both to the values above.
        if ((array) ($old['post_types'] ?? ['post']) !== ['post']) {
            $toDo[] = __('the content types');
        }

        if (! in_array($old['api_autosync_skip'] ?? '', ['', '[]', []], true)) {
            $toDo[] = __('the categories that are never sent');
        }

        return $toDo;
    }
}
