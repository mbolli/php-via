<?php

declare(strict_types=1);

/*
 * Fixture for OffloadServerTest: a real one-worker server with one task worker. Prints key=value lines, and the
 * server's log.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

putenv('VIA_TEST_MODE=');

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Via;
use Nyholm\Psr7\Response;
use OpenSwoole\Coroutine;
use OpenSwoole\Coroutine\Channel;
use OpenSwoole\Coroutine\Http\Client;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tests\Support\FixturePort;

final class Job {
    /** @return array{pid: int, bytes: int, text: string} */
    public static function burn(int $ms, string $text): array {
        for ($end = microtime(true) + $ms / 1000; microtime(true) < $end;) {
            hash('sha256', $text);
        }

        return ['pid' => (int) getmypid(), 'bytes' => strlen($text), 'text' => substr($text, 0, 3)];
    }

    public static function fail(): never {
        throw new DomainException('no data');
    }
}

$app = new Via((new Config())->withHost('127.0.0.1')->withPort($port = FixturePort::pick(5100, 150))->withLogLevel('warn')->withTaskWorkers(1));
$route = static function (string $path, Closure $answer) use ($app): void {
    $app->route('GET', $path, new class($answer) implements RequestHandlerInterface {
        public function __construct(private Closure $answer) {}

        public function handle(ServerRequestInterface $request): ResponseInterface {
            return ($this->answer)();
        }
    });
};
$text = static fn (string $body): ResponseInterface => new Response(200, [], $body);

$app->onWorkerStart(static function (int $id): void { echo "started={$id}\n"; });
$app->onWorkerStop(static function (int $id): void { echo "stopped={$id}\n"; });
$route('/fast', static fn (): ResponseInterface => $text('fast'));
$route('/offload', static function () use ($app, $text): ResponseInterface {
    // 300 KB each way, more than one pipe message holds.
    return $text(json_encode(['worker' => getmypid()] + $app->offload(Job::burn(...), [400, str_repeat('abc', 100_000)])));
});
$route('/errors', static function () use ($app, $text): ResponseInterface {
    $seen = [];
    foreach ([[Job::fail(...), [], 5.0], [Job::burn(...), [400, 'x'], 0.1], [static fn (): int => 1, [], 1.0]] as [$task, $args, $timeout]) {
        try {
            $app->offload($task, $args, $timeout);
        } catch (Throwable $e) {
            $seen[] = $e::class . ': ' . $e->getMessage();
        }
    }

    return $text(implode(' | ', $seen));
});
$app->page('/block', static function (Context $c): void {
    Job::burn(250, 'x');
    $c->view(static fn (): string => '<main id="m">done</main>');
});

$get = static function (string $path) use ($port): string {
    $http = new Client('127.0.0.1', $port);
    $http->set(['timeout' => 10]);
    $http->get($path);

    return (string) $http->body;
};
$app->onWorkerStart(static function () use ($app, $get): void {
    Coroutine::create(static function () use ($app, $get): void {
        Coroutine::usleep(100_000);
        $done = new Channel(1);
        Coroutine::create(static function () use ($get, $done): void { $done->push($get('/offload')); });
        Coroutine::usleep(50_000);
        $t = microtime(true);
        $get('/fast');
        echo 'fast_ms=', (int) ((microtime(true) - $t) * 1000), "\n";
        $r = json_decode($done->pop(), true);
        echo 'other_process=', (int) ($r['pid'] !== $r['worker']), "\nbytes={$r['bytes']}\ntext={$r['text']}\n";
        echo 'errors=', $get('/errors'), "\n";
        $get('/block');
        Coroutine::usleep(150_000);
        posix_kill((int) $app->getServer()?->master_pid, SIGTERM);
    });
});
$app->start();
