<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require __DIR__ . '/vendor/autoload.php';

require __DIR__ . '/../shared/bench.php';

require __DIR__ . '/../shared/server.php';

// Symfony's session listener sends the session cookie itself; PHP must not try to.
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');

bench_server(static function (): Closure {
    $kernel = new Kernel(getenv('BENCH_KERNEL') ?: 'prod', false);
    $kernel->boot();

    return static function ($req, $res) use ($kernel): void {
        $server = array_change_key_case($req->server, CASE_UPPER);
        foreach ($req->header as $name => $value) {
            $server['HTTP_' . strtoupper(strtr($name, '-', '_'))] = $value;
        }
        $request = new Request($req->get ?? [], $req->post ?? [], [], $req->cookie ?? [], [], $server, $req->rawContent() ?: null);
        $response = $kernel->handle($request);
        $res->status($response->getStatusCode());
        foreach ($response->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            $res->header($name, implode(', ', $values));
        }
        foreach ($response->headers->getCookies() as $cookie) {
            $res->header('Set-Cookie', (string) $cookie);
        }
        $res->end((string) $response->getContent());
        $kernel->terminate($request, $response);
    };
});
