<?php

/**
 * The package as a whole: it enables on a real Teme, its settings save, and
 * its code keeps to the project's own rules.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\AppleNews\Options;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

/** @return list<string> every PHP file of the package, under these folders */
function phpFilesIn(string ...$folders): array
{
    $files = [];

    foreach ($folders as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
    }

    return $files;
}

it('enables, and keeps the settings a person saves', function (): void {
    $plugin = $this->plugin(dirname(__DIR__))->enable();
    $plugin->changeSettings(['channel_id' => 'chan-1', 'body_size' => 20]);
    $settings = app(SettingsReader::class);

    expect($settings->string(Options::GROUP, 'channel_id'))->toBe('chan-1')
        ->and($settings->int(Options::GROUP, 'body_size'))->toBe(20)
        ->and($settings->stringList(Options::GROUP, 'types'))->toBe(['post']);
});

it('opens every PHP file with the header, before strict types', function (): void {
    $missing = array_filter(phpFilesIn('src', 'tests', 'database'), function (string $file): bool {
        $header = explode('declare(strict_types=1);', (string) file_get_contents($file))[0];

        return ! str_starts_with($header, "<?php\n\n/**\n * ")
            || ! str_contains($header, ' * @package krafty-sprouts/apple-news')
            || preg_match('/ \* @since +\S+/', $header) !== 1
            || ! str_contains($header, ' * @license GPL-2.0-or-later');
    });

    expect(array_values($missing))->toBe([]);
});

it('says what every class and public member is for, and since when', function (): void {
    $bare = [];

    foreach (phpFilesIn('src') as $file) {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        foreach ($lines as $number => $line) {
            $member = preg_match('/^    (?:final )?(?:public|case) /', $line) === 1;

            if (! $member && preg_match('/^(?:final |abstract |readonly )*(?:class|interface|enum) /', $line) !== 1) {
                continue;
            }

            $above = $number - 1;
            $doc = '';

            while ($above >= 0 && preg_match('#^\s*(?:/\*\*|\*|\#\[)#', $lines[$above]) === 1) {
                $doc = $lines[$above--]."\n".$doc;
            }

            if (! str_contains($doc, '/**') || ! str_contains($doc, '@since')) {
                $bare[] = basename($file).':'.($number + 1);
            }
        }
    }

    expect($bare)->toBe([]);
});

it('marks in the code every gap in Teme it records, and records every one it marks', function (): void {
    $marked = [];

    foreach (phpFilesIn('src', 'tests') as $file) {
        preg_match_all('~// Teme gap: temecms/teme#(\d+)$~m', (string) file_get_contents($file), $found);
        array_push($marked, ...$found[1]);
    }

    preg_match_all('~^- Issue: temecms/teme#(\d+)$~m', (string) file_get_contents(dirname(__DIR__).'/FINDINGS.md'), $recorded);
    $marked = array_values(array_unique($marked));
    sort($marked);
    $open = $recorded[1];
    sort($open);

    expect($marked)->toBe($open)->not->toBe([]);
});
