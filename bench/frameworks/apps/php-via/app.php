<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Scope;
use Mbolli\PhpVia\Via;

// The php-via of this checkout, so a branch can be measured before its release.
require __DIR__ . '/../../../../vendor/autoload.php';

require __DIR__ . '/../shared/bench.php';

$config = (new Config())
    ->withHost('127.0.0.1')
    ->withPort(8080)
    ->withWorkerNum((int) (getenv('WORKERS') ?: 2))
    ->withLogLevel('error')
    ->withActionRateLimit(0)
    ->withTemplateDir(__DIR__ . '/templates')
    ->withTwigCacheDir('/tmp/twig-via')
;
if (getenv('BENCH_COMPRESS')) {
    $config->withH2c()->withBrotli();
}
$app = new Via($config);

$app->page('/', function (Context $c): void {
    $n = $c->signal(0, 'n');
    $live = $c->signal(0, 'live', Scope::ROUTE);

    $c->action(fn () => $n->setValue($n->int() + 1), 'inc');
    $c->action(fn () => $live->increment(), 'bump');
    $c->action(fn () => bench_burn(), 'slow');

    // Updates travel as signals, so the table renders once per page view.
    $c->view(fn (bool $isUpdate): string => $isUpdate ? '' : $c->render('page.html.twig', ['rows' => bench_rows()]));
});

$app->page('/board', function (Context $c) use ($app): void {
    $c->scope(Scope::ROUTE);
    $c->action(function (Context $c) use ($app): void {
        $app->mutateGlobalState('board', fn (?array $b): array => bench_painted($b ?? bench_board_empty(), (int) $c->input('cell'), (int) $c->input('colour')));
        $app->broadcast(Scope::routeScope('/board'));
    }, 'paint');
    $c->view('board.html.twig', fn (): array => ['board' => $app->globalState('board') ?? bench_board_empty()], block: 'board', shareRender: true);
});

$app->start();
