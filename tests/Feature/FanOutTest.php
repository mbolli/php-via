<?php

declare(strict_types=1);

/*
 * One sync reaches the client as one write, so its patches are compressed once, and a broadcast to many
 * tabs lets the worker's other coroutines run in between. Fixtures/fan_out_cases.php runs each case with
 * real Channels in a process of its own.
 */

/** @return array<string, mixed> */
function fanOutCase(string $case): array {
    $out = trim((string) shell_exec(
        'timeout 30 ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/Fixtures/fan_out_cases.php')
        . ' ' . escapeshellarg($case) . ' 2>&1'
    ));
    $lines = explode("\n", $out);
    $data = json_decode((string) end($lines), true);
    expect($data)->toBeArray($out)->not->toHaveKey('error', $out);

    return $data;
}

describe('one frame per sync', function (): void {
    test('the view and the signals of a sync are one queue entry', function (): void {
        $r = fanOutCase('frame');

        expect($r['sync'])->toBe(['elements', 'signals', null])
            ->and($r['component'])->toBe(['elements', 'signals', null])
            ->and($r['script'])->toBe(['script:view', null, 'elements', 'signals', null])
        ;
    });

    test('a frame that could not be sent goes back whole, and a reconnect drops a half-read one', function (): void {
        $r = fanOutCase('returned');

        expect($r['queue'])->toBe(['elements', 'signals', null, 'script:later', null])
            ->and($r['rest_after_reconnect'])->toBe([])
        ;
    });

    test('a full queue drops the oldest frame, not a script', function (): void {
        $r = fanOutCase('evicted');

        expect($r['entries'])->toBe(50)
            ->and($r['scripts'])->toBe(1)
            ->and(json_encode($r['last']))->toContain('60')
        ;
    });

    test('the stream writes a sync once and acknowledges its signals', function (): void {
        expect(fanOutCase('writes'))->toBe(['writes' => 1, 'events' => 2, 'signals_resent' => false]);
    });
});

describe('a broadcast that takes long', function (): void {
    test('lets other coroutines run, and renders each tab once', function (): void {
        $r = fanOutCase('pause');

        // 40 tabs at 3 ms each block for 120 ms without a pause.
        expect($r['stall_ms'])->toBeLessThan(60)
            ->and($r['renders'])->toBe(40)
        ;
    });

    test('ends with the last state in every open tab when a broadcast arrives meanwhile', function (): void {
        $r = fanOutCase('change');

        expect($r['seen_at_change'])->toBeLessThan(39)
            ->and($r['last'])->toBe([2])
            ->and($r['tabs'])->toBe(39)
            ->and($r['closed_rendered'])->toBeFalse()
        ;
    });

    test('flushBroadcasts() is done when it returns and does not pause', function (): void {
        expect(fanOutCase('flush'))->toBe(['rendered' => 40, 'ticks' => 0]);
    });
});
