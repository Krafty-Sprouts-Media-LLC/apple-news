<?php

/**
 * The table of rules.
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
use Illuminate\Support\Str;
use stdClass;

/**
 * The table of rules, always read in their order.
 *
 * @since 0.1.0
 */
final class Rules
{
    private const string TABLE = 'apple_news_rules';

    /**
     * Every rule, in order.
     *
     * @return list<Rule>
     *
     * @since 0.1.0
     */
    public static function all(): array
    {
        return array_values(DB::table(self::TABLE)->orderBy('position')->orderBy('id')->get()->map(self::rule(...))->all());
    }

    /**
     * One rule, or null when it is gone.
     *
     * @since 0.1.0
     */
    public static function get(string $id): ?Rule
    {
        $row = DB::table(self::TABLE)->where('id', $id)->first();

        return $row === null ? null : self::rule($row);
    }

    /**
     * Keeps a rule, a new one when $id is null, and answers its ID.
     *
     * @since 0.1.0
     */
    public static function save(?string $id, Rule $rule): string
    {
        $id ??= strtolower((string) Str::ulid());

        DB::table(self::TABLE)->updateOrInsert(['id' => $id], [
            'position' => $rule->position,
            'categories' => json_encode($rule->categories, JSON_THROW_ON_ERROR),
            'tags' => json_encode($rule->tags, JSON_THROW_ON_ERROR),
            'section' => $rule->section,
            'sponsored' => $rule->sponsored,
            'ai' => $rule->ai,
            'never' => $rule->never,
        ]);

        return $id;
    }

    /**
     * Deletes these rules.
     *
     * @param  list<string>  $ids
     *
     * @since 0.1.0
     */
    public static function delete(array $ids): void
    {
        DB::table(self::TABLE)->whereIn('id', $ids)->delete();
    }

    private static function rule(stdClass $row): Rule
    {
        return new Rule(
            (string) $row->id,
            (int) $row->position,
            json_decode((string) $row->categories, true, 4, JSON_THROW_ON_ERROR),
            json_decode((string) $row->tags, true, 4, JSON_THROW_ON_ERROR),
            $row->section,
            $row->sponsored === null ? null : (bool) $row->sponsored,
            $row->ai === null ? null : (bool) $row->ai,
            (bool) $row->never,
        );
    }
}
