<?php

declare(strict_types=1);

use Mbolli\PhpVia\Support\BlockedWorkerWatch;

/** @return array{BlockedWorkerWatch, ArrayObject<int, string>, Closure(int): int} */
function blockedWatch(): array {
    $log = new ArrayObject();
    $watch = new BlockedWorkerWatch(100, static function (string $m) use ($log): void { $log[] = $m; });
    $ms = static fn (int $ms): int => 1_000_000_000_000 + $ms * 1_000_000;
    $watch->tick($ms(0));

    return [$watch, $log, $ms];
}

test('a late tick names the action that held the worker, not one that only waited', function (): void {
    [$watch, $log, $ms] = blockedWatch();
    $watch->begin('action waiting', $ms(1));
    $key = $watch->begin('action report', $ms(10));
    $watch->end($key, $ms(130));
    $watch->tick($ms(130));

    expect($log)->toHaveCount(1)
        ->and($log[0])->toContain('about 120 ms', 'action report')->not->toContain('action waiting')
    ;
});

test('an action that computed and then waits is named while it runs', function (): void {
    [$watch, $log, $ms] = blockedWatch();
    $watch->begin('action export', $ms(1));
    $watch->tick($ms(260));

    expect($log)->toHaveCount(1)->and($log[0])->toContain('about 210 ms', 'action export');
});

test('waiting and short work are not reported', function (): void {
    [$watch, $log, $ms] = blockedWatch();
    $key = $watch->begin('action slow query', $ms(1));
    for ($t = 50; $t <= 500; $t += 50) {
        $watch->tick($ms($t));
    }
    $watch->end($key, $ms(510));
    $watch->tick($ms(590));

    expect($log)->toHaveCount(0);
});

test('the same code is reported once a minute', function (): void {
    [$watch, $log, $ms] = blockedWatch();
    foreach ([1_000, 30_000, 62_000] as $t) {
        $watch->tick($ms($t - 200));
        $before = count($log);
        $watch->end($watch->begin('action report', $ms($t - 190)), $ms($t));
        $watch->tick($ms($t));
        $seen[] = count(array_filter((array) $log, static fn (string $m): bool => str_contains($m, 'action report')));
    }

    expect($seen)->toBe([1, 1, 2]);
});
