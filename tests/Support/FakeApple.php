<?php

/**
 * A stand-in for Apple's News API: it keeps the articles it is given, checks
 * they are signed, and answers as Apple's documentation says.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Tests\Support;

use Teme\Testing\FakeOutbound;
use Teme\Testing\SentRequest;

/** Apple News, for tests. */
final class FakeApple
{
    public const array SETTINGS = ['channel_id' => 'c-1', 'key_id' => 'k-1', 'key_secret' => 'bm90LWEtcmVhbC1zZWNyZXQ='];

    /** @var array<string, array{revision: int, state: string, refuse?: array{int, string}}> by Apple ID */
    public array $articles = [];

    /** @var list<array{article: array<string, mixed>, metadata: array<string, mixed>}> */
    public array $creates = [];

    /** @var list<array{article: array<string, mixed>, metadata: array<string, mixed>}> */
    public array $updates = [];

    /** @var list<int|array{0: int, 1: string, 2?: string, 3?: list<string|int>}> what the next creates and updates get instead: a status, or one with Apple's code */
    public array $next = [];

    public function __construct(FakeOutbound $outbound)
    {
        $outbound->answerWith('news-api.apple.com', fn (SentRequest $request): array => $this->answer($request));
    }

    /** @return array{status: int, body?: array<string, mixed>|string} */
    private function answer(SentRequest $request): array
    {
        if (! str_starts_with((string) (array_change_key_case($request->headers)['authorization'][0] ?? ''), 'HHMAC; key=k-1; signature=')) {
            return $this->no(401, 'UNAUTHORIZED');
        }

        $path = (string) parse_url($request->url, PHP_URL_PATH);

        if ($request->method === 'GET') {
            return match ($path) {
                '/channels/c-1' => ['status' => 200, 'body' => ['data' => ['id' => 'c-1', 'name' => 'The Daily']]],
                '/channels/c-1/sections' => ['status' => 200, 'body' => ['data' => [['id' => 's-1', 'name' => 'News', 'isDefault' => true], ['id' => 's-2', 'name' => 'Sport', 'isDefault' => false]]]],
                default => $this->show(basename($path), 200),
            };
        }

        $create = $path === '/channels/c-1/articles';
        $parts = self::parts($request->body);
        $create ? $this->creates[] = $parts : $this->updates[] = $parts;
        $instead = array_shift($this->next);

        if (is_array($instead)) {
            return $this->no(...$instead);
        }
        if ($instead === 429 || $instead === 503) {
            return ['status' => $instead, 'body' => ''];
        }
        if ($create) {
            $id = 'a-'.(count($this->articles) + 1);
            $this->articles[$id] = ['revision' => 1, 'state' => 'PROCESSING'];

            return $this->show($id, 201);
        }

        $id = basename($path);

        if (isset($this->articles[$id])) {
            $this->articles[$id]['revision']++;
        }

        return $this->show($id, $instead ?? 200);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private function show(string $id, int $status): array
    {
        $article = $this->articles[$id] ?? null;

        if (isset($article['refuse'])) {
            return $this->no(...$article['refuse']);
        }

        return $article === null ? $this->no(404, 'NOT_FOUND') : ['status' => $status, 'body' => ['data' => [
            'id' => $id, 'revision' => 'r-'.$article['revision'], 'state' => $article['state'], 'shareUrl' => 'https://apple.news/'.$id,
        ]]];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private function no(int $status, string $code, ?string $message = null, ?array $path = null): array
    {
        return ['status' => $status, 'body' => ['errors' => [array_filter(['code' => $code, 'message' => $message, 'keyPath' => $path])]]];
    }

    /** @return array{article: array<string, mixed>, metadata: array<string, mixed>} */
    private static function parts(string $body): array
    {
        preg_match('/name=metadata\r\n\r\n(.*?)\r\n--/s', $body, $metadata);
        preg_match('/filename=article\.json\r\n\r\n(.*?)\r\n--/s', $body, $article);

        return ['article' => json_decode($article[1], true), 'metadata' => json_decode($metadata[1], true)['data']];
    }
}
