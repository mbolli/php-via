<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;

require __DIR__ . '/../shared/server.php';

bench_server(static function (): Closure {
    $app = require __DIR__ . '/app.php';

    return static function ($req, $res) use ($app): void {
        $request = (new ServerRequest($req->server['request_method'], $req->server['request_uri'], $req->header, $req->rawContent() ?: null))
            ->withCookieParams($req->cookie ?? [])
            ->withQueryParams($req->get ?? [])
        ;
        $response = $app->handle($request);
        $res->status($response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            $res->header($name, implode(', ', $values));
        }
        $res->end((string) $response->getBody());
    };
});
