<?php

/**
 * The Apple News column in the content lists.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Admin;

use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRows;

/**
 * The Apple News column in the content lists, read in one query a page.
 *
 * @since next
 */
final readonly class StateColumn implements ListColumn
{
    /**
     * A pill for each article that was sent or refused; the rest stay empty.
     *
     * @since next
     */
    public function cells(ListRows $rows): array
    {
        $cells = [];

        foreach (Articles::getMany($rows->ids()) as $itemId => $article) {
            if ($article->state !== State::NotSent) {
                $cells[$itemId] = Cell::badge(Standing::short($article->state), Standing::tone($article->state));
            }
        }

        return $cells;
    }
}
