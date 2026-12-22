<?php

declare(strict_types=1);

test('offload() runs in a task worker while the worker answers, and a blocked worker is reported', function (): void {
    $out = (string) shell_exec('timeout 30 ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/Fixtures/offload_server.php') . ' 2>&1');
    preg_match_all('/^([a-z_]+)=(.*)$/m', $out, $m);
    $r = array_combine($m[1], $m[2]);

    expect($r)->toHaveKey('errors', message: $out)
        ->and((int) $r['fast_ms'])->toBeLessThan(200, $out)
        ->and($r['other_process'])->toBe('1')
        ->and($r['bytes'])->toBe('300000')
        ->and($r['text'])->toBe('abc')
        ->and($r['errors'])->toContain('offload(Job::fail) failed', 'no data', 'no answer within 0.1 s', 'InvalidArgumentException')
        ->and(substr_count($out, 'started='))->toBe(1, 'onWorkerStart must not run in the task worker: ' . $out)
        ->and(substr_count($out, 'stopped='))->toBe(1, $out)
        ->and(substr_count($out, 'The worker was blocked'))->toBe(1, $out)
        ->and($out)->toContain('page /block')
    ;
});
