<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Starbase\Installer;
use Mbolli\PhpVia\Starbase\Lock;

/** A Starbase server with sb-table, which renders sb-scroll and loads a library on first use, and sb-alert. */
function fakeStarbase(string $version, array $replace = []): Closure {
    $v = str_repeat($version, 12);
    $files = [
        "table@{$v}/table.bundle.min.js" => 'import{rocket as r}from"datastar";const l=()=>import("./vendor/lib.min.js")//' . $version,
        "table@{$v}/vendor/lib.min.js" => 'export default 1',
        "scroll@{$v}/scroll.bundle.min.js" => 'import{rocket}from"datastar"//' . $version,
        "alert@{$v}/alert.bundle.min.js" => 'import{rocket}from"datastar"//' . $version,
    ];
    $integrity = [];
    foreach ($files as $file => $body) {
        $integrity["https://sb.test/c/{$file}"] = 'sha384-' . base64_encode(hash('sha384', $body, true));
    }
    $urls = [
        'https://sb.test/components/button' => "<code>https://sb.test/c/@{$v}/autoloader.js</code>",
        "https://sb.test/c/@{$v}/autoloader.js" => "const modules = {\"sb-table\":\"../table@{$v}/table.bundle.min.js\",\"sb-scroll\":\"../scroll@{$v}/scroll.bundle.min.js\",\"sb-alert\":\"../alert@{$v}/alert.bundle.min.js\"}\nconst requires = {\"sb-table\":[\"sb-scroll\"]}\n",
        "https://sb.test/c/@{$v}/importmap.json" => json_encode(['integrity' => $integrity]),
        'https://sb.test/healthz' => "ok v1.0.0-3-gabcdef1\n",
        'https://raw.githubusercontent.com/zweiundeins/starbase/abcdef1/components/table/manifest.json' => '{"props":[{"name":"rowHeight","attribute":"row-height","type":"number"}]}',
    ];
    foreach ($files as $file => $body) {
        $urls["https://sb.test/c/{$file}"] = $body;
    }
    $urls = array_replace($urls, $replace);

    return static fn (string $url): ?string => $urls[$url] ?? null;
}

function starbaseInstaller(string $dir, Closure $fetch): Installer {
    return new Installer($dir, $fetch, static function (string $line): void {}, 'https://sb.test');
}

/** @return list<string> */
function starbaseFiles(string $dir): array {
    $files = [];
    if (is_dir($dir)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $files[] = substr((string) $file, strlen($dir) + 1);
        }
    }
    sort($files);

    return $files;
}

beforeEach(function (): void {
    $this->root = sys_get_temp_dir() . '/via-starbase-' . bin2hex(random_bytes(4));
    mkdir($this->root);
    $this->root = (string) realpath($this->root);
    $this->dir = $this->root . '/starbase';
});

afterEach(function (): void {
    foreach (array_reverse(starbaseFiles($this->root)) as $file) {
        is_dir($this->root . '/' . $file) ? rmdir($this->root . '/' . $file) : unlink($this->root . '/' . $file);
    }
    rmdir($this->root);
});

describe('via-starbase', function (): void {
    test('add installs a component with what it renders and loads', function (): void {
        starbaseInstaller($this->dir, fakeStarbase('a'))->add(['sb-table']);

        expect(starbaseFiles($this->dir))->toBe([
            'scroll@aaaaaaaaaaaa', 'scroll@aaaaaaaaaaaa/scroll.bundle.min.js', 'starbase.lock.json',
            'table@aaaaaaaaaaaa', 'table@aaaaaaaaaaaa/manifest.json', 'table@aaaaaaaaaaaa/table.bundle.min.js',
            'table@aaaaaaaaaaaa/vendor', 'table@aaaaaaaaaaaa/vendor/lib.min.js',
        ])
            ->and(Lock::read($this->dir)->requested)->toBe(['table'])
            ->and(Lock::read($this->dir)->properties($this->dir))->toBe(['sb-table' => ['rowHeight' => ['attribute' => 'row-height', 'type' => 'number', 'values' => []]]])
        ;
    });

    test('add keeps installed versions, update replaces them and deletes only their files', function (): void {
        starbaseInstaller($this->dir, fakeStarbase('a'))->add(['table']);
        file_put_contents($this->dir . '/table@aaaaaaaaaaaa/mine.txt', 'x');
        starbaseInstaller($this->dir, fakeStarbase('b'))->add(['alert']);
        expect(array_column(Lock::read($this->dir)->components, 'version'))->toBe(['bbbbbbbbbbbb', 'aaaaaaaaaaaa', 'aaaaaaaaaaaa']);

        starbaseInstaller($this->dir, fakeStarbase('b'))->update();
        expect(array_unique(array_column(Lock::read($this->dir)->components, 'version')))->toBe(['bbbbbbbbbbbb'])
            ->and(array_values(array_filter(starbaseFiles($this->dir), static fn (string $f): bool => str_contains($f, '@a'))))->toBe(['table@aaaaaaaaaaaa', 'table@aaaaaaaaaaaa/mine.txt'])
        ;
    });

    test('remove takes the components it rendered along, and refuses one another component renders', function (): void {
        $installer = starbaseInstaller($this->dir, fakeStarbase('a'));
        $installer->add(['table', 'alert']);
        expect(fn () => $installer->remove(['scroll']))->toThrow(RuntimeException::class, 'another component renders it');
        $installer->remove(['table']);

        expect(array_keys(Lock::read($this->dir)->components))->toBe(['alert']);
    });

    test('a file that does not match its hash installs nothing', function (): void {
        $fetch = fakeStarbase('a', ['https://sb.test/c/table@aaaaaaaaaaaa/vendor/lib.min.js' => 'changed']);

        expect(fn () => starbaseInstaller($this->dir, $fetch)->add(['table']))->toThrow(RuntimeException::class, 'does not match its hash')
            ->and(starbaseFiles($this->dir))->toBe([])
        ;
    });

    test('a misspelled component gets a suggestion', function (): void {
        expect(fn () => starbaseInstaller($this->dir, fakeStarbase('a'))->add(['tabel']))->toThrow(RuntimeException::class, "no component 'tabel', did you mean 'table'?");
    });
});

describe('Config::withStarbase()', function (): void {
    test('maps, pins, loads and caches the components, whatever the order of the settings', function (): void {
        starbaseInstaller($this->dir, fakeStarbase('a'))->add(['table']);
        $settings = (new Config())->withStarbase($this->dir)->withStaticDir($this->root)->withBasePath('/app')->freeze();
        $url = '/app/starbase/table@aaaaaaaaaaaa/';
        $tag = $settings->importMapTag('n0');

        expect($settings->datastarRocketEnabled)->toBeTrue()
            ->and($tag)->toContain('"sb-table":"' . $url . 'table.bundle.min.js"')
            ->and($tag)->toContain('"' . $url . 'vendor/lib.min.js":"sha384-')
            ->and($tag)->toMatch('#<script type="module" src="' . preg_quote($url, '#') . 'table\.bundle\.min\.js" integrity="sha384-[^"]+" nonce="n0"></script>#')
            ->and(substr_count($tag, '<script type="module"'))->toBe(2)
            ->and($settings->staticCacheControl($this->dir . '/table@aaaaaaaaaaaa/table.bundle.min.js', 'text/javascript'))->toContain('immutable')
            ->and($settings->staticCacheControl($this->dir . '/starbase.lock.json', 'application/json'))->not->toContain('immutable')
            ->and((new Config())->withStaticDir($this->root)->withStarbase($this->dir, load: false)->freeze()->importMapTag())->not->toContain('type="module"')
        ;
    });

    test('says what is wrong with the directory', function (): void {
        expect(fn () => (new Config())->withStarbase($this->root))->toThrow(InvalidArgumentException::class, 'via-starbase add');
        starbaseInstaller($this->dir, fakeStarbase('a'))->add(['alert']);
        expect(fn () => (new Config())->withStarbase($this->dir)->freeze())->toThrow(LogicException::class, 'withStaticDir()');

        file_put_contents($this->dir . '/starbase.lock.json', '{"from":"x","requested":[],"components":{"alert":{"version":"a","module":"../x.js","files":{"../x.js":"h"}}}}');
        expect(fn () => Lock::read($this->dir))->toThrow(InvalidArgumentException::class, "unexpected file '../x.js'");
    });
});
