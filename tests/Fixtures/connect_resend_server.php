<?php

declare(strict_types=1);

/*
 * Real-server fixture for ConnectResendTest: prints for each connect of a page which HTML the stream sent,
 * as key=value lines. /p has a component; its state is not a signal.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

putenv('VIA_TEST_MODE=');

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Scope;
use Mbolli\PhpVia\Via;
use OpenSwoole\Coroutine;
use Tests\Support\FixturePort;

$port = FixturePort::pick(5000, 150);
$app = new Via((new Config())->withHost('127.0.0.1')->withPort($port)->withLogLevel('error'));

final class Shown {
    public static int $page = 0;
    public static int $part = 0;
}

$app->page('/p', function (Context $c): void {
    $count = $c->signal(0, 'count');
    $part = $c->component(static function (Context $part): void {
        $part->view(static fn (): string => '<b>part ' . Shown::$part . '</b>');
    }, 'part');
    $c->action(static function () use ($count): void {
        $count->setValue($count->int() + 1);
    }, 'signal');
    $c->action(static fn () => $c->execScript('document.title = "x"'), 'script');
    $c->view(static fn (bool $isUpdate): string => ($isUpdate ? '' : '<nav>CTX:' . $c->getId() . ':END</nav>')
        . '<main id="p">page ' . Shown::$page . ' ' . $part() . '</main>');
});

$app->page('/doc', function (Context $c): void {
    $c->signal(5, 'start');
    $c->view(static fn (): string => '<!DOCTYPE html><html><head><title>d</title>' . $c->viaHead() . '</head><body><main id="p">page '
        . Shown::$page . '</main><!--CTX:' . $c->getId() . ':END-->' . $c->viaFoot() . '</body></html>');
});

function request(int $port, string $head, string $body = ''): mixed {
    $sock = stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 5);
    fwrite($sock, "{$head}\r\nHost: 127.0.0.1\r\nAccept: text/event-stream\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}");
    stream_set_timeout($sock, 0, 50_000);

    return $sock;
}

function readFor(mixed $sock, float $seconds): string {
    $body = '';
    $until = microtime(true) + $seconds;
    while (microtime(true) < $until) {
        $body .= (string) fread($sock, 65536);
    }

    return $body;
}

/** A page as its tab sees it: load, then connect as often as asked. */
final class Tab {
    private string $id;
    private string $cookie;

    public function __construct(private int $port, string $path = '/p') {
        $page = readFor(request($port, "GET {$path} HTTP/1.1"), 0.2);
        preg_match('/CTX:(.+?):END/', $page, $m);
        preg_match_all('/^set-cookie:\s*([^;\r\n]+)/im', $page, $cookies);
        $this->id = $m[1];
        $this->cookie = implode('; ', $cookies[1]);
    }

    /** "html" or "none", then whether the stream confirmed the connection. */
    public function connect(?Closure $whileOpen = null): string {
        $sock = request($this->port, 'GET /_sse?datastar=' . rawurlencode((string) json_encode(['via_ctx' => $this->id])) . " HTTP/1.1\r\nCookie: {$this->cookie}");
        $events = readFor($sock, 0.2);
        if ($whileOpen !== null) {
            $whileOpen();
            Coroutine::usleep(100_000);
        }
        fclose($sock);
        Coroutine::usleep(100_000);

        return (str_contains($events, 'datastar-patch-elements') ? 'html' : 'none') . ',' . (int) str_contains($events, '_disconnected');
    }

    public function act(string $action): void {
        $answer = readFor(request($this->port, "POST /_action/{$action} HTTP/1.1\r\nContent-Type: application/json\r\nOrigin: http://127.0.0.1\r\nCookie: {$this->cookie}", (string) json_encode(['via_ctx' => $this->id])), 0.1);
        if (preg_match('#^HTTP/1.1 2#', $answer) !== 1) {
            throw new RuntimeException("{$action}: {$answer}");
        }
    }
}

$app->setInterval(static function () use ($app, $port): void {
    static $fired = false;
    if ($fired) {
        return;
    }
    $fired = true;

    Coroutine::create(static function () use ($app, $port): void {
        try {
            $tab = new Tab($port);
            echo 'after_load=', $tab->connect(), "\n";
            echo 'again=', $tab->connect(static fn () => $tab->act('signal')), "\n";
            echo 'after_signal=', $tab->connect(), "\n";
            Shown::$page = 1;
            echo 'changed_while_away=', $tab->connect(), "\n";
            echo 'after_html=', $tab->connect(), "\n";

            $tab = new Tab($port);
            Shown::$part = 1;
            echo 'component_changed_before_connect=', $tab->connect(), "\n";

            // The tab gets the change and the state goes back: the page equals the loaded one, the tab does not.
            $tab = new Tab($port);
            $tab->connect(static function () use ($app): void {
                Shown::$page = 2;
                $app->broadcast(Scope::GLOBAL);
            });
            Shown::$page = 1;
            echo 'changed_and_back=', $tab->connect(), "\n";

            $tab = new Tab($port);
            $tab->connect(static fn () => $tab->act('script'));
            echo 'after_script=', $tab->connect(), "\n";

            $tab = new Tab($port, '/doc');
            echo 'document_after_load=', $tab->connect(), "\n";
            Shown::$page = 3;
            echo 'document_changed=', $tab->connect(), "\n";
        } catch (Throwable $e) {
            echo 'error=', str_replace(["\n", ' '], '_', $e->getMessage()), "\n";
        } finally {
            $app->getServer()?->shutdown();
        }
    });
}, 300);

$app->start();
