<?php

declare(strict_types=1);

/*
 * The docs, the README, llms-full.txt and the website's examples must not tell readers to call what 0.14 and
 * 0.15 removed. The upgrade guide and llms-full.txt's upgrade section name it as what to replace.
 */

const REMOVED_NAMES = [
    'config', 'getContextsByScope', 'onStart', 'onShutdown', 'getRenderStats', 'onDisconnect', 'OnDisconnect', 'renderString', 'text',
    'withTracing', 'withTracingWrites', 'withTraceBufferSize', 'withSsePollIntervalMs', 'getDevMode', 'withGcInterval',
    'withContextCleanupDelay', 'withContextConnectTimeout', 'withContextReconnectTimeout', 'withContextRevivalWindow',
    'withBroadcastCoalescing',
];

/**
 * @return array<string, string> contents by path relative to the repository
 */
function readerFacingFiles(): array {
    $root = dirname(__DIR__, 2);
    $paths = [
        'README.md',
        'website/public/llms.txt',
        'website/public/llms-full.txt',
        ...array_map(static fn (string $p): string => substr($p, strlen($root) + 1), [
            ...(glob($root . '/website/templates/docs/*.twig') ?: []),
            ...(glob($root . '/website/templates/examples/*.twig') ?: []),
            ...(glob($root . '/website/src/Examples/*.php') ?: []),
        ]),
    ];

    $files = [];
    foreach ($paths as $path) {
        if ($path === 'website/templates/docs/upgrading.html.twig') {
            continue;
        }
        $files[$path] = (string) file_get_contents($root . '/' . $path);
    }
    $files['website/public/llms-full.txt'] = (string) preg_replace('/^## Upgrading$.*?^---$/ms', '', $files['website/public/llms-full.txt']);

    return $files;
}

test('the docs name nothing that 0.14 or 0.15 removed', function (): void {
    $found = [];
    foreach (readerFacingFiles() as $path => $content) {
        foreach (REMOVED_NAMES as $name) {
            // A lowercase name such as text() is an ordinary word, so only a call of it counts.
            $pattern = preg_match('/[A-Z]/', $name) === 1
                ? '/\b' . $name . '\b/'
                : '/(->|::|<code>|`)' . $name . '\(/';
            if (preg_match($pattern, $content) === 1) {
                $found[] = "{$path}: {$name}";
            }
        }
    }

    expect($found)->toBe([]);
});
