<?php

/**
 * One rule: what articles in some categories or tags get on Apple News.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Store;

/**
 * One rule. An article matches when it is in any of its categories or tags.
 *
 * @since 0.1.0
 */
final readonly class Rule
{
    /**
     * Holds one rule.
     *
     * @param  int  $position  the lower goes first
     * @param  list<string>  $categories  slugs
     * @param  list<string>  $tags  slugs
     * @param  string|null  $section  a section's ID, or null for none
     * @param  bool|null  $sponsored  null when the rule doesn't say
     * @param  bool|null  $ai  null when the rule doesn't say
     *
     * @since 0.1.0
     */
    public function __construct(
        public string $id,
        public int $position,
        public array $categories,
        public array $tags,
        public ?string $section,
        public ?bool $sponsored,
        public ?bool $ai,
        public bool $never,
    ) {}

    /**
     * Whether an article filed under these terms matches.
     *
     * @param  array<string, list<string>>  $terms  slugs by taxonomy
     *
     * @since 0.1.0
     */
    public function matches(array $terms): bool
    {
        return array_intersect($this->categories, $terms['category'] ?? []) !== []
            || array_intersect($this->tags, $terms['tag'] ?? []) !== [];
    }
}
