<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Testing\TestApp;
use Mbolli\PhpVia\Via;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

function sharedHandlerPage(Context $c): void {
    $c->view(fn (): string => '<main id="page">' . $c->getRoute() . '</main>');
}

test('a page that shares its handler with another keeps its own route and middleware', function (): void {
    $deny = new class implements MiddlewareInterface {
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
            return new Response(403, [], 'denied');
        }
    };
    $app = new TestApp((new Config())->withLogLevel('error'), function (Via $via) use ($deny): void {
        $closure = static function (Context $c): void { sharedHandlerPage($c); };
        $via->page('/open', $closure);
        $via->page('/other', $closure);
        $via->page('/admin', $closure)->middleware($deny);
        $via->page('/name-open', 'sharedHandlerPage');
        $via->page('/name-admin', 'sharedHandlerPage')->middleware($deny);
        $via->group(function (Via $via) use ($closure): void {
            $via->page('/group', $closure);
        })->middleware($deny);
    });

    try {
        expect($app->open('/open')->html())->toContain('>/open<')
            ->and($app->open('/other')->html())->toContain('>/other<')
        ;
        foreach (['/admin', '/name-admin', '/group'] as $path) {
            expect(fn () => $app->open($path))->toThrow(Exception::class, '403');
        }
    } finally {
        $app->shutdown();
    }
});
