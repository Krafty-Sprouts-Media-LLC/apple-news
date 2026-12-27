<?php

/**
 * Writes the small set of HTML tags Apple News accepts, from Teme's document.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

/**
 * Writes the words of a Teme document as the HTML Apple News accepts. Apple
 * refuses a whole article for one tag it doesn't allow, so nothing is ever
 * copied as markup: the tags are this class's own, and every word is escaped.
 *
 * @see https://developer.apple.com/documentation/applenews/using-html-with-apple-news-format
 * @since 0.1.0
 */
final readonly class Html
{
    /** Teme's marks that Apple has a tag for; the words of the others stay, plain. */
    private const array TAGS = ['bold' => 'strong', 'italic' => 'em', 'strike' => 's', 'code' => 'code', 'subscript' => 'sub', 'superscript' => 'sup'];

    /**
     * Takes what turns stored links into addresses.
     *
     * @since 0.1.0
     */
    public function __construct(private LinkAddresses $links) {}

    /**
     * Text made safe to stand in Apple's HTML, in or out of an attribute.
     *
     * @since 0.1.0
     */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Whether HTML holds nothing to read: only spaces, of any kind, and line
     * breaks. Apple refuses a whole article for one component like that.
     *
     * @since 0.1.1
     */
    public static function blank(string $html): bool
    {
        return preg_match('/^[\s\p{Z}\x{200B}-\x{200D}\x{2060}\x{FEFF}]*$/u', strip_tags($html)) === 1;
    }

    /**
     * Words with their marks and links, and no block around them.
     *
     * @param  array<array-key, mixed>  $nodes
     *
     * @since 0.1.0
     */
    public function inline(array $nodes): string
    {
        $html = '';

        foreach ($nodes as $node) {
            $html .= match ($node['type'] ?? null) {
                'text' => $this->text($node),
                'hardBreak' => '<br>',
                default => $this->inline((array) ($node['content'] ?? [])),
            };
        }

        return $html;
    }

    /**
     * Paragraphs, lists, quotes and code, one after another. An empty
     * paragraph is only spacing on the site, so it is left out.
     *
     * @param  array<array-key, mixed>  $nodes
     *
     * @since 0.1.0
     */
    public function flow(array $nodes): string
    {
        $html = '';

        foreach ($nodes as $node) {
            $content = (array) ($node['content'] ?? []);
            $html .= match ($node['type'] ?? null) {
                'paragraph' => self::wrap('p', $this->inline($content)),
                'heading' => self::wrap('p', self::wrap('strong', $this->inline($content))),
                'bulletList' => self::wrap('ul', $this->items($content)),
                'orderedList' => self::wrap('ol', $this->items($content)),
                'taskList' => self::wrap('ul', $this->items($content, true)),
                'blockquote' => self::wrap('blockquote', $this->flow($content)),
                'codeBlock' => $this->code($this->plain($content)),
                default => '',
            };
        }

        return $html;
    }

    /**
     * What a card holds as prose: a string, or a small document of its own.
     *
     * @since 0.1.0
     */
    public function prose(mixed $prose): string
    {
        if (is_string($prose)) {
            return self::wrap('p', self::lines($prose));
        }

        return is_array($prose) ? $this->flow((array) ($prose['content'] ?? [])) : '';
    }

    /**
     * Blocks as one run of words with breaks between, for places that hold no
     * paragraphs: a list item, a table cell, a caption.
     *
     * @param  array<array-key, mixed>  $nodes
     *
     * @since 0.1.0
     */
    public function tight(array $nodes): string
    {
        $html = '';
        $afterWords = false;

        foreach ($nodes as $node) {
            $words = ($node['type'] ?? null) === 'paragraph';
            $piece = $words ? $this->inline((array) ($node['content'] ?? [])) : $this->flow([$node]);

            if (self::blank($piece)) {
                continue;
            }

            $html .= ($words && $afterWords ? '<br>' : '').$piece;
            $afterWords = $words;
        }

        return $html;
    }

    /**
     * A caption, as a string or a one-line document.
     *
     * @since 0.1.0
     */
    public function caption(mixed $caption): string
    {
        if (is_string($caption)) {
            return self::blank(self::escape($caption)) ? '' : self::lines($caption);
        }

        return is_array($caption) ? $this->tight((array) ($caption['content'] ?? [])) : '';
    }

    /**
     * A listing, exactly as written, or nothing when it is blank.
     *
     * @since 0.1.0
     */
    public function code(string $code): string
    {
        return self::blank(self::escape($code)) ? '' : '<pre><code>'.self::escape($code).'</code></pre>';
    }

    /**
     * Plain text with its line breaks kept.
     *
     * @since 0.1.0
     */
    public static function lines(string $text): string
    {
        return str_replace(["\r\n", "\n"], '<br>', self::escape(trim($text)));
    }

    /**
     * Something in a tag, or nothing when there is nothing to read in it.
     *
     * @since 0.1.0
     * @since 0.1.1 Takes spaces and line breaks alone for nothing.
     */
    public static function wrap(string $tag, string $html): string
    {
        return self::blank($html) ? '' : "<{$tag}>{$html}</{$tag}>";
    }

    /** @param  array<array-key, mixed>  $items */
    private function items(array $items, bool $ticks = false): string
    {
        $html = '';

        foreach ($items as $item) {
            $words = $this->tight((array) ($item['content'] ?? []));
            // Apple has no checkbox, so the tick is a character.
            $tick = ! $ticks ? '' : (($item['attrs']['checked'] ?? false) === true ? '☑ ' : '☐ ');
            $html .= self::blank($words) ? '' : "<li>{$tick}{$words}</li>";
        }

        return $html;
    }

    /** @param  array<string, mixed>  $node */
    private function text(array $node): string
    {
        $html = self::escape((string) ($node['text'] ?? ''));

        // A bold or linked space is still the space between two words, and nothing more.
        if (self::blank($html)) {
            return $html;
        }

        $address = null;

        foreach ((array) ($node['marks'] ?? []) as $mark) {
            $type = $mark['type'] ?? '';

            if ($type === 'link') {
                $address = $this->links->of((string) ($mark['attrs']['href'] ?? ''));
            } elseif (isset(self::TAGS[$type])) {
                $html = self::wrap(self::TAGS[$type], $html);
            }
        }

        return $address === null ? $html : '<a href="'.self::escape($address).'">'.$html.'</a>';
    }

    /** @param  array<array-key, mixed>  $nodes */
    private function plain(array $nodes): string
    {
        return implode('', array_map(
            fn (mixed $node): string => ($node['type'] ?? null) === 'hardBreak' ? "\n" : (string) ($node['text'] ?? ''),
            $nodes,
        ));
    }
}
