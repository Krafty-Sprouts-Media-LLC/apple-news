<?php

/**
 * Reads the plugin's settings, each time they are needed, so a saved change
 * counts at once.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews;

use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsReader;

/**
 * The plugin's settings, by what they mean. Never read while the plugin
 * starts: Teme hasn't registered them yet then.
 *
 * @since 0.1.0
 */
final readonly class Options
{
    /** The settings group Teme keeps them under. @since 0.1.0 */
    public const string GROUP = 'plugin.apple-news';

    /**
     * Takes Teme's two doors to settings: one for values, one for secrets.
     *
     * @since 0.1.0
     */
    public function __construct(private SettingsReader $settings, private SecretReader $secrets) {}

    /**
     * Whether a channel and a key are filled in.
     *
     * @since 0.1.0
     */
    public function ready(): bool
    {
        return $this->channel() !== '' && $this->keyId() !== '' && $this->secret() !== '';
    }

    /**
     * The channel's ID.
     *
     * @since 0.1.0
     */
    public function channel(): string
    {
        return trim($this->settings->string(self::GROUP, 'channel_id'));
    }

    /**
     * The API key's ID.
     *
     * @since 0.1.0
     */
    public function keyId(): string
    {
        return trim($this->settings->string(self::GROUP, 'key_id'));
    }

    /**
     * The API key's secret, or '' while none is saved. Never log it.
     *
     * @since 0.1.0
     */
    public function secret(): string
    {
        return (string) $this->secrets->secret(self::GROUP, 'key_secret');
    }

    /**
     * The content types that go to Apple News.
     *
     * @return list<string>
     *
     * @since 0.1.0
     */
    public function types(): array
    {
        return $this->settings->stringList(self::GROUP, 'types');
    }

    /**
     * Whether this content type goes to Apple News.
     *
     * @since 0.1.0
     */
    public function covers(string $type): bool
    {
        return in_array($type, $this->types(), true);
    }

    /**
     * The slugs of the categories that never go.
     *
     * @return list<string>
     *
     * @since 0.1.0
     */
    public function excluded(): array
    {
        return $this->settings->stringList(self::GROUP, 'excluded');
    }

    /**
     * Whether a newly published article is sent by itself.
     *
     * @since 0.1.0
     */
    public function sendsNew(): bool
    {
        return $this->settings->bool(self::GROUP, 'send_new');
    }

    /**
     * Whether a changed article is updated by itself.
     *
     * @since 0.1.0
     */
    public function sendsUpdates(): bool
    {
        return $this->settings->bool(self::GROUP, 'send_updates');
    }

    /**
     * Whether an article taken down here is removed from Apple News by itself.
     *
     * @since 0.1.0
     */
    public function removes(): bool
    {
        return $this->settings->bool(self::GROUP, 'send_removals');
    }

    /**
     * Whether an article is held back when part of it can't be sent.
     *
     * @since 0.1.0
     */
    public function holdsIncomplete(): bool
    {
        return $this->settings->string(self::GROUP, 'unsendable') === 'hold';
    }

    /**
     * Every setting but the secret, by key, for the article's look.
     *
     * @return array<string, mixed>
     *
     * @since 0.1.0
     */
    public function all(): array
    {
        return $this->settings->group(self::GROUP);
    }
}
