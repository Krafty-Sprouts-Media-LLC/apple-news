<?php

/**
 * The channel's sections, as Apple last listed them.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

use Illuminate\Support\Facades\DB;

/**
 * The channel's sections, kept so a form can name them without asking Apple.
 *
 * @since 0.1.0
 */
final class Sections
{
    private const string TABLE = 'apple_news_sections';

    /**
     * Keeps this list in place of the last one.
     *
     * @param  list<array{id: string, name: string, default: bool}>  $sections
     *
     * @since 0.1.0
     */
    public static function replace(array $sections): void
    {
        DB::transaction(function () use ($sections): void {
            DB::table(self::TABLE)->delete();

            foreach ($sections as $section) {
                DB::table(self::TABLE)->insert(['id' => $section['id'], 'name' => mb_substr($section['name'], 0, 200), 'is_default' => $section['default']]);
            }
        });
    }

    /**
     * The sections' names by ID, the channel's default first.
     *
     * @return array<string, string>
     *
     * @since 0.1.0
     */
    public static function all(): array
    {
        return DB::table(self::TABLE)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * The ID of the channel's own default section, or null until it is known.
     *
     * @since 0.1.0
     */
    public static function default(): ?string
    {
        return DB::table(self::TABLE)->where('is_default', true)->value('id');
    }
}
