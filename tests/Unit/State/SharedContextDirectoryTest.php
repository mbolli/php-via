<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\State\SharedContextDirectory;

/** @return array{route: string, params: array<string, string>, sessionId: null|string, expiresAt: int} */
function directoryRecord(int $expiresAt): array {
    return ['route' => '/docs', 'params' => [], 'sessionId' => 's', 'expiresAt' => $expiresAt];
}

/** Fill a directory with live records until it refuses one, and return how many it took. */
function fillDirectory(SharedContextDirectory $directory): int {
    for ($i = 0; $i < 100_000; ++$i) {
        try {
            $directory->put("/docs_/live{$i}", directoryRecord(time() + 3600));
        } catch (OverflowException) {
            return $i;
        }
    }

    throw new RuntimeException('the directory never filled up');
}

describe('SharedContextDirectory', function (): void {
    test('a full table reports OverflowException rather than OpenSwoole\'s own error', function (): void {
        $directory = new SharedContextDirectory(maxRows: 16);

        expect(fillDirectory($directory))->toBeGreaterThan(0);
    });

    test('a table full of expired records makes room for a new one', function (): void {
        $directory = new SharedContextDirectory(maxRows: 16);
        for ($i = 0; $i < 400; ++$i) {
            $directory->put("/docs_/old{$i}", directoryRecord(time() - 1));
        }

        $directory->put('/docs_/new', directoryRecord(time() + 60));

        expect($directory->get('/docs_/new'))->not->toBeNull()
            ->and($directory->count())->toBeLessThan(400)
        ;
    });

    test('registering a context with a full directory does not throw', function (): void {
        $app = createVia();
        $directory = new SharedContextDirectory(maxRows: 16);
        fillDirectory($directory);
        $app->getApp()->setContextDirectory($directory);

        $ctx = new Context('/docs_/late', '/docs', $app, null, 's');
        $app->getApp()->registerContext($ctx);

        expect($app->getApp()->getContext('/docs_/late'))->toBe($ctx);
    });

    test('tab state needs a live row, and a put of the record keeps it', function (): void {
        $directory = new SharedContextDirectory(maxRows: 16);
        $set = static fn (array $state): array => ['' => ['k' => serialize(1)]];

        expect($directory->changeState('/docs_/none', $set, '"k"'))->toBeFalse()
            ->and($directory->getState('/docs_/none'))->toBeNull()
        ;

        $directory->put('/docs_/a', directoryRecord(time() + 60));
        expect($directory->changeState('/docs_/a', $set, '"k"'))->toBeTrue();
        $directory->put('/docs_/a', directoryRecord(time() + 120));

        expect($directory->getState('/docs_/a'))->toBe(['' => ['k' => serialize(1)]]);
    });

    test('an expired row has no tab state', function (): void {
        $directory = new SharedContextDirectory(maxRows: 16);
        $directory->put('/docs_/old', directoryRecord(time() - 1));

        expect($directory->changeState('/docs_/old', static fn (array $state): array => ['' => ['k' => 'x']], '"k"'))->toBeFalse()
            ->and($directory->getState('/docs_/old'))->toBeNull()
        ;
    });

    test('a page that never had a stream leaves no record once half the table is taken', function (): void {
        $app = createVia();
        $directory = new SharedContextDirectory(maxRows: 64);
        $app->getApp()->setContextDirectory($directory);
        $load = static function (string $id) use ($app): Context {
            $context = new Context($id, '/x', $app);
            $app->getApp()->registerContext($context, asHome: true);

            return $context;
        };

        $load('early');
        $app->getApp()->destroyContext('early');
        expect($directory->get('early'))->not->toBeNull('with room, a tab that connects late is still rebuilt');

        for ($i = 0; $i < 32; ++$i) {
            $directory->put("other{$i}", ['route' => '/x', 'params' => [], 'sessionId' => null, 'expiresAt' => time() + 60]);
        }
        $load('crawler');
        $load('tab')->getPatchManager()->recreatePatchChannel();
        $load('moved');
        $directory->claimHome('moved', [7, 7], true, null, static fn (): bool => true);
        foreach (['crawler', 'tab', 'moved'] as $id) {
            $app->getApp()->destroyContext($id);
        }

        expect($directory->get('crawler'))->toBeNull()
            ->and($directory->get('tab'))->not->toBeNull()
            ->and($directory->get('moved'))->not->toBeNull('its tab streams from another worker')
        ;
    });

    test('with revival off, a page load writes a row with its home only, and destroying the context drops it', function (): void {
        $app = createVia((new Config())->withContextTimeouts(revivalWindowMs: 0));
        $directory = new SharedContextDirectory(maxRows: 16);
        $app->getApp()->setContextDirectory($directory);

        $app->getApp()->registerContext(new Context('/docs_/a', '/docs', $app, null, 's'), asHome: true);
        $rows = $directory->count();
        $home = $directory->home('/docs_/a');
        $record = $directory->get('/docs_/a');
        $app->getApp()->destroyContext('/docs_/a');

        expect($rows)->toBe(1)
            ->and($home)->toBe($app->getApp()->workerIdentity())
            ->and($record)->toBeNull()
            ->and($directory->count())->toBe(0)
        ;
    });
});
