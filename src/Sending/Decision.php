<?php

/**
 * Whether an article goes to Apple News, and with what.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Rule;

/**
 * Whether an article goes to Apple News, and with what: its own choices
 * first, then the rules in their order, then the settings.
 *
 * @since 0.1.0
 */
final readonly class Decision
{
    /** @param  array<string, mixed>  $metadata */
    private function __construct(
        /** Whether it goes. @since 0.1.0 */
        public bool $send,
        /** Why it doesn't, or ''. @since 0.1.0 */
        public string $why,
        /** @var array<string, mixed> what Apple is told beside the article. @since 0.1.0 */
        public array $metadata,
        /** Whether readers are told it was made with AI. @since 0.1.0 */
        public bool $ai,
    ) {}

    /**
     * Works it out for one article.
     *
     * @param  array<string, list<string>>  $terms  its published terms' slugs, by taxonomy
     * @param  list<Rule>  $rules  in their order
     * @param  string|null  $defaultSection  the channel's own, when known
     *
     * @since 0.1.0
     */
    public static function of(Choices $choices, array $terms, array $rules, Options $options, ?string $defaultSection): self
    {
        $matching = array_values(array_filter($rules, fn (Rule $rule): bool => $rule->matches($terms)));
        $why = self::whyNot($choices, $terms, $matching, $options);
        $sections = array_values(array_unique(array_filter(array_map(fn (Rule $rule): ?string => $rule->section, $matching))));

        // Apple keeps whatever an update leaves out, so an article that lost its section is put
        // back in the channel's own, and yes-or-no choices are always said.
        if ($sections === [] && $defaultSection !== null) {
            // Teme gap: temecms/teme#1769
            // A setting could name another section for these articles, once a settings select can
            // list the channel's sections. Read it here, before the channel's default.
            $sections = [$defaultSection];
        }

        $metadata = [
            'isHidden' => $choices->hidden,
            'isPreview' => $choices->preview,
            'isSponsored' => $choices->sponsored || self::first($matching, 'sponsored'),
        ];

        if ($choices->audience !== null) {
            $metadata['maturityRating'] = $choices->audience;
        }

        if ($sections !== []) {
            $metadata['links'] = ['sections' => array_map(fn (string $id): string => Client::BASE.'/sections/'.$id, $sections)];
        }

        return new self($why === '', $why, $metadata, $choices->ai || self::first($matching, 'ai'));
    }

    /**
     * @param  array<string, list<string>>  $terms
     * @param  list<Rule>  $matching
     */
    private static function whyNot(Choices $choices, array $terms, array $matching, Options $options): string
    {
        return match (true) {
            $choices->always => '',
            $choices->never => __('The article says never.'),
            array_intersect($options->excluded(), $terms['category'] ?? []) !== [] => __('One of its categories is never sent.'),
            array_any($matching, fn (Rule $rule): bool => $rule->never) => __('A rule says never.'),
            default => '',
        };
    }

    /** @param  list<Rule>  $matching */
    private static function first(array $matching, string $what): bool
    {
        foreach ($matching as $rule) {
            if ($rule->{$what} !== null) {
                return $rule->{$what};
            }
        }

        return false;
    }
}
