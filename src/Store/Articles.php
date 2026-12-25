<?php

/**
 * The table of articles and where each stands, with a lock for each.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The table of articles and where each stands. Only this folder uses
 * Laravel's query builder, so a new Laravel touches one place.
 *
 * @since next
 */
final class Articles
{
    private const string TABLE = 'apple_news_articles';

    /** What to keep once Apple has no copy any more. @since next */
    public const array GONE = ['apple_id' => null, 'revision' => null, 'address' => null, 'checksum' => null, 'left_out' => []];

    /**
     * What is kept about an article, or null when nothing is.
     *
     * @since next
     */
    public static function get(string $itemId): ?Article
    {
        return self::getMany([$itemId])[$itemId] ?? null;
    }

    /**
     * What is kept about these articles, by item ID, in one query.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, Article>
     *
     * @since next
     */
    public static function getMany(array $itemIds): array
    {
        $articles = [];

        foreach (DB::table(self::TABLE)->whereIn('item_id', $itemIds)->get() as $row) {
            $articles[(string) $row->item_id] = self::article($row);
        }

        return $articles;
    }

    /**
     * Whether some article already stands for this one at Apple.
     *
     * @since next
     */
    public static function hasAppleId(string $appleId): bool
    {
        return DB::table(self::TABLE)->where('apple_id', $appleId)->exists();
    }

    /**
     * Keeps these values about an article, leaving the rest as they are.
     *
     * @param  array<string, mixed>  $values  by column
     *
     * @since next
     */
    public static function change(string $itemId, array $values): void
    {
        if (($values['state'] ?? null) instanceof State) {
            $values['state'] = $values['state']->value;
        }

        foreach (['title' => 512, 'reason' => 500] as $column => $most) {
            if (is_string($values[$column] ?? null)) {
                $values[$column] = mb_substr($values[$column], 0, $most);
            }
        }

        if (array_key_exists('left_out', $values)) {
            $values['left_out'] = json_encode($values['left_out'], JSON_THROW_ON_ERROR);
        }

        DB::table(self::TABLE)->updateOrInsert(['item_id' => $itemId], $values + ['updated_at' => now()]);
    }

    /**
     * Takes an article's lock and answers its token, or null while another
     * job holds it. One conditional UPDATE, so two workers can't both win; it
     * expires, so a worker that was killed never blocks an article for good.
     *
     * @since next
     */
    public static function lock(string $itemId, int $seconds = 120): ?string
    {
        $token = bin2hex(random_bytes(16));
        DB::table(self::TABLE)->insertOrIgnore(['item_id' => $itemId, 'updated_at' => now()]);

        $won = DB::table(self::TABLE)->where('item_id', $itemId)
            ->where(fn (Builder $query): Builder => $query->whereNull('locked_until')->orWhere('locked_until', '<', now()))
            ->update(['lock_token' => $token, 'locked_until' => now()->addSeconds($seconds)]);

        return $won === 1 ? $token : null;
    }

    /**
     * Gives an article's lock back; a token that no longer holds it does nothing.
     *
     * @since next
     */
    public static function unlock(string $itemId, string $token): void
    {
        DB::table(self::TABLE)->where('item_id', $itemId)->where('lock_token', $token)
            ->update(['lock_token' => null, 'locked_until' => null]);
    }

    /**
     * Whether Apple refused the key, and no request has worked since.
     *
     * @since next
     */
    public static function keyRefused(): bool
    {
        return DB::table(self::TABLE)->where('key_refused', true)->exists();
    }

    /**
     * A request worked, so the key is right.
     *
     * @since next
     */
    public static function clearKeyRefused(): void
    {
        DB::table(self::TABLE)->where('key_refused', true)->update(['key_refused' => false]);
    }

    /**
     * The articles Apple hadn't finished with, sent no longer ago than a day.
     *
     * @return list<Article>
     *
     * @since next
     */
    public static function processing(int $most): array
    {
        return self::articles(DB::table(self::TABLE)->where('state', State::Processing->value)
            ->whereNotNull('apple_id')->where('sent_at', '>', now()->subDay())->orderBy('updated_at')->limit($most));
    }

    /**
     * One page of the articles that were sent or refused, newest first, and
     * how many there are in all.
     *
     * @return array{list<Article>, int}
     *
     * @since next
     */
    public static function page(int $page, int $perPage, string $search, ?State $state): array
    {
        // A row made only to hold a lock says nothing to anyone yet.
        $query = DB::table(self::TABLE)->where(fn (Builder $q): Builder => $q->where('state', '!=', State::NotSent->value)->orWhere('was_sent', true));

        if ($state !== null) {
            $query->where('state', $state->value);
        }

        if ($search !== '') {
            $query->where('title', 'ilike', '%'.addcslashes($search, '%_\\').'%');
        }

        $total = $query->count();

        return [self::articles($query->orderByDesc('updated_at')->orderBy('item_id')->forPage($page, $perPage)), $total];
    }

    /**
     * How many articles stand in each state, by the state's value.
     *
     * @return array<string, int>
     *
     * @since next
     */
    public static function counts(): array
    {
        return DB::table(self::TABLE)->groupBy('state')->selectRaw('state, count(*) as how_many')
            ->pluck('how_many', 'state')->map(fn (mixed $count): int => (int) $count)->all();
    }

    /** @return list<Article> */
    private static function articles(Builder $query): array
    {
        return array_values($query->get()->map(self::article(...))->all());
    }

    private static function article(stdClass $row): Article
    {
        return new Article(
            (string) $row->item_id,
            (string) $row->title,
            $row->apple_id,
            $row->revision,
            $row->address,
            State::from((string) $row->state),
            $row->reason,
            $row->left_out === null ? [] : json_decode((string) $row->left_out, true, 8, JSON_THROW_ON_ERROR),
            $row->checksum,
            (bool) $row->was_sent,
            (bool) $row->removed_by_hand,
            $row->creating_at !== null,
            $row->sent_at === null ? null : new DateTimeImmutable((string) $row->sent_at),
        );
    }
}
