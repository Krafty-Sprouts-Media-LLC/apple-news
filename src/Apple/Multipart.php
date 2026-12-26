<?php

/**
 * Builds the body of a request that carries an article.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

/**
 * Builds the multipart body Apple expects. The plugin writes it itself,
 * because the signature covers its exact bytes.
 *
 * @since 0.1.0
 */
final class Multipart
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * The body: the metadata in one part, the article in the other.
     *
     * @param  array<string, mixed>  $document  Apple News Format
     * @param  array<string, mixed>  $metadata  what goes under `data`
     *
     * @since 0.1.0
     */
    public static function of(string $boundary, array $document, array $metadata): string
    {
        // An empty list would be sent as [], and Apple wants an object.
        $about = json_encode(['data' => (object) $metadata], self::JSON);

        return "--{$boundary}\r\n"
            ."Content-Type: application/json\r\nContent-Disposition: form-data; name=metadata\r\n\r\n{$about}\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: application/json\r\nContent-Disposition: form-data; name=article.json; filename=article.json\r\n\r\n"
            .json_encode($document, self::JSON)."\r\n--{$boundary}--\r\n";
    }
}
