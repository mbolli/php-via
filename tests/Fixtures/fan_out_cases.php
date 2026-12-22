<?php

declare(strict_types=1);

/*
 * Fixture for FanOutTest: what one sync queues, and how a long broadcast shares the worker.
 *
 * Runs with real Channels, which VIA_TEST_MODE replaces with arrays. argv[1] picks the case; the result
 * is printed as one JSON line.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

putenv('VIA_TEST_MODE');
unset($_ENV['VIA_TEST_MODE'], $_SERVER['VIA_TEST_MODE']);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Http\SseHandler;
use Mbolli\PhpVia\Via;
use OpenSwoole\Coroutine;
use OpenSwoole\Http\Response;
use OpenSwoole\Timer;
use Tests\Support\FakeActionRequest;

final class CountingResponse extends Response {
    /** @var list<string> */
    public array $writes = [];

    public function header(string $key, mixed $value, bool $ucwords = true): bool {
        return true;
    }

    public function status(int $statusCode, string $reason = ''): bool {
        return true;
    }

    public function write(string $data): bool {
        $this->writes[] = $data;

        return true;
    }

    public function isWritable(): bool {
        return true;
    }

    public function end(mixed $data = null): bool {
        return true;
    }
}

function tab(Via $app, string $id, ?Closure $view = null): Context {
    $context = new Context($id, '/p', $app);
    $app->contexts[$id] = $context;
    $app->getApp()->registerContext($context);
    $context->view($view ?? static fn (): string => '<div id="v">' . $id . '</div>');

    return $context;
}

/** @param null|array<string, mixed> $patch */
function name(?array $patch): ?string {
    return $patch === null ? null : ($patch['type'] === 'script' ? 'script:' . $patch['content'] : $patch['type']);
}

/** @return list<null|string> every queued patch, with null at the end of each queue entry */
function queued(Context $context): array {
    $names = [];
    while (($patch = $context->getPatch()) !== null) {
        do {
            $names[] = name($patch);
        } while (($patch = $context->getPatchManager()->nextOfFrame()) !== null);
        $names[] = null;
    }

    return $names;
}

function busyMs(float $ms): void {
    $until = hrtime(true) + (int) ($ms * 1e6);
    while (hrtime(true) < $until);
}

/** Longest time in ms the worker let no other coroutine run while $fn did. */
function longestStallMs(Closure $fn): float {
    $running = true;
    $longest = 0;
    Coroutine::create(static function () use (&$running, &$longest): void {
        $last = hrtime(true);
        while ($running) {
            Coroutine::usleep(1000);
            $longest = max($longest, hrtime(true) - $last);
            $last = hrtime(true);
        }
    });
    $fn();
    $running = false;

    return $longest / 1e6;
}

$case = (string) ($argv[1] ?? '');

Coroutine::run(static function () use ($case): void {
    $app = new Via((new Config())->withLogLevel('error')->withSseKeepAliveMs(5));
    $result = [];

    try {
        if ($case === 'frame') {
            $tab = tab($app, 'tab');
            $signal = $tab->signal(0, 'n');
            queued($tab);

            $signal->setValue(1);
            $tab->sync();
            $result['sync'] = queued($tab);

            // The patches of a component's own sync share an entry too.
            $component = $tab->component(static function (Context $c): void {
                $c->signal(0, 'inner');
                $c->view(static fn (): string => '<b>c</b>');
            }, 'part');
            $child = array_values($tab->getComponentManager()->getComponents())[0];
            queued($tab);
            $child->getSignal('inner')->setValue(1);
            $child->sync();
            $result['component'] = queued($tab);

            // A script queued by the view keeps its place and stays an entry of its own.
            $scripted = tab($app, 'scripted');
            $scripted->signal(0, 'n');
            $scripted->view(static function (bool $isUpdate) use ($scripted): string {
                if ($isUpdate) {
                    $scripted->execScript('view');
                }

                return '<div id="v">s</div>';
            });
            $scripted->getSignal('n')->setValue(1);
            $scripted->sync();
            $result['script'] = queued($scripted);
        } elseif ($case === 'returned') {
            $tab = tab($app, 'tab');
            $tab->signal(0, 'n')->setValue(1);
            queued($tab);
            $tab->getSignal('n')->setValue(2);
            $tab->sync();
            $tab->execScript('later');
            $first = $tab->getPatch();
            $tab->getPatchManager()->returnPatch($first);
            $result['queue'] = queued($tab);

            $tab->getSignal('n')->setValue(3);
            $tab->sync();
            $tab->getPatch();
            $tab->getPatchManager()->recreatePatchChannel();
            $result['rest_after_reconnect'] = queued($tab);
        } elseif ($case === 'evicted') {
            $tab = tab($app, 'tab');
            $signal = $tab->signal(0, 'n');
            queued($tab);
            $tab->execScript('kept');
            for ($i = 1; $i <= 60; ++$i) {
                $signal->setValue($i);
                $tab->sync();
            }
            $last = null;
            $count = 0;
            $scripts = 0;
            while (($patch = $tab->getPatch()) !== null) {
                ++$count;
                do {
                    $scripts += (int) ($patch['type'] === 'script');
                    $last = $patch['type'] === 'signals' ? $patch['content'] : $last;
                } while (($patch = $tab->getPatchManager()->nextOfFrame()) !== null);
            }
            $result = ['entries' => $count, 'scripts' => $scripts, 'last' => $last];
        } elseif ($case === 'writes') {
            $tab = tab($app, 'tab');
            $signal = $tab->signal(0, 'n');
            $request = new FakeActionRequest('unused', ['via_ctx' => 'tab']);
            $request->server = ['request_uri' => '/_sse', 'request_method' => 'GET', 'remote_addr' => '127.0.0.1'];
            $response = new CountingResponse();
            $response->fd = 11;
            Coroutine::create(static fn () => (new SseHandler($app))->handleSSE($request, $response));
            Coroutine::usleep(20_000);
            $response->writes = [];
            $signal->setValue(7);
            $tab->sync();
            Coroutine::usleep(20_000);
            $writes = array_values(array_filter($response->writes, static fn (string $w): bool => !str_starts_with($w, ':')));
            $result = ['writes' => count($writes), 'events' => substr_count(implode('', $writes), 'event:')];
            $tab->sync();
            Coroutine::usleep(20_000);
            $result['signals_resent'] = str_contains((string) end($response->writes), 'signals');
        } else {
            $value = 0;
            $seen = [];
            $tabs = [];
            for ($i = 0; $i < 40; ++$i) {
                $tabs[$i] = tab($app, "t{$i}", static function () use (&$value, &$seen, $i): string {
                    busyMs(3);
                    $seen[$i][] = $value;

                    return '<div id="v">' . $value . '</div>';
                });
                $tabs[$i]->scope('room:a');
            }
            $seen = [];

            if ($case === 'pause') {
                $result['stall_ms'] = longestStallMs(static function () use ($app, &$seen): void {
                    $app->broadcast('room:a');
                    while (count($seen) < 40) {
                        Coroutine::usleep(1000);
                    }
                });
                $result['renders'] = array_sum(array_map(count(...), $seen));
            } elseif ($case === 'change') {
                $value = 1;
                $app->broadcast('room:a');
                while (count($seen) < 10) {
                    Coroutine::usleep(1000);
                }
                $result['seen_at_change'] = count($seen);
                $value = 2;
                $app->broadcast('room:a');
                // A tab that closes during the pause is not rendered.
                $app->contexts['t39']->cleanup();
                unset($app->contexts['t39']);
                Coroutine::usleep(600_000);
                $result['last'] = array_values(array_unique(array_map(static fn (array $v): int => end($v), $seen)));
                $result['tabs'] = count($seen);
                $result['closed_rendered'] = isset($seen[39]);
            } elseif ($case === 'flush') {
                $ticks = 0;
                Coroutine::create(static function () use (&$ticks): void {
                    for ($i = 0; $i < 50; ++$i) {
                        Coroutine::usleep(1000);
                        ++$ticks;
                    }
                });
                $app->broadcast('room:a');
                $app->flushBroadcasts();
                $result = ['rendered' => count($seen), 'ticks' => $ticks];
            }
        }
        echo json_encode($result), "\n";
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage() . ' at ' . $e->getLine()]), "\n";
    } finally {
        foreach ($app->contexts as $context) {
            $context->getPatchManager()->closePatchChannel();
        }
        Timer::clearAll();
    }
});
