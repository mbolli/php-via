<?php

declare(strict_types=1);

/*
 * A broadcast does not render a page that has no stream: one a crawler loaded, or a tab between two streams.
 * The connect then renders everything the page missed, a component with unchanged signals and one nested in
 * it included.
 */

test('a broadcast skips a page without a stream, and the connect catches up', function (): void {
    $out = (string) shell_exec('timeout 30 ' . escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg(dirname(__DIR__) . '/Fixtures/unconnected_broadcast_server.php') . ' 2>&1');
    preg_match_all('/^([a-z_]+)=(\S*)$/m', $out, $m);

    // The digits stand for the page, its component and the nested one showing the new state.
    expect(array_combine($m[1], $m[2]))->toBe([
        'renders_without_stream' => '0',
        'on_connect' => '1,1,1',
        'page_while_connected' => '1',
        'on_reconnect' => '1,1,1',
        'nothing_missed' => '1,0,0',
    ], $out);
});
