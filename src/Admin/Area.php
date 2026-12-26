<?php

/**
 * The plugin's own area: every article on Apple News, and the rules.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Admin;

use DateTimeZone;
use KraftySprouts\AppleNews\Store\Article;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\Rule;
use KraftySprouts\AppleNews\Store\Rules;
use KraftySprouts\AppleNews\Store\Sections;
use KraftySprouts\AppleNews\Store\State;
use LogicException;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\OffersFieldChoices;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Lists\Cell;

/**
 * The plugin's own area. Teme draws it and lets in only the people who may
 * manage Apple News; this answers with what is kept.
 *
 * @since 0.1.0
 */
final readonly class Area implements OffersFieldChoices, PluginArea
{
    /** The states a person has something to do about. */
    private const array ATTENTION = [State::Refused, State::NotSure, State::StillThere, State::TakenDown];

    /**
     * How many articles are live, on their way, and in need of someone.
     *
     * @since 0.1.0
     */
    public function figures(string $page, string $block, AreaContext $context): array
    {
        $counts = Articles::counts();
        $of = fn (State ...$states): Figure => Figure::number(array_sum(array_map(fn (State $state): int => $counts[$state->value] ?? 0, $states)));

        return ['live' => $of(State::Live, State::NotUpdated), 'processing' => $of(State::Processing), 'attention' => $of(...self::ATTENTION)];
    }

    /**
     * The area has no chart.
     *
     * @since 0.1.0
     */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        throw new LogicException('The area declares no chart.');
    }

    /**
     * One page of articles, or every rule.
     *
     * @since 0.1.0
     */
    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        if ($record === 'rules') {
            $rules = Rules::all();
            $shown = array_slice($rules, ($query->page - 1) * $query->perPage, $query->perPage);
            $sections = Sections::all();

            return new RowPage(array_map(fn (Rule $rule): Row => new Row($rule->id, [
                'for' => Cell::text(implode(', ', [...$rule->categories, ...$rule->tags])),
                'does' => Cell::text(self::does($rule, $sections)),
                'position' => Cell::number($rule->position),
            ]), $shown), count($rules));
        }

        [$articles, $total] = Articles::page($query->page, $query->perPage, $query->search, State::tryFrom($query->filters['state'] ?? ''));

        return new RowPage(array_map(fn (Article $article): Row => new Row($article->itemId, [
            'title' => Cell::text($article->title),
            'state' => Cell::badge(Standing::short($article->state), Standing::tone($article->state)),
            'why' => Cell::text((string) $article->reason),
        ] + ($article->address === null ? [] : ['address' => Cell::link(__('Open'), $article->address)]),
            $article->appleId === null ? ['remove-row'] : [],
        ), $articles), $total);
    }

    /**
     * One article's standing, or one rule's values.
     *
     * @since 0.1.0
     */
    public function values(string $record, string $id, AreaContext $context): ?array
    {
        if ($record === 'rules') {
            $rule = Rules::get($id);

            return $rule === null ? null : [
                'position' => $rule->position,
                'categories' => $rule->categories,
                'tags' => $rule->tags,
                'section' => $rule->section ?? '',
                'sponsored' => self::word($rule->sponsored),
                'ai' => self::word($rule->ai),
                'never' => $rule->never,
            ];
        }

        $article = Articles::get($id);

        return $article === null ? null : [
            'title' => $article->title,
            'state' => Standing::sentence($article),
            'why' => (string) $article->reason,
            'address' => (string) $article->address,
            'left_out' => implode("\n", $article->leftOut),
            'sent' => $article->sentAt?->setTimezone(new DateTimeZone($context->timezone))->format('Y-m-d H:i') ?? '',
        ];
    }

    /**
     * Keeps a rule.
     *
     * @throws WriteRefused for a rule that covers nothing, or does nothing
     *
     * @since 0.1.0
     */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        $slugs = fn (string $key): array => array_values(array_filter((array) ($values[$key] ?? []), is_string(...)));
        $section = (string) ($values['section'] ?? '');
        $rule = new Rule('', (int) ($values['position'] ?? 10), $slugs('categories'), $slugs('tags'), $section === '' ? null : $section, self::decided($values['sponsored'] ?? null), self::decided($values['ai'] ?? null), ($values['never'] ?? false) === true);

        if ($rule->categories === [] && $rule->tags === []) {
            throw new WriteRefused(__('Choose at least one category or tag the rule is for.'));
        }

        if ($rule->section === null && $rule->sponsored === null && $rule->ai === null && ! $rule->never) {
            throw new WriteRefused(__('Choose what these articles get: a section, or one of the choices under it.'));
        }

        return new Saved(Rules::save($id, $rule));
    }

    /**
     * Deletes rules, the one thing a rule's row offers beside Edit.
     *
     * @since 0.1.0
     */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        if ($record !== 'rules' || $action !== 'delete' || $ids === []) {
            throw new WriteRefused(__('That isn’t offered here.'));
        }

        Rules::delete($ids);

        return new Saved($ids[0]);
    }

    /**
     * The channel's sections, as the last connection check brought them.
     *
     * @since 0.1.0
     */
    public function fieldChoices(string $form, string $field): array
    {
        $choices = [new FieldChoice('', __('No section'))];

        foreach (Sections::all() as $id => $name) {
            $choices[] = new FieldChoice((string) $id, $name);
        }

        // Teme takes 50 at most.
        return array_slice($choices, 0, 50);
    }

    /** @param  array<string, string>  $sections */
    private static function does(Rule $rule, array $sections): string
    {
        return implode(' · ', array_filter([
            $rule->never ? __('Never sent') : '',
            $rule->section === null ? '' : ($sections[$rule->section] ?? __('A section that is gone')),
            match ($rule->sponsored) {
                true => __('Sponsored'), false => __('Not sponsored'), null => ''
            },
            match ($rule->ai) {
                true => __('Made with AI'), false => __('Not made with AI'), null => ''
            },
        ]));
    }

    private static function word(?bool $decided): string
    {
        return match ($decided) {
            true => 'yes', false => 'no', null => 'unset'
        };
    }

    private static function decided(mixed $word): ?bool
    {
        return match ($word) {
            'yes' => true, 'no' => false, default => null
        };
    }
}
