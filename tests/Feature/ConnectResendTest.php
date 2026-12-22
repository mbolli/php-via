<?php

declare(strict_types=1);

use Mbolli\PhpVia\Rendering\LoadedPages;

/*
 * A stream that connects sends the view only when its tab may show something else: a tab that got nothing but
 * signals since the page loaded still shows the document.
 */

test('a connect leaves out the HTML its tab already shows', function (): void {
    $out = (string) shell_exec('timeout 30 ' . escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg(dirname(__DIR__) . '/Fixtures/connect_resend_server.php') . ' 2>&1');
    preg_match_all('/^([a-z_]+)=(\S*)$/m', $out, $m);

    // Whether the stream sent HTML, and 1 for the event that confirms the connection.
    expect(array_combine($m[1], $m[2]))->toBe([
        'after_load' => 'none,1',
        'again' => 'none,1',
        'after_signal' => 'none,1',
        'changed_while_away' => 'html,1',
        'after_html' => 'html,1',
        'component_changed_before_connect' => 'html,1',
        'changed_and_back' => 'html,1',
        'after_script' => 'html,1',
        'document_after_load' => 'none,1',
        'document_changed' => 'html,1',
    ], $out);
});

test('loaded pages are kept up to a size, the newest longest', function (): void {
    $pages = new LoadedPages(10);
    $pages->add('a', 'aaaa');
    $pages->add('b', 'bbbb');
    $pages->add('c', 'cccc');

    expect($pages->take('a'))->toBeNull();
    expect($pages->take('b'))->toBe('bbbb');
    expect($pages->take('b'))->toBeNull();

    $pages->add('big', str_repeat('x', 11));
    expect($pages->take('big'))->toBeNull();
    $pages->add('d', 'dddd');
    expect($pages->take('d'))->toBe('dddd');
});
