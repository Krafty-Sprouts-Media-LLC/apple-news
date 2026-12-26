<?php

/**
 * What an article is filed under, as published.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ReadRefused;

/**
 * What an article is filed under, as published.
 *
 * @since 0.1.0
 */
final readonly class Facts
{
    /**
     * Takes Teme's door to an article's working copy.
     *
     * @since 0.1.0
     */
    public function __construct(private ContentReader $content) {}

    /**
     * The published version's terms, as slugs by taxonomy, or null when they
     * can't be known: the article then isn't sent, because a category that
     * keeps it off Apple News might be among them.
     *
     * @return array<string, list<string>>|null
     *
     * @since 0.1.0
     */
    public function terms(string $itemId, string $publishedRevisionId, string $personId): ?array
    {
        try {
            $draft = $this->content->draft($itemId, $personId);
        } catch (ReadRefused) {
            return null;
        }

        // Teme gap: temecms/teme#1766
        // Only the working copy's terms can be read, and they are the published ones only while the
        // two are the same version. When Teme gives a published article's terms, read those instead.
        return $draft->revisionId === $publishedRevisionId ? $draft->terms : null;
    }
}
