<?php

declare(strict_types=1);

use OpenSwoole\Http\Server;

/** The long-running server for Slim and Symfony, one request at a time per worker, as Octane does for Laravel. */
function bench_server(Closure $boot): never {
    $server = new Server('127.0.0.1', 8080);
    $server->set(['worker_num' => (int) (getenv('WORKERS') ?: 2), 'enable_coroutine' => false, 'max_request' => 0, 'log_level' => 4]);
    $handle = null;
    $server->on('workerStart', static function () use (&$handle, $boot): void {
        $handle = $boot();
    });
    $server->on('request', static function ($request, $response) use (&$handle): void {
        $handle($request, $response);
    });
    $server->start();

    exit;
}
