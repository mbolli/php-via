<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;

$app = require __DIR__ . '/../app.php';
$f = new Psr17Factory();
$app->run((new ServerRequestCreator($f, $f, $f, $f))->fromGlobals());
