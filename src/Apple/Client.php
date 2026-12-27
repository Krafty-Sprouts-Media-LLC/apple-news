<?php

/**
 * Apple's News API: the calls this plugin makes, and what each answer means.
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
use JsonException;
use KraftySprouts\AppleNews\Options;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\HttpAnswer;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Http\RequestFailed;

/**
 * The calls this plugin makes to Apple's News API. Every method throws
 * AppleRefused for a no, AppleBusy to wait, and AppleAway when what happened
 * isn't known.
 *
 * @see https://developer.apple.com/documentation/applenewsapi
 * @since 0.1.0
 */
final readonly class Client implements RemovesArticles
{
    /** Where the API is. @since 0.1.0 */
    public const string BASE = 'https://news-api.apple.com';

    /** The longest a request may take in an ordinary job. */
    private const int SECONDS = 10;

    /**
     * Takes Teme's way out and the settings that hold the key.
     *
     * @since 0.1.0
     */
    public function __construct(private OutboundHttp $http, private Options $options) {}

    /**
     * The channel's name.
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function channelName(): string
    {
        $data = $this->data($this->get('/channels/'.rawurlencode($this->options->channel())));

        return is_string($data['name'] ?? null) ? $data['name'] : $this->options->channel();
    }

    /**
     * The channel's sections.
     *
     * @return list<array{id: string, name: string, default: bool}>
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function sections(): array
    {
        $sections = [];

        foreach ($this->data($this->get('/channels/'.rawurlencode($this->options->channel()).'/sections')) as $section) {
            if (is_array($section) && is_string($section['id'] ?? null) && is_string($section['name'] ?? null)) {
                $sections[] = ['id' => $section['id'], 'name' => $section['name'], 'default' => ($section['isDefault'] ?? false) === true];
            }
        }

        return $sections;
    }

    /**
     * Puts a new article on the channel. Never ask twice when this throws
     * AppleAway: the first may have arrived.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $metadata
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function create(array $document, array $metadata): Answer
    {
        return $this->article($this->post('/channels/'.rawurlencode($this->options->channel()).'/articles', $document, $metadata));
    }

    /**
     * Replaces an article Apple holds. $revision is the one it has now.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $metadata
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function update(string $appleId, string $revision, array $document, array $metadata): Answer
    {
        return $this->article($this->post('/articles/'.rawurlencode($appleId), $document, ['revision' => $revision] + $metadata));
    }

    /**
     * What Apple says about an article now.
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function read(string $appleId): Answer
    {
        return $this->article($this->get('/articles/'.rawurlencode($appleId)));
    }

    /**
     * Removes an article. Refused until Teme can send the request.
     *
     * @throws AppleRefused
     *
     * @since 0.1.0
     */
    public function delete(string $appleId): void
    {
        // Teme gap: temecms/teme#1762
        // Apple removes an article only with DELETE /articles/{id}, and OutboundHttp has no DELETE.
        // When it does: send it signed like a GET, take 204 and NOT_FOUND as removed, let the rest throw.
        throw AppleRefused::because('CANNOT_DELETE', 0);
    }

    private function get(string $path): HttpAnswer
    {
        return $this->ask(fn (string $url): HttpAnswer => $this->http->get($url, [
            'Accept' => 'application/json',
            'Authorization' => $this->sign('GET', $url),
        ], self::SECONDS), $path);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $metadata
     */
    private function post(string $path, array $document, array $metadata): HttpAnswer
    {
        $boundary = bin2hex(random_bytes(16));
        $type = 'multipart/form-data; boundary='.$boundary;
        $body = Multipart::of($boundary, $document, $metadata);

        return $this->ask(fn (string $url): HttpAnswer => $this->http->postRaw($url, $body, $type, [
            'Accept' => 'application/json',
            'Authorization' => $this->sign('POST', $url, $type, $body),
        ], self::SECONDS), $path);
    }

    private function sign(string $method, string $url, string $type = '', string $body = ''): string
    {
        return Signer::header($method, $url, $this->options->keyId(), $this->options->secret(), new DateTimeImmutable, $type, $body);
    }

    /** @param  callable(string): HttpAnswer  $send */
    private function ask(callable $send, string $path): HttpAnswer
    {
        try {
            $answer = $send(self::BASE.$path);
        } catch (HostRefused) {
            throw AppleRefused::because('HOST', 0);
        } catch (RequestFailed|AnswerTooLarge) {
            // Teme gap: temecms/teme#1770
            // RequestFailed is the same whether the request left or not. When it says, a request that
            // never left can be told apart here, and a create tried again safely.
            throw new AppleAway(__('Apple News didn’t answer.'));
        }

        if ($answer->status === 429) {
            throw new AppleBusy(self::wait($answer));
        }

        if ($answer->status >= 400 && $answer->status < 500) {
            throw self::refusal($answer);
        }

        if ($answer->status < 200 || $answer->status >= 300) {
            throw new AppleAway(__('Apple News had a problem of its own.'));
        }

        return $answer;
    }

    /** @return array<array-key, mixed> */
    private function data(HttpAnswer $answer): array
    {
        try {
            $json = $answer->json();
        } catch (JsonException) {
            $json = null;
        }

        if (! is_array($json) || ! is_array($json['data'] ?? null)) {
            throw new AppleAway(__('Apple News gave an answer that can’t be read.'));
        }

        return $json['data'];
    }

    private function article(HttpAnswer $answer): Answer
    {
        $data = $this->data($answer);

        if (! is_string($data['id'] ?? null) || $data['id'] === '') {
            throw new AppleAway(__('Apple News gave an answer that can’t be read.'));
        }

        return new Answer(
            $data['id'],
            is_string($data['revision'] ?? null) ? $data['revision'] : '',
            is_string($data['state'] ?? null) ? $data['state'] : 'PROCESSING',
            is_string($data['shareUrl'] ?? null) ? $data['shareUrl'] : null,
            // 202: Apple optimized the article itself, and leaves updates out.
            $answer->status !== 202,
        );
    }

    /** The first of the errors Apple lists: its code, its own words and where it is. */
    private static function refusal(HttpAnswer $answer): AppleRefused
    {
        try {
            $json = $answer->json();
        } catch (JsonException) {
            $json = null;
        }

        $error = is_array($json) && is_array($json['errors'] ?? null) ? ($json['errors'][0] ?? null) : null;
        $error = is_array($error) ? $error : [];
        $path = is_array($error['keyPath'] ?? null) ? $error['keyPath'] : [];
        $code = $error['code'] ?? null;

        return AppleRefused::because(is_string($code) && $code !== '' ? $code : match ($answer->status) {
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            default => 'HTTP_'.$answer->status,
        }, $answer->status, is_string($error['message'] ?? null) ? $error['message'] : '', array_values(array_filter($path, fn (mixed $step): bool => is_string($step) || is_int($step))));
    }

    private static function wait(HttpAnswer $answer): int
    {
        foreach ($answer->headers as $name => $values) {
            if (strtolower((string) $name) === 'retry-after' && ctype_digit($values[0] ?? '')) {
                return max(1, min(86_400, (int) $values[0]));
            }
        }

        return 60;
    }
}
