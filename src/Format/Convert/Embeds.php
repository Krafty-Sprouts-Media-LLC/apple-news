<?php

/**
 * Videos and posts from other services.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format\Convert;

use KraftySprouts\AppleNews\Format\Blocks;
use KraftySprouts\AppleNews\Format\Converter;
use KraftySprouts\AppleNews\Format\Html;
use KraftySprouts\AppleNews\Format\LeftOut;

/**
 * Videos and posts from other services. Apple shows a few of them itself;
 * any other becomes a link, so readers can still reach it.
 *
 * @since 0.1.0
 */
final readonly class Embeds implements Converter
{
    /** Each address Apple can show: its component, and the address Apple wants, with the pieces matched. */
    private const array KNOWN = [
        '~^https?://(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)([\w-]{6,20})(?:[?&#/]|$)~i' => ['embedwebvideo', 'https://www.youtube.com/embed/$1'],
        '~^https?://youtu\.be/([\w-]{6,20})(?:[?#/]|$)~i' => ['embedwebvideo', 'https://www.youtube.com/embed/$1'],
        '~^https?://(?:www\.)?vimeo\.com/(?:video/)?(\d+)(?:[?#/]|$)~i' => ['embedwebvideo', 'https://player.vimeo.com/video/$1'],
        '~^https?://player\.vimeo\.com/video/(\d+)(?:[?#/]|$)~i' => ['embedwebvideo', 'https://player.vimeo.com/video/$1'],
        '~^https?://(?:www\.)?(?:dailymotion\.com/(?:embed/)?video|dai\.ly)/([a-z0-9]+)(?:[?#_/]|$)~i' => ['embedwebvideo', 'https://geo.dailymotion.com/player.html?video=$1'],
        '~^https?://(?:www\.|mobile\.)?(twitter|x)\.com/(\w+)/status/(\d+)(?:[?#/]|$)~i' => ['tweet', 'https://$1.com/$2/status/$3'],
        '~^https?://(?:www\.)?instagram\.com/(?:[\w.]+/)?(p|tv|reel)/([\w-]+)(?:[?#/]|$)~i' => ['instagram', 'https://www.instagram.com/$1/$2/'],
        '~^https?://(?:www\.|m\.)?tiktok\.com/(@[\w.]+)/video/(\d+)(?:[?#/]|$)~i' => ['tiktok', 'https://www.tiktok.com/$1/video/$2'],
        '~^https?://(?:www\.|m\.)?facebook\.com/((?:[\w.-]+/(?:posts|videos)|reel)/[\w-]+)(?:[?#/]|$)~i' => ['facebook_post', 'https://www.facebook.com/$1'],
    ];

    /**
     * The embed card.
     *
     * @since 0.1.0
     */
    public function types(): array
    {
        return ['embed'];
    }

    /**
     * The service's own component, or a link.
     *
     * @since 0.1.0
     */
    public function convert(array $node, LeftOut $leftOut): array
    {
        $url = trim((string) ($node['attrs']['url'] ?? ''));

        foreach (self::KNOWN as $pattern => [$role, $address]) {
            if (preg_match($pattern, $url, $match) === 1) {
                $address = strtr($address, ['$1' => $match[1], '$2' => $match[2] ?? '', '$3' => $match[3] ?? '']);

                return [['role' => $role, 'URL' => $address, 'layout' => $role === 'embedwebvideo' ? 'media' : 'text']];
            }
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || preg_match('~^https?://~i', $url) !== 1) {
            return [];
        }

        $title = trim((string) ($node['attrs']['title'] ?? ''));

        return [Blocks::body('<p><a href="'.Html::escape($url).'">'.Html::escape($title === '' ? $host : $title).'</a></p>')];
    }
}
