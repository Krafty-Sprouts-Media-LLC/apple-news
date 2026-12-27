<?php

/**
 * Talking to Apple News: the signature, the parts of a request, and what each
 * of Apple's answers becomes.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Apple\Multipart;
use KraftySprouts\AppleNews\Apple\Signer;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Tests\Support\Plain;
use Teme\Contracts\Http\HttpAnswer;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Http\RequestFailed;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/Plain.php';

uses(TemeTestCase::class);

// 'not-a-real-secret' in base64. The expected signatures were worked out with openssl, not with this code.
const TEST_SECRET = 'bm90LWEtcmVhbC1zZWNyZXQ=';

/** A client whose requests get this answer, or throw this. */
function appleAnswering(int|Throwable $status, string|array $body = '', array $headers = [], string $secret = TEST_SECRET): Client
{
    $http = Mockery::mock(OutboundHttp::class);
    $reply = $status instanceof Throwable ? $status : new HttpAnswer($status, is_array($body) ? json_encode($body) : $body, $headers);

    foreach (['get', 'postRaw'] as $method) {
        $call = $http->shouldReceive($method);
        $reply instanceof Throwable ? $call->andThrow($reply) : $call->andReturn($reply);
    }

    return new Client($http, new Options(Plain::settings(), Plain::secrets($secret)));
}

/** What the call threw, or null. */
function thrownBy(Closure $call): ?Throwable
{
    try {
        $call();
    } catch (Throwable $thrown) {
        return $thrown;
    }

    return null;
}

it('signs a GET and a POST as Apple works them out', function (): void {
    $at = new DateTimeImmutable('2026-12-25T15:20:00+01:00');

    expect(Signer::header('GET', 'https://news-api.apple.com/channels/c-1', 'k-1', TEST_SECRET, $at))
        ->toBe('HHMAC; key=k-1; signature=+vFNXCMLfLbnXPVXI8GXrZreJoV0ZH4kXM8yPQhDuAw=; date=2026-12-25T14:20:00Z')
        ->and(Signer::header('POST', 'https://news-api.apple.com/articles/a-1', 'k-1', TEST_SECRET, $at, 'multipart/form-data; boundary=b', 'body'))
        ->toBe('HHMAC; key=k-1; signature=xYyyWm50K1S3/UkI4MzL1K9Yr3cd70dbSAhaH7h21ks=; date=2026-12-25T14:20:00Z');
});

it('forgives spaces and line breaks around a pasted secret, and refuses one that is not a secret', function (): void {
    $at = new DateTimeImmutable('2026-12-25T14:20:00Z');

    expect(Signer::header('GET', 'https://news-api.apple.com/channels/c-1', 'k-1', ' '.TEST_SECRET."\r\n", $at))->toContain('+vFNXCMLfLbnXPVXI8GXrZreJoV0ZH4kXM8yPQhDuAw=')
        ->and(fn () => Signer::header('GET', 'https://x', 'k-1', 'not base64!', $at))->toThrow(AppleRefused::class);
});

it('puts the metadata and the article in their own parts', function (): void {
    $body = Multipart::of('bound', ['title' => 'Café'], ['isHidden' => true]);

    expect($body)->toStartWith("--bound\r\n")->toEndWith("--bound--\r\n")
        ->toContain("Content-Disposition: form-data; name=metadata\r\n")
        ->toContain('{"data":{"isHidden":true}}')
        ->toContain("Content-Disposition: form-data; name=article.json; filename=article.json\r\n")
        ->toContain('{"title":"Café"}');
});

it('reads what Apple says about an article it took', function (int $status, bool $applied): void {
    $answer = appleAnswering($status, ['data' => ['id' => 'a-1', 'revision' => 'r-1', 'state' => 'PROCESSING', 'shareUrl' => 'https://apple.news/A1']])
        ->update('a-1', 'r-0', ['title' => 'x'], []);

    expect([$answer->id, $answer->revision, $answer->state, $answer->address, $answer->applied])
        ->toBe(['a-1', 'r-1', 'PROCESSING', 'https://apple.news/A1', $applied]);
})->with(['taken' => [200, true], 'created' => [201, true], 'not applied' => [202, false]]);

it('says why Apple refused, in words, with its code', function (int $status, string $code): void {
    $thrown = thrownBy(fn () => appleAnswering($status, ['errors' => [['code' => $code]]])->create(['title' => 'x'], []));

    expect($thrown)->toBeInstanceOf(AppleRefused::class)
        ->and($thrown->reason)->toBe($code)
        ->and($thrown->getMessage())->not->toBe('')->not->toContain(TEST_SECRET);
})->with([[400, 'WRONG_REVISION'], [409, 'WRONG_REVISION'], [404, 'NOT_FOUND'], [401, 'UNAUTHORIZED'], [403, 'WRONG_SIGNATURE'], [409, 'DUPLICATE_ARTICLE_FOUND'], [400, 'SOMETHING_NEW']]);

it('hears how long to wait', function (array $headers, int $seconds): void {
    $thrown = thrownBy(fn () => appleAnswering(429, '', $headers)->read('a-1'));

    expect($thrown)->toBeInstanceOf(AppleBusy::class)->and($thrown->seconds)->toBe($seconds);
})->with([[['Retry-After' => ['90']], 90], [['retry-after' => ['999999']], 86400], [[], 60]]);

it('takes anything it cannot read for no answer', function (int|Throwable $status, string $body): void {
    expect(fn () => appleAnswering($status, $body)->create(['title' => 'x'], []))->toThrow(AppleAway::class);
})->with([
    'a server error' => [503, ''], 'a web page' => [200, '<html>Hello</html>'], 'nothing' => [200, ''],
    'an article with no ID' => [201, '{"data":{}}'], 'no answer' => [new RequestFailed('timed out'), ''],
]);

it('lists the channel’s sections', function (): void {
    $sections = appleAnswering(200, ['data' => [['id' => 's-1', 'name' => 'News', 'isDefault' => true], ['id' => 's-2', 'name' => 'Sport']]])->sections();

    expect($sections)->toBe([['id' => 's-1', 'name' => 'News', 'default' => true], ['id' => 's-2', 'name' => 'Sport', 'default' => false]]);
});

it('keeps the secret out of the trace of what it throws', function (): void {
    $thrown = thrownBy(fn () => Signer::header('GET', 'https://x', 'k-1', 'not base64 secret!', new DateTimeImmutable));

    expect(json_encode(array_map(fn (array $frame): array => array_filter($frame['args'] ?? [], is_string(...)), $thrown->getTrace())))->not->toContain('not base64');
});

it('passes on what Apple says is wrong, and where', function (): void {
    $thrown = thrownBy(fn () => appleAnswering(400, ['errors' => [
        ['code' => 'INVALID_DOCUMENT', 'keyPath' => ['components', 3, 'text'], 'value' => '', 'message' => '"text" was "" should be not (null or an empty string)'],
    ]])->create(['title' => 'x'], []));

    expect($thrown->reason)->toBe('INVALID_DOCUMENT')
        ->and($thrown->getMessage())->toContain('"text" was "" should be not (null or an empty string)')
        ->and($thrown->path)->toBe(['components', 3, 'text']);
});

it('still has words when Apple gives only a code, or a shape it never used before', function (mixed $body): void {
    expect(thrownBy(fn () => appleAnswering(400, $body)->create(['title' => 'x'], []))->getMessage())->toContain('refused');
})->with([[['errors' => [['code' => 'INVALID_DOCUMENT']]]], [['errors' => 'no']], [['errors' => [['code' => 'ODD', 'message' => ['x'], 'keyPath' => 'y']]]], ['']]);
