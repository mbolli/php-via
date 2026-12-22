<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;
use Slim\Views\Twig;

require_once __DIR__ . '/vendor/autoload.php';

require_once __DIR__ . '/../shared/bench.php';

// Slim ships no session. This one keeps a file per visitor, like PHP's own, and also works on a long-running server.
$session = static function (Request $request, Handler $handler): Response {
    $id = $request->getCookieParams()['sid'] ?? '';
    $known = preg_match('/^[a-f0-9]{32}$/', $id) === 1;
    $id = $known ? $id : bin2hex(random_bytes(16));
    $file = "/tmp/sessions/slim-{$id}";
    $data = new ArrayObject($known ? (array) @unserialize((string) @file_get_contents($file), ['allowed_classes' => false]) : []);
    $before = $data->getArrayCopy();
    $response = $handler->handle($request->withAttribute('session', $data));
    if ($data->getArrayCopy() !== $before) {
        file_put_contents($file, serialize($data->getArrayCopy()), LOCK_EX);
    }

    return $known ? $response : $response->withHeader('Set-Cookie', "sid={$id}; Path=/; HttpOnly; SameSite=Lax");
};

return (static function () use ($session): App {
    $app = AppFactory::create(new Psr17Factory());
    $twig = Twig::create(__DIR__ . '/templates', ['cache' => '/tmp/twig-slim', 'auto_reload' => false]);

    $app->get('/live', static fn (Request $q, Response $r): Response => $twig->render($r, 'live.html.twig', ['live' => bench_live()]));
    $app->get('/board/live', static fn (Request $q, Response $r): Response => $twig->render($r, 'board.html.twig', ['board' => bench_board()]));
    $app->group('', static function (RouteCollectorProxy $group) use ($twig): void {
        $group->get('/', static function (Request $q, Response $r) use ($twig): Response {
            $s = $q->getAttribute('session');
            $s['csrf'] ??= bin2hex(random_bytes(16));
            $s['n'] ??= 0;

            return $twig->render($r, 'page.html.twig', ['csrf' => $s['csrf'], 'n' => $s['n'], 'live' => bench_live(), 'rows' => bench_rows()]);
        });
        $group->post('/inc', static function (Request $q, Response $r) use ($twig): Response {
            $s = $q->getAttribute('session');
            if (!hash_equals($s['csrf'] ?? '', $q->getHeaderLine('X-CSRF-TOKEN'))) {
                return $r->withStatus(403);
            }
            $s['n'] = ($s['n'] ?? 0) + 1;

            return $twig->render($r, 'count.html.twig', ['n' => $s['n']]);
        });
        $group->get('/board', static function (Request $q, Response $r) use ($twig): Response {
            $s = $q->getAttribute('session');
            $s['csrf'] ??= bin2hex(random_bytes(16));

            return $twig->render($r, 'board-page.html.twig', ['csrf' => $s['csrf'], 'board' => bench_board()]);
        });
        $group->post('/paint', static function (Request $q, Response $r) use ($twig): Response {
            if (!hash_equals($q->getAttribute('session')['csrf'] ?? '', $q->getHeaderLine('X-CSRF-TOKEN'))) {
                return $r->withStatus(403);
            }
            $p = $q->getQueryParams();

            return $twig->render($r, 'board.html.twig', ['board' => bench_paint((int) $p['cell'], (int) $p['colour'])]);
        });
        $group->post('/slow', static function (Request $q, Response $r): Response {
            if (!hash_equals($q->getAttribute('session')['csrf'] ?? '', $q->getHeaderLine('X-CSRF-TOKEN'))) {
                return $r->withStatus(403);
            }
            bench_burn();
            $r->getBody()->write('done');

            return $r;
        });
    })->add($session);
    $app->addRoutingMiddleware();
    $app->addErrorMiddleware(false, false, false);
    $app->getRouteCollector()->setCacheFile('/tmp/slim-routes.php');

    return $app;
})();
