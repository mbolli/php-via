<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Starbase\Lock;
use PhpVia\Website\Twig\CodeRuntime;

// The Starbase components via-starbase installed in the website's public/vendor/starbase, and the copy button of its {% code %} blocks.

$websiteAutoload = dirname(__DIR__, 2) . '/website/vendor/autoload.php';

if (!is_file($websiteAutoload)) {
    test('website Starbase components (website dependencies not installed)')
        ->skip('website/vendor/autoload.php missing, run composer install in website/ to enable')
    ;

    return;
}

require_once $websiteAutoload;

describe('The installed Starbase components', function (): void {
    test('every file has the bytes of its hash', function (): void {
        $dir = dirname(__DIR__, 2) . '/website/public/vendor/starbase';
        $lock = Lock::read($dir);

        expect(array_keys($lock->components))->toBe(['copy-button', 'odometer', 'qr-code']);
        foreach ($lock->components as $component) {
            foreach ($component['files'] as $file => $hash) {
                expect('sha384-' . base64_encode((string) hash_file('sha384', $dir . '/' . $file, true)))->toBe($hash);
            }
        }
        expect(array_keys($lock->properties($dir)))->toBe(['sb-copy-button', 'sb-odometer', 'sb-qr-code']);
    });

    test('pages can import them by tag', function (): void {
        $public = dirname(__DIR__, 2) . '/website/public';
        $map = (new Config())->withStaticDir($public)->withStarbase($public . '/vendor/starbase', load: false)->getImportMap();

        expect(array_keys($map['imports']))->toBe(['datastar', 'sb-copy-button', 'sb-odometer', 'sb-qr-code']);
    });
});

describe('Code blocks', function (): void {
    test('a block gets a copy button with the code as written', function (): void {
        $html = (new CodeRuntime())->highlight("echo '<b>';\n{-old();-}\n{+new();+}", 'php');

        expect($html)->toStartWith('<div class="code-block"><pre data-lang="php"><code>')
            ->and($html)->toEndWith('</code></pre><sb-copy-button value="echo &#039;&lt;b&gt;&#039;;' . "\n" . 'new();" label="Copy the code"></sb-copy-button></div>')
        ;
    });

    test('a deletion goes with the line it fills, an addition keeps its text, other braces stay', function (string $code, string $plain): void {
        expect(CodeRuntime::plain($code))->toBe($plain);
    })->with([
        'whole lines' => ["a\n{-    b\n    c-}\n{+    d+}\ne", "a\n    d\ne"],
        'inside a line' => ['f({-1-}{+2+})', 'f(2)'],
        'two deletions on a line' => ["{-a-} keep {-b-}\nnext", " keep \nnext"],
        'no marks' => ['$a = [1, -2]; fn() => {$x}', '$a = [1, -2]; fn() => {$x}'],
    ]);
});
