<?php

/**
 * Whether Apple took the key the last time it was asked.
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
 * Whether Apple took the key the last time it was asked. Teme asks on every
 * admin page, so it is one row, read by its key.
 *
 * @since 0.1.0
 */
final class Connection
{
    private const string TABLE = 'apple_news_connection';

    /**
     * Why Apple refused the connection, or null when nothing is known to be wrong.
     *
     * @since 0.1.0
     */
    public static function refused(): ?string
    {
        return DB::table(self::TABLE)->where('id', 1)->value('refused');
    }

    /**
     * Keeps why Apple refused it, and answers whether that is news.
     *
     * @since 0.1.0
     */
    public static function refuse(string $why): bool
    {
        $news = self::refused() === null;
        DB::table(self::TABLE)->updateOrInsert(['id' => 1], ['refused' => mb_substr($why, 0, 500)]);

        return $news;
    }

    /**
     * A request worked, so the key is right.
     *
     * @since 0.1.0
     */
    public static function works(): void
    {
        DB::table(self::TABLE)->whereNotNull('refused')->update(['refused' => null]);
    }
}
