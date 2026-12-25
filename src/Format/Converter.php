<?php

/**
 * One kind of article block, and how it becomes Apple's.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * Turns some of Teme's block types into Apple News components. A new block
 * type needs only a new converter, named in Blocks.
 *
 * @since next
 */
interface Converter
{
    /**
     * The block types it takes.
     *
     * @return list<string>
     *
     * @since next
     */
    public function types(): array;

    /**
     * The components one block becomes; none when it is empty or can't be
     * sent, and then it notes what was left out.
     *
     * @param  array<string, mixed>  $node
     *
     * @return list<array<string, mixed>>
     *
     * @since next
     */
    public function convert(array $node, LeftOut $leftOut): array;
}
