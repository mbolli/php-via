<?php

declare(strict_types=1);

/*
 * Real-server fixture for UnconnectedBroadcastTest: a page is loaded, its state changes and is broadcast
 * before its stream opens, then the stream connects. The component and the one nested in it have a signal
 * that never changes and show state that is not a signal.
 *
 * Prints key=value lines.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

putenv('VIA_TEST_MODE=');

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Scope;
use Mbolli\PhpVia\Via;
use OpenSwoole\Coroutine;
use Tests\Support\FixturePort;

$port = FixturePort::pick(4800, 150);
$app = new Via((new Config())->withHost('127.0.0.1')->withPort($port)->withLogLevel('error'));

final class Shown {
    public static int $value = 0;
    public static int $renders = 0;
}

$app->page('/p', function (Context $c): void {
    $part = $c->component(static function (Context $part): void {
        $part->scope('room:part');
        $part->signal(0, 'still', Scope::TAB);
        $nested = $part->component(static function (Context $nested): void {
            $nested->scope('room:nested');
            $nested->signal(0, 'still', Scope::TAB);
            $nested->view(static fn (): string => '<i>nested ' . Shown::$value . '</i>');
        }, 'nested');
        // Only the first render carries the nested component.
        $part->view(static fn (bool $isUpdate): string => '<b>part ' . Shown::$value . '</b>' . ($isUpdate ? '' : $nested()));
    }, 'part');
    $c->view(static function (bool $isUpdate) use ($c, $part): string {
        ++Shown::$renders;

        return '<main id="p">page ' . Shown::$value . ($isUpdate ? '' : $part() . 'CTX:' . $c->getId() . ':END') . '</main>';
    });
});

function get(int $port, string $path, string $cookie = ''): mixed {
    $sock = stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 5);
    fwrite($sock, "GET {$path} HTTP/1.1\r\nHost: 127.0.0.1\r\nAccept: text/event-stream\r\nCookie: {$cookie}\r\n\r\n");
    stream_set_timeout($sock, 0, 50_000);

    return $sock;
}

function broadcastAll(Via $app): void {
    foreach ([Scope::GLOBAL, 'room:part', 'room:nested'] as $scope) {
        $app->broadcast($scope);
    }
}

function readFor(mixed $sock, float $seconds): string {
    $body = '';
    $until = microtime(true) + $seconds;
    while (microtime(true) < $until) {
        $body .= (string) fread($sock, 65536);
    }

    return $body;
}

function shows(string $body, int $value): string {
    return implode(',', array_map(static fn (string $what): int => (int) str_contains($body, "{$what} {$value}<"), ['page', 'part', 'nested']));
}

$app->setInterval(static function () use ($app, $port): void {
    static $fired = false;
    if ($fired) {
        return;
    }
    $fired = true;

    Coroutine::create(static function () use ($app, $port): void {
        try {
            $page = readFor(get($port, '/p'), 0.3);
            preg_match('/CTX:(.+?):END/', $page, $m);
            preg_match_all('/^set-cookie:\s*([^;\r\n]+)/im', $page, $cookies);
            $cookie = implode('; ', $cookies[1]);
            $rendersBefore = Shown::$renders;

            Shown::$value = 1;
            broadcastAll($app);
            Coroutine::usleep(100_000);
            echo 'renders_without_stream=', Shown::$renders - $rendersBefore, "\n";

            $sse = get($port, '/_sse?datastar=' . rawurlencode((string) json_encode(['via_ctx' => $m[1]])), $cookie);
            echo 'on_connect=', shows(readFor($sse, 0.4), 1), "\n";

            Shown::$value = 2;
            $app->broadcast(Scope::GLOBAL);
            echo 'page_while_connected=', shows(readFor($sse, 0.3), 2)[0], "\n";

            fclose($sse);
            Coroutine::usleep(200_000);
            Shown::$value = 3;
            broadcastAll($app);
            Coroutine::usleep(100_000);
            $sse = get($port, '/_sse?datastar=' . rawurlencode((string) json_encode(['via_ctx' => $m[1]])), $cookie);
            echo 'on_reconnect=', shows(readFor($sse, 0.3), 3), "\n";

            // Nothing missed this time, so the components with unchanged signals are left out.
            fclose($sse);
            Coroutine::usleep(200_000);
            $sse = get($port, '/_sse?datastar=' . rawurlencode((string) json_encode(['via_ctx' => $m[1]])), $cookie);
            echo 'nothing_missed=', shows(readFor($sse, 0.3), 3), "\n";
        } catch (Throwable $e) {
            echo 'error=', str_replace("\n", ' ', $e->getMessage()), "\n";
        } finally {
            $app->getServer()?->shutdown();
        }
    });
}, 300);

$app->start();
