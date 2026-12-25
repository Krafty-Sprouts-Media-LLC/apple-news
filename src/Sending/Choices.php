<?php

/**
 * What a person chose for one article, in the editor.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

/**
 * What a person chose for one article, in the editor's side panel. Teme
 * keeps these with the article and gives the published ones.
 *
 * @since next
 */
final readonly class Choices
{
    private function __construct(
        /** Whether the article says never. @since next */
        public bool $never,
        /** Whether the article says always. @since next */
        public bool $always,
        /** KIDS, GENERAL or MATURE, or null. @since next */
        public ?string $audience,
        /** Whether it is kept out of feeds. @since next */
        public bool $hidden,
        /** Whether it is marked as sponsored. @since next */
        public bool $sponsored,
        /** Whether only the channel's own people see it. @since next */
        public bool $preview,
        /** Whether it is marked as made with AI. @since next */
        public bool $ai,
    ) {}

    /**
     * The choices these values hold.
     *
     * @param  array<string, mixed>  $own  the plugin's own published values on the article
     *
     * @since next
     */
    public static function from(array $own): self
    {
        $audience = $own['audience'] ?? null;
        $ticked = fn (string $key): bool => ($own[$key] ?? false) === true;

        // Teme gap: temecms/teme#1764
        // The article's own section belongs here. A field on an article can't list the channel's
        // sections yet; when it can, add `section` to searchSection and let it win over the rules.
        return new self(
            ($own['send'] ?? '') === 'never',
            ($own['send'] ?? '') === 'always',
            in_array($audience, ['KIDS', 'GENERAL', 'MATURE'], true) ? $audience : null,
            $ticked('is_hidden'),
            $ticked('is_sponsored'),
            $ticked('is_preview'),
            $ticked('is_ai'),
        );
    }
}
