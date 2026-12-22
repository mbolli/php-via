<?php

declare(strict_types=1);

/*
 * Load generator for bench/frameworks, started by target.sh next to the server it measures. See README.md.
 *
 *   bench.php <app>:<mode> page|action|live|board|idle|block [conc=32] [warmup=2] [secs=6] [tabs=200] [poll=1] [every=0.5] [procs=4]
 *
 * It checks first that the app does what the scenario needs, then prints one JSON line.
 */

use OpenSwoole\Coroutine as Co;
use OpenSwoole\Coroutine\Channel;
use OpenSwoole\Coroutine\Client;

[, $target, $scenario] = $argv;
$app = strtok($target, ':');
$o = ['conc' => 32, 'warmup' => 2, 'secs' => 6, 'tabs' => 200, 'poll' => 1, 'every' => 0.5, 'procs' => 4, 'round' => 1];
$o = match ($scenario) {
    'board' => ['tabs' => 300, 'every' => 0.05],
    'idle' => ['tabs' => 2000, 'secs' => 10],
    'block' => ['conc' => 64, 'every' => 0.5, 'slow' => 4, 'secs' => 10],
    default => [],
} + $o;
foreach (array_slice($argv, 3) as $a) {
    [$k, $v] = explode('=', $a, 2);
    $o[$k] = +$v;
}

final class Http {
    /** Empty for clients that take no compression. */
    public static string $accept = '';
    public int $bytes = 0;
    public string $encoding = '';
    private mixed $decoder = null;
    private Client $c;
    private string $buf = '';

    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly int $port = 8080) {
        $this->connect();
    }

    public function connect(): void {
        $this->buf = '';
        $this->c = new Client(SWOOLE_SOCK_TCP);
        $this->c->set(['open_tcp_nodelay' => true]);
        if (!$this->c->connect('127.0.0.1', $this->port, 5)) {
            throw new RuntimeException('connect: ' . $this->c->errMsg);
        }
    }

    public function withCookiesOf(self $other): self {
        $this->cookies = $other->cookies;

        return $this;
    }

    /** @param array<string, string> $headers */
    public function send(string $method, string $path, array $headers = [], string $body = ''): void {
        $h = "{$method} {$path} HTTP/1.1\r\nHost: 127.0.0.1:{$this->port}\r\nOrigin: http://127.0.0.1:8080\r\nUser-Agent: bench\r\n";
        if ($this->cookies !== []) {
            $h .= 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => "{$k}={$v}", array_keys($this->cookies), $this->cookies)) . "\r\n";
        }
        if (self::$accept !== '') {
            $h .= 'Accept-Encoding: ' . self::$accept . "\r\n";
        }
        foreach ($headers as $k => $v) {
            $h .= "{$k}: {$v}\r\n";
        }
        if ($method === 'POST') {
            $h .= 'Content-Length: ' . strlen($body) . "\r\n";
        }
        $this->c->send($h . "\r\n" . $body);
    }

    /** @param array<string, string> $headers */
    public function request(string $method, string $path, array $headers = [], string $body = ''): string {
        $this->send($method, $path, $headers, $body);
        $h = $this->head();
        if (isset($h['content-length'])) {
            $out = $this->take((int) $h['content-length']);
        } elseif (isset($h['transfer-encoding'])) {
            $out = '';
            while (($chunk = $this->chunk()) !== '') {
                $out .= $chunk;
            }
        } else {
            $out = '';
        }
        $out = $out === '' ? '' : match ($this->encoding) {
            'br' => brotli_uncompress($out),
            'zstd' => zstd_uncompress($out),
            'gzip' => gzdecode($out),
            default => $out,
        };
        if ($h['status'] !== '200' && $h['status'] !== '204') {
            throw new RuntimeException("{$method} {$path}: HTTP {$h['status']} " . substr($out, 0, 200));
        }

        return $out;
    }

    /** @return array<string, string> */
    public function head(float $timeout = 30): array {
        $lines = explode("\r\n", $this->until("\r\n\r\n", $timeout));
        $h = ['status' => explode(' ', $lines[0])[1]];
        foreach (array_slice($lines, 1) as $l) {
            [$k, $v] = explode(':', $l, 2);
            $k = strtolower($k);
            $h[$k] = trim($v);
            if ($k === 'set-cookie') {
                [$name, $value] = explode('=', explode(';', trim($v))[0], 2);
                $this->cookies[$name] = $value;
            }
        }
        $this->encoding = $h['content-encoding'] ?? '';

        return $h;
    }

    public function chunk(float $timeout = 30): string {
        $n = (int) hexdec($this->until("\r\n", $timeout));
        $data = $this->take($n);
        $this->take(2);

        return $data;
    }

    /** The next chunk of a response that stays open, decompressed. */
    public function event(float $timeout): string {
        if (($data = $this->chunk($timeout)) === '') {
            throw new RuntimeException('stream ended');
        }
        $this->decoder ??= match ($this->encoding) {
            'br' => brotli_uncompress_init(),
            'zstd' => zstd_uncompress_init(),
            'gzip' => inflate_init(ZLIB_ENCODING_GZIP),
            default => false,
        };

        return (string) match ($this->encoding) {
            'br' => brotli_uncompress_add($this->decoder, $data),
            'zstd' => zstd_uncompress_add($this->decoder, $data),
            'gzip' => inflate_add($this->decoder, $data),
            default => $data,
        };
    }

    public function close(): void {
        $this->c->close();
    }

    private function until(string $sep, float $timeout): string {
        while (($p = strpos($this->buf, $sep)) === false) {
            $this->fill($timeout);
        }
        $out = substr($this->buf, 0, $p);
        $this->buf = substr($this->buf, $p + strlen($sep));

        return $out;
    }

    private function take(int $n): string {
        while (strlen($this->buf) < $n) {
            $this->fill(30);
        }
        $out = substr($this->buf, 0, $n);
        $this->buf = substr($this->buf, $n);

        return $out;
    }

    private function fill(float $timeout): void {
        $d = $this->c->recv($timeout);
        if ($d === '' || $d === false) {
            throw new RuntimeException('connection closed or timed out: ' . $this->c->errMsg);
        }
        $this->bytes += strlen($d);
        $this->buf .= $d;
    }
}

/** One visitor's open tab. inc() returns once the new count is at the client, live() reports values as they arrive. */
abstract class Tab {
    public Http $http;
    public string $html = '';

    /** @param bool $board on the board page, where the number live() reports is the board's change count */
    public function __construct(protected readonly bool $board = false) {
        $this->http = new Http();
    }

    public function open(): void {
        $this->html = $this->http->request('GET', $this->board ? '/board' : '/');
    }

    abstract public function inc(): int;

    /** Report every value of the shared number to $seen until $stop() is true. */
    abstract public function live(Closure $seen, Closure $stop, float $poll): void;

    /** Change what live() reports: the shared number, or a cell of the board. */
    abstract public function bump(): void;

    /** Ask for the work that keeps a CPU busy for 200 ms, and wait for it. */
    abstract public function slow(): void;

    /** What keeps the tab up to date, for the results. */
    public function encoding(): string {
        return $this->http->encoding;
    }

    public function close(): void {
        $this->http->close();
    }

    public function bytes(): int {
        return $this->http->bytes;
    }

    protected static function number(string $html, string $id): int {
        if (preg_match("/id=\"{$id}\"[^>]*>(\\d+)</", $html, $m) !== 1) {
            throw new RuntimeException("no {$id} in: " . substr($html, 0, 300));
        }

        return (int) $m[1];
    }

    /** @return array{int, int} a cell and a colour */
    protected static function brush(): array {
        return [random_int(0, 399), random_int(0, 7)];
    }

    protected static function boardVersion(string $html): int {
        if (preg_match('/id="board" data-v="(\\d+)"/', $html, $m) !== 1 || !str_contains($html, '<i class="c')) {
            throw new RuntimeException('no board in: ' . substr($html, 0, 300));
        }

        return (int) $m[1];
    }
}

/** Plain PHP, Slim, Symfony and Laravel: a fragment comes back with the POST, and open tabs poll. */
class FragmentTab extends Tab {
    protected string $csrf = '';

    public function open(): void {
        parent::open();
        preg_match('/name="csrf" content="([^"]+)"/', $this->html, $m);
        $this->csrf = $m[1];
    }

    public function inc(): int {
        return self::number($this->http->request('POST', '/inc', ['X-CSRF-TOKEN' => $this->csrf]), 'n');
    }

    public function live(Closure $seen, Closure $stop, float $poll): void {
        pollEvery($poll, $stop, fn () => $seen($this->poll()));
    }

    public function slow(): void {
        $this->http->request('POST', '/slow', ['X-CSRF-TOKEN' => $this->csrf]);
    }

    public function bump(): void {
        if ($this->board) {
            $this->paint(...self::brush());

            return;
        }
        // Written by the generator, so the app pays nothing for the change itself.
        file_put_contents('/dev/shm/bench-live', (string) ((int) file_get_contents('/dev/shm/bench-live') + 1));
    }

    protected function paint(int $cell, int $colour): void {
        self::boardVersion($this->http->request('POST', "/paint?cell={$cell}&colour={$colour}", ['X-CSRF-TOKEN' => $this->csrf]));
    }

    protected function poll(): int {
        return $this->board ? self::boardVersion($this->http->request('GET', '/board/live')) : self::number($this->http->request('GET', '/live'), 'live');
    }
}

final class LivewireTab extends FragmentTab {
    private string $uri = '';
    private string $token = '';

    /** @var array<string, string> */
    private array $snapshots = [];

    public function open(): void {
        parent::open();
        preg_match('/data-update-uri="([^"]+)"/', $this->html, $u);
        preg_match('/data-csrf="([^"]+)"/', $this->html, $t);
        preg_match_all('/wire:snapshot="([^"]+)"/', $this->html, $s);
        [$this->uri, $this->token] = [(string) parse_url($u[1], PHP_URL_PATH), $t[1]];
        foreach ($s[1] as $raw) {
            $json = html_entity_decode($raw, ENT_QUOTES);
            $this->snapshots[json_decode($json, true)['memo']['name']] = $json;
        }
    }

    public function inc(): int {
        return self::number($this->update('counter', 'increment'), 'n');
    }

    public function slow(): void {
        $this->update('counter', 'slow');
    }

    protected function poll(): int {
        return $this->board ? self::boardVersion($this->update('board', '$refresh')) : self::number($this->update('ticker', '$refresh'), 'live');
    }

    protected function paint(int $cell, int $colour): void {
        self::boardVersion($this->update('board', 'paint', [$cell, $colour]));
    }

    /** @param list<mixed> $params */
    private function update(string $component, string $method, array $params = []): string {
        $body = json_encode(['_token' => $this->token, 'components' => [[
            'snapshot' => $this->snapshots[$component], 'updates' => (object) [], 'calls' => [['method' => $method, 'params' => $params, 'metadata' => (object) []]],
        ]]], JSON_THROW_ON_ERROR);
        $r = json_decode($this->http->request('POST', $this->uri, ['X-Livewire' => '1', 'Content-Type' => 'application/json', 'Accept' => 'application/json'], $body), true);
        $this->snapshots[$component] = $r['components'][0]['snapshot'];

        return $r['components'][0]['effects']['html'] ?? '';
    }
}

/** Symfony with a Mercure hub: the tab holds an SSE stream to the hub, and the app publishes each change there. */
final class MercureTab extends FragmentTab {
    private Http $stream;

    public function open(): void {
        parent::open();
        $this->stream = new Http(3000);
        $this->stream->send('GET', '/.well-known/mercure?topic=' . ($this->board ? 'board' : 'ticker'), ['Accept' => 'text/event-stream']);
        $this->stream->head();
    }

    public function live(Closure $seen, Closure $stop, float $poll): void {
        Co::create(function () use ($seen): void {
            try {
                $text = '';
                while (true) {
                    $text = substr($text, -64) . $this->stream->event(120);
                    if (preg_match_all($this->board ? '/id="board" data-v="(\\d+)"/' : '/id="live">(\\d+)</', $text, $m)) {
                        $seen((int) end($m[1]));
                    }
                }
            } catch (RuntimeException) {
                // Closed below.
            }
        });
        while (!$stop()) {
            Co::usleep(50_000);
        }
        $this->stream->close();
    }

    public function encoding(): string {
        return $this->stream->encoding;
    }

    public function close(): void {
        $this->http->close();
        $this->stream->close();
    }

    public function bump(): void {
        $this->board ? $this->paint(...self::brush()) : $this->http->request('POST', '/bump');
    }

    public function bytes(): int {
        return $this->http->bytes + $this->stream->bytes;
    }

    protected function paint(int $cell, int $colour): void {
        $this->http->request('POST', "/paint-publish?cell={$cell}&colour={$colour}", ['X-CSRF-TOKEN' => $this->csrf]);
    }
}

/** php-via: the tab holds an SSE stream, and both numbers arrive on it. */
final class ViaTab extends Tab {
    private Http $stream;
    private string $ctx = '';
    private string $inc = '';
    private string $bump = '';
    private string $slow = '';
    private string $nSignal = '';
    private string $liveSignal = '';
    private Channel $counts;
    private ?Closure $seen = null;
    private bool $closed = false;
    private int $count = 0;

    public function open(): void {
        parent::open();
        $html = html_entity_decode($this->html, ENT_QUOTES);
        preg_match('/"via_ctx":"([^"]+)"/', $html, $c);
        $this->ctx = stripslashes($c[1]);
        if ($this->board) {
            preg_match('/data-paint="([^"]+)"/', $html, $b);
            $this->bump = $b[1];
        } else {
            preg_match("/@post\\('([^']+)'\\)/", $html, $i);
            preg_match('/data-bump="([^"]+)" data-slow="([^"]+)"/', $html, $b);
            preg_match('/id="n" data-text="\\$([^"]+)"/', $html, $n);
            preg_match('/id="live" data-text="\\$([^"]+)"/', $html, $l);
            [$this->inc, $this->bump, $this->slow, $this->nSignal, $this->liveSignal] = [$i[1], $b[1], $b[2], $n[1], $l[1]];
        }
        $this->counts = new Channel(16);
        $this->stream = (new Http())->withCookiesOf($this->http);
        $this->stream->send('GET', '/_sse?datastar=' . rawurlencode((string) json_encode(['via_ctx' => $this->ctx])), ['Accept' => 'text/event-stream']);
        Co::create(function (): void {
            try {
                $this->stream->head(120);
                $text = '';
                while (true) {
                    if ($this->board) {
                        $text = substr($text, -64) . $this->stream->event(120);
                        if ($this->seen !== null && preg_match_all('/id="board" data-v="(\\d+)"/', $text, $m)) {
                            ($this->seen)((int) end($m[1]));
                        }

                        continue;
                    }
                    $text = $this->stream->event(120);
                    if (preg_match_all('/"' . $this->nSignal . '":(\\d+)/', $text, $m)) {
                        $this->counts->push((int) end($m[1]));
                    }
                    if ($this->seen !== null && preg_match_all('/"' . $this->liveSignal . '":(\\d+)/', $text, $m)) {
                        ($this->seen)((int) end($m[1]));
                    }
                }
            } catch (RuntimeException $e) {
                $this->counts->close();
                if (!$this->closed) {
                    fwrite(STDERR, "stream: {$e->getMessage()}\n");
                }
            }
        });
    }

    public function inc(): int {
        $this->post($this->inc);
        // The stream may also carry the count the tab started with.
        do {
            $n = $this->counts->pop(30);
            if (!is_int($n)) {
                throw new RuntimeException('no update on the stream');
            }
        } while ($n <= $this->count);

        return $this->count = $n;
    }

    public function live(Closure $seen, Closure $stop, float $poll): void {
        $this->seen = $seen;
        while (!$stop()) {
            Co::usleep(50_000);
        }
        $this->close();
    }

    public function encoding(): string {
        return $this->stream->encoding;
    }

    public function close(): void {
        $this->closed = true;
        $this->http->close();
        $this->stream->close();
    }

    public function bump(): void {
        [$cell, $colour] = self::brush();
        $this->post($this->bump . ($this->board ? "?cell={$cell}&colour={$colour}" : ''));
    }

    public function slow(): void {
        $this->post($this->slow);
    }

    public function bytes(): int {
        return $this->http->bytes + $this->stream->bytes;
    }

    /** As the browser does, with the values of the tab's signals. */
    private function post(string $url): void {
        $this->http->request('POST', $url, ['Content-Type' => 'application/json'], (string) json_encode(['via_ctx' => $this->ctx] + ($this->board ? [] : [$this->nSignal => $this->count])));
    }
}

function pollEvery(float $poll, Closure $stop, Closure $do): void {
    $next = microtime(true) + mt_rand() / getrandmax() * $poll;
    while (!$stop()) {
        $wait = $next - microtime(true);
        if ($wait > 0) {
            Co::usleep((int) ($wait * 1e6));
        }
        if ($stop()) {
            return;
        }
        $do();
        // A poll that took longer than the interval starts the next one at once, as a browser timer would.
        $next = max($next + $poll, microtime(true));
    }
}

function tab(string $app, bool $board = false): Tab {
    return match ($app) {
        'php-via' => new ViaTab($board),
        'livewire' => new LivewireTab($board),
        'symfony-mercure' => new MercureTab($board),
        default => new FragmentTab($board),
    };
}

/** @return list<int> every process in the container that is not in this one's session, so the server and its children */
function serverPids(): array {
    $own = posix_getsid(0);
    $pids = [];
    foreach (glob('/proc/[0-9]*/stat') ?: [] as $f) {
        $stat = (string) @file_get_contents($f);
        $fields = explode(' ', substr($stat, (int) strrpos($stat, ')') + 2));
        $pid = (int) $stat;
        if ($pid > 1 && (int) ($fields[3] ?? $own) !== $own) {
            $pids[] = $pid;
        }
    }

    return $pids;
}

/** Seconds of CPU the server used so far. */
function serverCpu(): float {
    $t = 0;
    foreach (serverPids() as $pid) {
        $stat = (string) @file_get_contents("/proc/{$pid}/stat");
        $f = explode(' ', substr($stat, (int) strrpos($stat, ')') + 2));
        $t += (int) ($f[11] ?? 0) + (int) ($f[12] ?? 0);
    }

    return $t / 100;
}

/** MB of the server's processes, with memory they share counted once. */
function serverMemory(): float {
    $kb = 0;
    foreach (serverPids() as $pid) {
        if (preg_match('/^Pss:\s+(\d+)/m', (string) @file_get_contents("/proc/{$pid}/smaps_rollup"), $m) === 1) {
            $kb += (int) $m[1];
        }
    }

    return round($kb / 1024, 1);
}

/** @param list<float> $xs */
function quantile(array $xs, float $q): ?float {
    sort($xs);

    return $xs === [] ? null : round($xs[(int) floor($q * (count($xs) - 1))] * 1000, 2);
}

/**
 * Run $work(int $proc, Closure $report) in $procs processes and return everything they reported.
 *
 * @return list<mixed>
 */
function inProcesses(int $procs, Closure $work, Closure $meanwhile): array {
    $files = $pids = [];
    for ($p = 0; $p < $procs; ++$p) {
        $files[$p] = "/tmp/result-{$p}";
        $pid = pcntl_fork();
        if ($pid === 0) {
            $out = [];
            srand($p + 1);
            Co::run(static function () use ($work, $p, &$out): void {
                $work($p, static function (mixed $r) use (&$out): void { $out[] = $r; });
            });
            file_put_contents($files[$p], serialize($out));

            exit(0);
        }
        $pids[] = $pid;
    }
    $meanwhile();
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    return array_merge(...array_map(static fn (string $f): array => (array) unserialize((string) file_get_contents($f)), $files));
}

/** Fail loudly when the app does not do what is measured: a fast error page would otherwise win. */
function check(string $app, string $scenario): array {
    $info = [];
    Co::run(static function () use ($app, $scenario, &$info): void {
        $board = $scenario === 'board';
        for ($i = 0; $i < 100; ++$i) {
            try {
                $tab = tab($app, $board);
                $tab->open();

                break;
            } catch (Throwable $e) {
                if ($i === 99) {
                    throw $e;
                }
                Co::usleep(100_000);
            }
        }
        $rows = substr_count($tab->html, '<tr class="row">');
        $cells = substr_count($tab->html, '<i class="c');
        $counts = $board ? [] : [$tab->inc(), $tab->inc()];
        $seen = [];
        $done = false;
        $other = tab($app, $board);
        $other->open();
        // Not an arrow function, which would copy $seen and $done.
        Co::create(static function () use ($other, &$seen, &$done): void {
            $other->live(static function (int $v) use (&$seen): void { $seen[] = $v; }, static function () use (&$done): bool { return $done; }, 0.1);
        });
        Co::usleep(300_000);
        $tab->bump();
        Co::usleep(500_000);
        $done = true;
        $burn = 0.0;
        if ($scenario === 'block') {
            $before = serverCpu();
            $tab->slow();
            $burn = serverCpu() - $before;
        }
        $page = $board ? $cells === 400 : $rows === 100 && $counts === [1, 2] && str_contains($tab->html, 'Customer &lt;1&gt;');
        $info = ['html' => strlen($tab->html), 'encoding' => $other->encoding()];
        $tab->close();
        if (!$page || max([0, ...$seen]) < 1 || ($scenario === 'block' && $burn < 0.18)) {
            fwrite(STDERR, "check failed: {$rows} rows, {$cells} cells, {$burn} s of work, counts " . json_encode($counts) . ', live ' . json_encode($seen) . "\n");
            posix_kill(getmypid(), SIGKILL);
        }
    });

    return $info;
}

if (in_array($scenario, ['board', 'idle'], true)) {
    Http::$accept = 'br, zstd, gzip';
}
$info = check($app, $scenario);
$info['workers'] = (int) (getenv('WORKERS') ?: 2);
$info['idle_mb'] = serverMemory();
$start = microtime(true) + 0.3;
$from = $start + $o['warmup'];
$to = $from + $o['secs'];
$procs = (int) $o['procs'];
$cpu = [];
$sample = static function (float $at) use (&$cpu): void {
    usleep((int) max(0, ($at - microtime(true)) * 1e6));
    $cpu[] = [microtime(true), serverCpu()];
};
$result = [];

if ($scenario === 'live' || $scenario === 'board') {
    $board = $scenario === 'board';
    $tabs = (int) $o['tabs'];
    // Opening the tabs gets a window of its own, so it is not part of the figures for open ones.
    $opened = $start + 6;
    $from = $opened + $o['warmup'];
    $to = $from + $o['secs'];
    $opening = null;
    $out = inProcesses($procs, static function (int $p, Closure $report) use ($app, $board, $o, $tabs, $procs, $from, $to): void {
        $stop = static fn (): bool => microtime(true) > $to + 1.5;
        $mine = range($p, $tabs - 1, $procs);
        $ready = new Channel(count($mine));
        $go = new Channel(1);
        foreach ($mine as $i) {
            Co::create(static function () use ($app, $board, $o, $stop, $report, $ready, $go, $from, $to): void {
                $tab = tab($app, $board);
                $tab->open();
                $ready->push(true);
                $go->pop(-1);
                $seen = [];
                $last = -1;
                Co::create(static function () use ($tab, $from, $to, $report): void {
                    Co::usleep((int) (($from - microtime(true)) * 1e6));
                    $b = $tab->bytes();
                    Co::usleep((int) (($to - microtime(true)) * 1e6));
                    $report(['bytes' => $tab->bytes() - $b]);
                });
                $tab->live(static function (int $v) use (&$seen, &$last): void {
                    if ($v > $last) {
                        $seen[] = [$last = $v, microtime(true)];
                    }
                }, $stop, $o['poll']);
                $report(['seen' => $seen]);
            });
        }
        foreach ($mine as $_) {
            $ready->pop(30);
        }
        $report(['ready' => microtime(true)]);
        Co::usleep((int) max(0, ($from - $o['warmup'] - microtime(true)) * 1e6));
        $go->close();
        if ($p === 0) {
            // On the board, 20 visitors paint in turn, so a slow answer to one does not hold up the others.
            $painters = $board ? 20 : 1;
            for ($i = 0; $i < $painters; ++$i) {
                Co::create(static function () use ($app, $board, $o, $report, $from, $to, $painters, $i): void {
                    $tab = tab($app, $board);
                    $tab->open();
                    for ($at = $from - 1 + $i * $o['every']; $at < $to; $at += $painters * $o['every']) {
                        Co::usleep((int) max(0, ($at - microtime(true)) * 1e6));
                        $t = microtime(true);
                        $tab->bump();
                        $report(['bump' => $t]);
                    }
                    $tab->close();
                });
            }
        }
    }, static function () use (&$cpu, &$result, $sample, $opened, $from, $to): void {
        $sample(0);
        $sample($opened - 0.2);
        $result['mb'] = serverMemory();
        $sample($from);
        $sample($to);
    });
    $bumps = array_column($out, 'bump');
    sort($bumps);
    $delays = [];
    $missed = 0;
    foreach (array_column($out, 'seen') as $seen) {
        foreach ($bumps as $k => $t) {
            if ($t < $from || $t > $to) {
                continue;
            }
            $hit = null;
            foreach ($seen as [$v, $at]) {
                if ($v >= $k + 2) { // check() made the first change
                    $hit = $at;

                    break;
                }
            }
            $hit === null ? ++$missed : $delays[] = $hit - $t;
        }
    }
    $secs = $cpu[3][0] - $cpu[2][0];
    $result += [
        'tabs' => $tabs, 'open_ms' => round(($cpu[1][1] - $cpu[0][1]) * 1000 / $tabs, 2), 'late' => max(0, round(max(array_column($out, 'ready')) - $opened, 1)),
        'cpu' => round(($cpu[3][1] - $cpu[2][1]) / $secs * 100, 1), 'p50' => quantile($delays, 0.5), 'p99' => quantile($delays, 0.99),
        'missed' => $missed, 'kb_per_tab_s' => round(array_sum(array_column($out, 'bytes')) / $tabs / $o['secs'] / 1024, 3),
    ];
} elseif ($scenario === 'idle') {
    $tabs = (int) $o['tabs'];
    $from = $start + 10;
    $to = $from + $o['secs'];
    $out = inProcesses($procs, static function (int $p, Closure $report) use ($app, $tabs, $procs, $to): void {
        $slots = new Channel(8);
        foreach (range($p, $tabs - 1, $procs) as $_) {
            Co::create(static function () use ($app, $slots, $report, $to): void {
                $slots->push(true);
                $tab = tab($app);
                $tab->open();
                // A browser drops the connection of a page that is done; php-via's stream stays.
                $tab->http->close();
                $slots->pop();
                $report(microtime(true));
                Co::usleep((int) max(0, ($to + 1 - microtime(true)) * 1e6));
                $tab->close();
            });
        }
    }, static function () use ($sample, $from, $to, &$result): void {
        $sample($from);
        $sample($to);
        $result['mb'] = serverMemory();
    });
    if (count($out) !== $tabs || max($out) > $from) {
        fwrite(STDERR, count($out) . " of {$tabs} tabs open, the last one " . round(max($out) - $from, 1) . " s after the start of the measurement\n");
    }
    $result += [
        'tabs' => $tabs, 'kb_per_tab' => round(($result['mb'] - $info['idle_mb']) * 1024 / $tabs, 1),
        'cpu' => round(($cpu[1][1] - $cpu[0][1]) / ($cpu[1][0] - $cpu[0][0]) * 100, 2),
    ];
} elseif ($scenario === 'block') {
    $conc = (int) $o['conc'];
    $out = inProcesses($procs, static function (int $p, Closure $report) use ($app, $o, $conc, $procs, $start, $from, $to): void {
        // The first ones ask for slow work once a second. All keep to a schedule, and a click that waits for the one
        // before counts from when it was due.
        foreach (range($p, $conc + $o['slow'] - 1, $procs) as $i) {
            Co::create(static function () use ($app, $o, $i, $report, $start, $from, $to): void {
                $slow = $i < $o['slow'];
                $every = $slow ? 1 : $o['every'];
                $tab = tab($app);
                $tab->open();
                for ($at = $start + 1 + mt_rand() / getrandmax() * $every; $at < $to; $at += $every) {
                    Co::usleep((int) max(0, ($at - microtime(true)) * 1e6));
                    $due = min($at, microtime(true)); // the sleep can end a little early
                    $slow ? $tab->slow() : $tab->inc();
                    if ($at >= $from) {
                        $report([$slow ? 'slow' : 'click' => microtime(true) - $due]);
                    }
                }
                $tab->close();
            });
        }
    }, static function () use ($sample, $from, $to, &$result): void {
        $sample($from);
        $sample($to);
        $result['mb'] = serverMemory();
    });
    $clicks = array_column($out, 'click');
    $result += [
        'clicks' => count($clicks), 'p50' => quantile($clicks, 0.5), 'p90' => quantile($clicks, 0.9), 'p99' => quantile($clicks, 0.99),
        'over_100ms' => round(count(array_filter($clicks, static fn (float $t): bool => $t > 0.1)) / max(1, count($clicks)) * 100, 1),
        'slow_p50' => quantile(array_column($out, 'slow'), 0.5), 'cpu' => round(($cpu[1][1] - $cpu[0][1]) / ($cpu[1][0] - $cpu[0][0]) * 100, 1),
    ];
} else {
    $out = inProcesses($procs, static function (int $p, Closure $report) use ($app, $o, $scenario, $procs, $from, $to): void {
        foreach (range($p, $o['conc'] - 1, $procs) as $i) {
            Co::create(static function () use ($app, $scenario, $report, $from, $to): void {
                $tab = tab($app);
                if ($scenario === 'action') {
                    $tab->open();
                }
                $http = $tab->http;
                while (($t = microtime(true)) < $to) {
                    try {
                        $scenario === 'action' ? $tab->inc() : $http->request('GET', '/');
                    } catch (RuntimeException $e) {
                        $report($e->getMessage());

                        break;
                    }
                    $end = microtime(true);
                    if ($end >= $from && $end < $to) {
                        $report($end - $t);
                    }
                }
                if ($scenario === 'action') {
                    $tab->close();
                }
            });
        }
    }, static function () use ($sample, $from, $to, &$result): void {
        $sample($from);
        $sample($to);
        $result['mb'] = serverMemory();
    });
    $times = array_values(array_filter($out, is_float(...)));
    $errors = array_values(array_filter($out, is_string(...)));
    if ($errors !== []) {
        fwrite(STDERR, count($errors) . " errors, first: {$errors[0]}\n");
    }
    $secs = $cpu[1][0] - $cpu[0][0];
    $used = $cpu[1][1] - $cpu[0][1];
    $result += [
        'per_s' => (int) round(count($times) / $o['secs']), 'cpu_ms' => round($used * 1000 / max(1, count($times)), 3),
        'cpu' => round($used / $secs * 100, 1), 'p50' => quantile($times, 0.5), 'p99' => quantile($times, 0.99), 'errors' => count($errors),
    ];
}

echo json_encode(['target' => $target, 'scenario' => $scenario, 'round' => $o['round']] + $info + $result), "\n";
