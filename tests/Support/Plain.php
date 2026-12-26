<?php

/**
 * Plain stand-ins for Teme's settings doors, for tests that need no site.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Tests\Support;

use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsReader;

/** Settings and a secret, given as arrays. */
final class Plain
{
    /** @param  array<string, mixed>  $values */
    public static function settings(array $values = []): SettingsReader
    {
        return new readonly class($values + ['channel_id' => 'c-1', 'key_id' => 'k-1', 'types' => ['post'], 'excluded' => [], 'send_new' => true, 'send_updates' => true, 'send_removals' => true, 'unsendable' => 'send']) implements SettingsReader
        {
            /** @param  array<string, mixed>  $values */
            public function __construct(private array $values) {}

            public function group(string $group): array
            {
                return $this->values;
            }

            public function get(string $group, string $key): mixed
            {
                return $this->values[$key] ?? null;
            }

            public function string(string $group, string $key): string
            {
                return (string) $this->get($group, $key);
            }

            public function int(string $group, string $key): int
            {
                return (int) $this->get($group, $key);
            }

            public function bool(string $group, string $key): bool
            {
                return (bool) $this->get($group, $key);
            }

            public function stringList(string $group, string $key): array
            {
                return (array) $this->get($group, $key);
            }
        };
    }

    public static function secrets(string $secret): SecretReader
    {
        return new readonly class($secret) implements SecretReader
        {
            public function __construct(private string $secret) {}

            public function secret(string $group, string $key): string
            {
                return $this->secret;
            }
        };
    }
}
