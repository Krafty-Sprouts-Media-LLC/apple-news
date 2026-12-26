<?php

/**
 * Signs requests to Apple News with the channel's API key.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

use DateTimeImmutable;
use DateTimeZone;
use SensitiveParameter;

/**
 * Signs requests as Apple's security model says (HHMAC): the method, the
 * address, the date and, for a POST, the content type and the exact body,
 * hashed with the key's secret.
 *
 * @see https://developer.apple.com/documentation/applenews/about-the-apple-news-security-model
 * @since 0.1.0
 */
final class Signer
{
    /**
     * The Authorization header for one request.
     *
     * @throws AppleRefused when the secret isn't one Apple could have given
     *
     * @since 0.1.0
     */
    public static function header(string $method, string $url, string $keyId, #[SensitiveParameter] string $secret, DateTimeImmutable $at, string $contentType = '', string $body = ''): string
    {
        // Apple shows the secret in base64, and hashes with what it stands for.
        $key = base64_decode(trim($secret), true);

        if ($key === false || $key === '') {
            throw AppleRefused::because('BAD_SECRET', 0);
        }

        $date = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $signature = base64_encode(hash_hmac('sha256', $method.$url.$date.$contentType.$body, $key, true));

        return "HHMAC; key={$keyId}; signature={$signature}; date={$date}";
    }
}
