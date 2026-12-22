<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Scope;
use Mbolli\PhpVia\Via;

// The php-via of this checkout, so a branch can be measured before its release.
require __DIR__ . '/../../../../vendor/autoload.php';

require __DIR__ . '/../shared/bench.php';

$app = new Via((new Config())
    ->withHost('127.0.0.1')
    ->withPort(8080)
    ->withWorkerNum(2)
    ->withLogLevel('error')
    ->withActionRateLimit(0)
    ->withTemplateDir(__DIR__ . '/templates')
    ->withTwigCacheDir('/tmp/twig-via'));

$app->page('/', function (Context $c): void {
    $n = $c->signal(0, 'n');
    $live = $c->signal(0, 'live', Scope::ROUTE);

    $c->action(fn () => $n->setValue($n->int() + 1), 'inc');
    $c->action(fn () => $live->increment(), 'bump');

    // Updates travel as signals, so the table renders once per page view.
    $c->view(fn (bool $isUpdate): string => $isUpdate ? '' : $c->render('page.html.twig', ['rows' => bench_rows()]));
});

$app->start();
