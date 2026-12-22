<?php

declare(strict_types=1);

namespace Mbolli\PhpVia;

use Mbolli\PhpVia\Broker\MessageBroker;
use Mbolli\PhpVia\Core\Settings;
use Mbolli\PhpVia\Rendering\TemplateEngine;
use Mbolli\PhpVia\Support\DatastarBundle;
use Mbolli\PhpVia\Support\Logger;
use Mbolli\PhpVia\Support\Removed;
use Mbolli\PhpVia\Twig\TwigEngine;

/**
 * Configuration class with fluent API.
 *
 * new Via($config) freezes it: a with* call after that throws, so make every call before.
 */
final class Config {
    private string $host = '0.0.0.0';
    private int $port = 3000;
    private bool $devMode = false;
    private string $logLevel = 'info';
    private ?string $templateDir = null;
    private false|string $twigCacheDir = false;
    private ?TemplateEngine $templateEngine = null;
    private ?string $shellTemplate = null;
    private string $basePath = '/';
    private ?string $staticDir = null;

    /** @var null|\Closure(string, string): ?string|string */
    private \Closure|string|null $staticCacheControl = null;

    private bool $datastarRocket = false;

    /** @var array<string, array{version: ?string, integrity: ?string}> Bundle path => its hashes, computed once per path */
    private array $datastarFingerprints = [];

    /** @var array<string, string> Specifier => URL, from withImportMap() */
    private array $importMapImports = [];

    /** @var array<string, string> Module URL => integrity, from withImportMap() */
    private array $importMapIntegrity = [];

    /** @var array<string, mixed> */
    private array $openSwooleSettings = [];

    /** Poll interval of the Dev Bar's trace and log stream in milliseconds (default 100 ms). */
    private int $ssePollIntervalMs = 100;

    /** Silence after which an idle page SSE stream sends an SSE comment, in milliseconds; 0 sends none. */
    private int $sseKeepAliveMs = 15_000;

    /**
     * Unsent backlog per SSE connection, in bytes, above which idempotent element
     * frames are dropped for that client instead of parking the coroutine in write().
     * Half the default socket_buffer_size. 0 disables dropping.
     */
    private int $sseMaxQueuedBytes = 1048576;

    /** Whether broadcasts inside a coroutine are marked and rendered by the worker's next flush. */
    private bool $broadcastCoalescing = true;

    /** Minimum gap between the start or end of one broadcast flush and the start of the next, in ms. */
    private int $broadcastTickMs = 25;

    /** @var array<string, int> Scope or wildcard pattern => minimum ms between two renders of a matching scope */
    private array $broadcastThrottles = [];

    /**
     * Whether to set the Secure flag on the session cookie (required for HTTPS).
     * Defaults to false so local HTTP dev works out of the box.
     * Set to true in production behind HTTPS.
     */
    private bool $secureCookie = false;

    /**
     * SameSite attribute for the session cookie ('Lax' default, 'None' when embeddable).
     * 'None' is required for the cookie to be sent inside a cross-origin <iframe>.
     */
    private string $sessionCookieSameSite = 'Lax';

    /**
     * Whether to partition the session cookie per top-level site (CHIPS).
     * Lets a SameSite=None cookie survive third-party-cookie phase-out in a cross-site frame.
     */
    private bool $sessionCookiePartitioned = false;

    /**
     * Origins allowed to frame this app (Content-Security-Policy: frame-ancestors).
     * Null means no frame-ancestors restriction is emitted.
     *
     * @var null|list<string>
     */
    private ?array $frameAncestors = null;

    /**
     * Allowed origins for action requests, e.g. ['https://example.com'].
     * Null means the Origin host must match the Host header.
     *
     * @var null|list<string>
     */
    private ?array $trustedOrigins = null;

    /** Accept action requests without an Origin header outside dev mode. */
    private bool $allowMissingOrigin = false;

    /** TAB signals declared without clientWritable are server-owned instead of client-writable. */
    private bool $strictTabSignals = false;

    /** Path to SSL certificate file (PEM). Required for HTTPS/HTTP2. */
    private ?string $sslCertFile = null;

    /** Path to SSL private key file (PEM). Required for HTTPS/HTTP2. */
    private ?string $sslKeyFile = null;

    /**
     * Whether to run HTTP/2 cleartext (h2c) without TLS.
     * Use this when a reverse proxy (Caddy, Nginx) terminates TLS and proxies
     * to this server via h2c. Allows withBrotli() without withCertificate().
     * Only enable when the server is truly behind a trusted TLS-terminating proxy.
     */
    private bool $h2c = false;

    /**
     * Whether pages and SSE streams are Brotli-compressed.
     * Requires either withCertificate() (direct HTTPS) or withH2c() (proxy h2c),
     * and the ext-brotli PHP extension. Hard error at start() if either is missing.
     */
    private bool $brotli = false;

    /** Brotli level for dynamic responses (pages, SSE). 0 to 11; default 2. */
    private int $brotliDynamicLevel = 2;

    /** Brotli level for static files whenever ext-brotli is loaded, 0 for none; default 11, see withBrotli(). */
    private int $brotliStaticLevel = 11;

    /**
     * Number of OpenSwoole worker processes.
     * Worker values > 1 require a multi-worker-capable broker (SwooleBroker, RedisBroker, NatsBroker).
     */
    private int $workerNum = 1;

    private ?string $globalStatePath = null;

    private int $globalStateFlushMs = 1000;

    private int $contextDirectoryRows = 4096;

    private int $contextDirectoryRecordBytes = 1024;

    private int $contextDirectoryTtlSeconds = 3600;

    private int $contextDirectoryTabStateBytes = 1024;

    private int $scopedSignalTableRows = 1024;

    private int $scopedSignalTableValueBytes = 32768;

    private int $sessionTableRows = 1024;

    private int $sessionTableValueBytes = 16384;

    /**
     * Maximum number of rows in the GlobalState OpenSwoole\Table.
     * Each row holds one global-state key. Increase if you need more than 1024 distinct keys.
     */
    private int $globalStateTableRows = 1024;

    /**
     * Maximum serialized byte size of a single global-state value.
     * Values exceeding this limit will throw at setGlobalState() time.
     */
    private int $globalStateTableValueBytes = 32768;

    private ?MessageBroker $broker = null;

    /** @var null|callable(\Throwable): void */
    private $brokerErrorHandler;

    /**
     * Maximum action requests per IP per window (0 = unlimited).
     */
    private int $actionRateLimit = 0;

    /**
     * Rate-limit window in seconds.
     */
    private int $actionRateWindow = 60;

    /**
     * Milliseconds between a worker's cycle collector runs; 0 for none.
     */
    private int $gcIntervalMs = 30_000;

    /**
     * Whether workers turn PHP's own collector runs off and run the collector when their memory grows.
     */
    private bool $gcOnGrowth = false;

    /**
     * Grace period in milliseconds before an inactive context (no live SSE connection) is
     * destroyed, allowing time for page navigation or a brief reconnect. 0 disables the
     * grace period, destroying the context immediately on disconnect.
     */
    private int $contextCleanupDelayMs = 5000;

    /**
     * How long (milliseconds) a context without an SSE stream on this worker lives before it is
     * destroyed. 0 keeps it until a stream disconnects or the tab-close beacon arrives.
     */
    private int $contextConnectTimeoutMs = 30_000;

    /**
     * How long (milliseconds) a context whose stream is down waits for the browser to reconnect
     * after an action reached it. 0 uses the connect timeout.
     */
    private int $contextReconnectTimeoutMs = 60_000;

    /**
     * How long (milliseconds) after a context is destroyed a returning tab may rebuild an
     * equivalent one (same ID, handler re-run, signals re-seeded from the client) instead of
     * hard-reloading. 0 disables revival, falling back to a full page reload on reconnect.
     */
    private int $contextRevivalWindowMs = 600_000;

    /**
     * How long (milliseconds) a worker waits for the worker that holds a tab to answer a request of the tab it
     * passed there, with more than one worker.
     */
    private int $contextForwardTimeoutMs = 60_000;

    /**
     * Whether the Via Dev Bar (tracing overlay + /_via endpoints) is enabled.
     * null = follow devMode; true/false = explicit override.
     */
    private ?bool $devBar = null;

    /**
     * Whether the Dev Bar may write signal state back from the browser.
     * null = follow the VIA_DEVBAR_WRITES env var; true/false = explicit override.
     * Writes are ALWAYS gated behind devMode in addition to this flag.
     */
    private ?bool $devBarWrites = null;

    /** Maximum number of traces retained in the in-process ring buffer. */
    private int $traceBufferSize = 100;

    /** Set by new Via() through freeze(): from then on every with* call throws. */
    private ?Settings $settings = null;

    /**
     * A clone is a new Config that new Via() has not frozen, also when the original is frozen.
     */
    public function __clone() {
        $this->settings = null;
    }

    public function withHost(string $host): self {
        $this->assertMutable(__FUNCTION__);
        $this->host = $host;

        return $this;
    }

    public function withPort(int $port): self {
        $this->assertMutable(__FUNCTION__);
        $this->port = $port;

        return $this;
    }

    public function withDevMode(bool $devMode = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->devMode = $devMode;

        return $this;
    }

    /**
     * Lowest level that is logged: debug, info, warn or error.
     *
     * Case does not matter, and the PSR-3 names (warning, notice, critical, alert, emergency) and
     * the syslog short names (err, crit, emerg) are accepted: notice means info, and everything
     * above error means error.
     *
     * @throws \InvalidArgumentException for any other level
     */
    public function withLogLevel(string $level): self {
        $this->assertMutable(__FUNCTION__);
        $this->logLevel = Logger::canonicalLevel($level) ?? throw new \InvalidArgumentException(
            "Unknown log level '{$level}': use debug, info, warn or error (PSR-3 and syslog names such as warning or err work too)."
        );

        return $this;
    }

    /**
     * The engine that renders template views, view('page.html.twig', ...) and Context::render():
     *
     * ```php
     * $config->withTemplateEngine(new TwigEngine(__DIR__ . '/templates', cacheDir: '/tmp/twig'));
     * ```
     *
     * Without an engine, views are closures that return HTML, and a template view throws.
     */
    public function withTemplateEngine(TemplateEngine $engine): self {
        $this->assertMutable(__FUNCTION__);
        $this->templateEngine = $engine;

        return $this;
    }

    /**
     * Twig templates from $dir: short for withTemplateEngine(new TwigEngine($dir)), with the cache
     * directory from withTwigCacheDir(). Needs twig/twig; new Via() throws without it.
     */
    public function withTemplateDir(string $dir): self {
        $this->assertMutable(__FUNCTION__);
        $this->templateDir = $dir;

        return $this;
    }

    /**
     * Where the TwigEngine that withTemplateDir() sets up keeps its compiled templates.
     */
    public function withTwigCacheDir(string $dir): self {
        $this->assertMutable(__FUNCTION__);
        $this->twigCacheDir = $dir;

        return $this;
    }

    /**
     * Serve the files in $dir: a path with a file extension before routing, any other once no route matched.
     *
     * A path with a segment that starts with a dot (dotfiles, dot directories, '..'), except /.well-known/, and
     * PHP sources (.php, .php5, .phtml, .phar, .inc and the like) answer 404 without a look at the disk. A link in
     * the dir to such a file answers 404 too. Compressible files get Brotli, see withBrotli().
     */
    public function withStaticDir(string $dir): self {
        $this->assertMutable(__FUNCTION__);
        $this->staticDir = rtrim($dir, '/');

        return $this;
    }

    /**
     * Cache-Control header value for file-backed static responses: files served via
     * withStaticDir(), plus the framework's own /datastar.js and /via.css. All three
     * emit ETag/Last-Modified with conditional-GET (304) support regardless of this
     * setting. This only controls the expiry policy on top of that.
     *
     * null (default) = auto: 'no-cache' in devMode (always revalidate, so edits to a
     * withStaticDir() file are visible on the next refresh instead of waiting out a
     * cached max-age), else 'public, max-age=3600, must-revalidate', and for
     * /datastar.js?v=<version of the served bundle> 'public, max-age=31536000, immutable'.
     *
     * Pass a string to apply one Cache-Control value to every static response, e.g.
     * 'public, max-age=31536000, immutable' if you fingerprint filenames yourself.
     *
     * Pass a closure(string $filePath, string $mimeType): ?string to fine-tune per file:
     * $filePath is the absolute path being served, $mimeType is the resolved MIME type
     * without a charset suffix (e.g. 'text/css', 'image/png'). Returning null keeps the
     * default for that file. A string is always taken literally (never invoked as a
     * function name); use first-class callable syntax (`$obj->method(...)`,
     * `SomeClass::method(...)`) to pass an existing method. For example, long-cache
     * fingerprinted assets and fonts, and keep the default for everything else:
     *
     * ```php
     * $config->withStaticCacheControl(function (string $filePath, string $mimeType): ?string {
     *     if (preg_match('/\.[0-9a-f]{8,}\./', basename($filePath)) || str_starts_with($mimeType, 'font/')) {
     *         return 'public, max-age=31536000, immutable';
     *     }
     *
     *     return null;
     * });
     * ```
     *
     * @param null|\Closure(string, string): ?string|string $value
     */
    public function withStaticCacheControl(\Closure|string|null $value): self {
        $this->assertMutable(__FUNCTION__);
        $this->staticCacheControl = $value;

        return $this;
    }

    /**
     * Serve Datastar with Rocket, its web component layer, at /datastar.js instead of the plain
     * Datastar bundle, so Rocket components such as Starbase's work on the page.
     *
     * The bundle is Starbase's patched build of Datastar 1.0.5 + Rocket (public/DATASTAR.md): about
     * 23 KB brotli against 13 KB for the plain bundle, so leave it off unless pages use Rocket.
     *
     * A page must run exactly one Datastar module. Rocket components import it by the bare specifier
     * 'datastar', so an import map has to map 'datastar' to the URL Datastar is loaded from, byte for
     * byte, query string included, before any module script; another URL loads a second engine. The
     * default shell emits both from getDatastarUrl(); a custom shell or a layout writes them with
     * via_head and via_foot (see Context::viaHead()).
     */
    public function withDatastarRocket(bool $enabled = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->datastarRocket = $enabled;

        return $this;
    }

    /**
     * URL of the Datastar bundle served at /datastar.js, versioned by its content so a new bundle
     * busts caches, e.g. '/datastar.js?v=727844adfc'. The hash is computed once per bundle.
     */
    public function getDatastarUrl(): string {
        return DatastarBundle::url($this->basePath, $this->datastarFingerprint()['version']);
    }

    /**
     * Subresource Integrity value (sha384) of the Datastar bundle served at /datastar.js, computed
     * once per bundle together with the version in getDatastarUrl().
     *
     * php-via does not pin Datastar by itself, since a proxy that rewrites the file would then break
     * every page. To pin it, after withDatastarRocket() and withBasePath():
     *
     * ```php
     * $config->withImportMap([], [$config->getDatastarUrl() => $config->getDatastarIntegrity()]);
     * ```
     *
     * new Via() warns when a pin names another URL of the bundle, such as one built before those calls.
     *
     * @throws \RuntimeException if the bundle cannot be read
     */
    public function getDatastarIntegrity(): string {
        return $this->datastarFingerprint()['integrity']
            ?? throw new \RuntimeException('Cannot read the Datastar bundle ' . DatastarBundle::path($this->datastarRocket));
    }

    /**
     * Add entries to the import map php-via writes into its pages, merged with earlier calls: a later
     * URL for the same specifier, or integrity for the same URL, replaces the earlier one.
     *
     * The map is written when this added entries or withDatastarRocket() is on, by via_head (see
     * Context::viaHead()). It always maps 'datastar' to getDatastarUrl(), so that specifier is reserved.
     *
     * ```php
     * $config->withImportMap(
     *     ['chart' => '/js/chart.min.js'],
     *     ['https://cdn.example.com/c/slider@1a2b/slider.min.js' => 'sha384-...'],
     * );
     * ```
     *
     * @param array<string, string> $imports   module specifier => URL, absolute or starting with '/' (with the base path
     *                                         from getBasePath()); a specifier ending in '/' maps a prefix and needs a URL ending in '/'
     * @param array<string, string> $integrity module URL, written as in $imports => Subresource Integrity value ('sha256-',
     *                                         'sha384-' or 'sha512-' and the base64 digest), checked when the browser loads the module
     *
     * @throws \InvalidArgumentException for an entry the browser would ignore, a URL starting with './' or '../',
     *                                   which would resolve differently on every route, or an entry for 'datastar'
     */
    public function withImportMap(array $imports, array $integrity = []): self {
        $this->assertMutable(__FUNCTION__);
        $newImports = [];
        foreach ($imports as $specifier => $url) {
            $specifier = self::importMapString($specifier, 'specifier');
            if ($specifier === 'datastar') {
                throw new \InvalidArgumentException("The import map specifier 'datastar' is reserved: php-via maps it to getDatastarUrl()");
            }
            $url = self::importMapUrl($url, "URL for '{$specifier}'");
            if (str_ends_with($specifier, '/') && !str_ends_with($url, '/')) {
                throw new \InvalidArgumentException("Import map specifier '{$specifier}' ends in '/', so its URL has to end in '/' too, got '{$url}'");
            }
            $newImports[$specifier] = $url;
        }

        $newIntegrity = [];
        foreach ($integrity as $url => $value) {
            $url = self::importMapUrl($url, 'integrity URL');
            $value = self::importMapString($value, "integrity for '{$url}'");
            if (!self::isIntegrity($value)) {
                throw new \InvalidArgumentException("Invalid integrity for '{$url}': expected 'sha256-', 'sha384-' or 'sha512-' and the base64 digest, got '{$value}'");
            }
            $newIntegrity[$url] = $value;
        }

        $this->importMapImports = array_replace($this->importMapImports, $newImports);
        $this->importMapIntegrity = array_replace($this->importMapIntegrity, $newIntegrity);

        return $this;
    }

    /**
     * The import map php-via writes into its pages: 'datastar' => getDatastarUrl() first, then the
     * entries from withImportMap(), and 'integrity' only when there is any.
     *
     * @return array{imports: array<string, string>, integrity?: array<string, string>}
     */
    public function getImportMap(): array {
        $map = ['imports' => ['datastar' => $this->getDatastarUrl()] + $this->importMapImports];
        if ($this->importMapIntegrity !== []) {
            $map['integrity'] = $this->importMapIntegrity;
        }

        return $map;
    }

    public function withShellTemplate(string $path): self {
        $this->assertMutable(__FUNCTION__);
        $this->shellTemplate = $path;

        return $this;
    }

    /**
     * Set the URL base path prefix (e.g. '/app/' when mounted at a sub-path).
     * Must be a relative path: '/', '/app', '/sub/path', etc.
     *
     * @throws \InvalidArgumentException if the value is not a valid relative path
     */
    public function withBasePath(string $basePath): self {
        $this->assertMutable(__FUNCTION__);
        // Accept only safe relative paths: zero or more /segment components
        // (each starting with [a-zA-Z0-9]) followed by an optional trailing slash.
        // Rejects protocol-relative paths (//evil.com), absolute URLs (https://…),
        // backslashes, and any other unexpected characters.
        if (!preg_match('#^(?:/[a-zA-Z0-9][a-zA-Z0-9_.-]*)*/?$#', $basePath)) {
            throw new \InvalidArgumentException(
                "Invalid basePath '{$basePath}': must be a relative path like '/', '/app', or '/sub/path'."
            );
        }

        $this->basePath = rtrim($basePath, '/') . '/';

        return $this;
    }

    /**
     * Set how long a page SSE stream may stay silent before it sends an SSE comment (default 15 s).
     *
     * The comment keeps a proxy's idle timeout, such as nginx's 60 s proxy_read_timeout, from
     * cutting streams that have nothing to send. Browsers and Datastar ignore it. Every idle
     * stream wakes once per interval, also to check that its connection still exists, so values
     * below 1000 cost CPU when many clients are connected.
     *
     * @param int $ms interval in milliseconds; 0 sends no comment, and idle streams then wake once a minute
     */
    public function withSseKeepAliveMs(int $ms): self {
        $this->assertMutable(__FUNCTION__);
        $this->sseKeepAliveMs = max(0, $ms);

        return $this;
    }

    /**
     * Set the per-connection unsent-backlog threshold for dropping element frames.
     *
     * A slow client otherwise parks its SSE coroutine inside write() until it drains
     * or disconnects (measured at 20s), during which that connection stops observing
     * shutdown and disconnect. View updates are idempotent, so a backed-up client
     * catches up on the next render. Signals, scripts and patchElements() patches are never dropped.
     *
     * Once a connection is past the threshold, its element frames are dropped until its
     * backlog is empty, since OpenSwoole wakes a parked write only then. A threshold above
     * half of socket_buffer_size acts as half of it, and start() logs a warning: frames on
     * their way to the backlog could otherwise fill the buffer before the backlog shows them.
     *
     * @param int $bytes threshold in bytes, 1 MiB by default; 0 or less disables dropping entirely
     */
    public function withSseMaxQueuedBytes(int $bytes): self {
        $this->assertMutable(__FUNCTION__);
        $this->sseMaxQueuedBytes = $bytes;

        return $this;
    }

    /**
     * Coalesce broadcasts into one flush per worker (on by default).
     *
     * Inside a coroutine, broadcast(), scoped signal writes and broadcasts received from other
     * workers or nodes then only mark the scope. The worker's next flush renders each marked
     * scope once, renders a context in several marked scopes once, and publishes each scope to
     * the broker once. See withBroadcastTickMs() for when a flush runs. Views render the state
     * as it is at flush time, and patches an action queues itself (execScript(), sync()) reach
     * the client before the broadcast's frame; call Via::flushBroadcasts() where that order
     * matters. Outside a coroutine and during shutdown broadcast() stays synchronous.
     *
     * @param bool $enabled false renders and publishes synchronously on every call, as earlier releases did,
     *                      except that a fan-out stopped after 8 passes in a row leaves what it still owes to a
     *                      flush paced by the tick (see withBroadcastTickMs())
     *
     * @deprecated goes in php-via 0.15, and new Via() logs a warning when coalescing is off. Call
     *             Via::flushBroadcasts() where a broadcast has to land before the next step. A composition
     *             class's auto-broadcast and broadcasts received from the broker cannot be flushed that way.
     */
    public function withBroadcastCoalescing(bool $enabled = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->broadcastCoalescing = $enabled;

        return $this;
    }

    /**
     * Set the broadcast tick: the minimum gap between the starts of two flushes of one worker
     * (default 25 ms). A flush also starts at least half a tick after the previous one ended.
     *
     * A broadcast on a worker whose last flush started at least a tick ago and ended at least
     * half a tick ago is flushed at the end of the current event-loop turn, so an idle server
     * adds no delay. Under load, flushes whose views render for F ms without waiting on I/O start
     * max(tick, F + tick / 2) apart (OpenSwoole timers resolve to 1 ms), so they take at most
     * F / max(tick, F + tick / 2) of a worker however many actions arrive, the worker keeps at
     * least half a tick between two flushes for requests and timers, and every broadcast in
     * between shares the next flush. A scope never renders in two flushes at once, and a flush
     * does not wait for another scope's flush that waits on I/O. Larger values cost latency
     * under load and save CPU.
     * Without coalescing (withBroadcastCoalescing(false)) the tick only paces the frames a fan-out
     * still owes when it stops: after other actions broadcast its scope during 8 passes in a row,
     * or after newer fan-outs finished one of its contexts first 8 times. The next flush renders
     * them, and Stats::getBroadcastStats() counts that as a flush while scheduled stays 0.
     *
     * @param int $ms gap in milliseconds; 0 flushes at the end of every event-loop turn with no gap
     */
    public function withBroadcastTickMs(int $ms): self {
        $this->assertMutable(__FUNCTION__);
        $this->broadcastTickMs = max(0, $ms);

        return $this;
    }

    /**
     * Render the broadcasts of a scope at most once every $minIntervalMs, for a scope that broadcasts more often than
     * its tabs need to see, such as the progress of an import.
     *
     * A broadcast of a matching scope less than the interval after its last render waits until the interval is over,
     * and the broadcasts meanwhile join it, so the last state always arrives. That holds for Via::broadcast(),
     * Context::broadcast(), scoped signal writes and broadcasts from other workers or nodes, and a wildcard such as
     * 'import:*' gives each scope it matches an interval of its own. Via::flushBroadcasts() renders the waiting
     * broadcasts at once, for a step that has to show now, such as the start or the end of the import. Each worker
     * throttles the renders of its own tabs, and with several throttles on one scope the longest interval applies.
     * Broadcasts of a throttled scope coalesce even under withBroadcastCoalescing(false).
     *
     * @param string $scope         a scope or wildcard pattern as Via::broadcast() takes it: Scope::routeScope('/path'), not Scope::ROUTE
     * @param int    $minIntervalMs milliseconds; 0 removes the throttle of $scope
     *
     * @throws \InvalidArgumentException for the bare Scope::TAB, Scope::ROUTE or Scope::SESSION, or a negative interval
     */
    public function withBroadcastThrottle(string $scope, int $minIntervalMs): self {
        $this->assertMutable(__FUNCTION__);
        $scope = Scope::resolve($scope, null, 'Config::withBroadcastThrottle()');
        if ($minIntervalMs < 0) {
            throw new \InvalidArgumentException("withBroadcastThrottle('{$scope}') takes an interval of 0 ms or more, got {$minIntervalMs}.");
        }

        if ($minIntervalMs === 0) {
            unset($this->broadcastThrottles[$scope]);
        } else {
            $this->broadcastThrottles[$scope] = $minIntervalMs;
        }

        return $this;
    }

    /**
     * Raw OpenSwoole server settings, merged over the ones php-via sets: open_http2_protocol, http_compression,
     * socket_buffer_size, max_coroutine, send_yield, max_wait_time, reload_async, enable_reuse_port, hook_flags,
     * log_level, max_conn and backlog. Set the worker count with withWorkerNum(): start() throws for a
     * worker_num here that differs from it.
     *
     * @param array<string, mixed> $settings
     */
    public function withSwooleSettings(array $settings): self {
        $this->assertMutable(__FUNCTION__);
        $this->openSwooleSettings = array_merge($this->openSwooleSettings, $settings);

        return $this;
    }

    public function isDevMode(): bool {
        return $this->devMode;
    }

    public function getBasePath(): string {
        return $this->basePath;
    }

    /**
     * Require the Secure cookie attribute.
     * Enable this for any deployment served over HTTPS.
     */
    public function withSecureCookie(bool $secure = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->secureCookie = $secure;

        return $this;
    }

    /**
     * Make this app safe to embed in a cross-origin <iframe>.
     *
     * Sets the session cookie to SameSite=None; Secure (+ Partitioned/CHIPS) so the browser
     * sends it inside a cross-site frame (required for the SSE session-auth gate to pass).
     * Optionally emits Content-Security-Policy: frame-ancestors to restrict who may frame the app.
     *
     * Implies withSecureCookie(true). Requires HTTPS (withCertificate) or h2c (withH2c): a
     * SameSite=None cookie without Secure is dropped by browsers, so start() hard-errors otherwise.
     *
     * Note: $frameAncestors restricts who may FRAME the app (CSP). It is unrelated to
     * withTrustedOrigins(), which allowlists the action POST Origin (always the app's own origin).
     *
     * @param null|array<string>|string $frameAncestors origins allowed to frame this app,
     *                                                  e.g. 'https://mbolli.github.io'. null = do not emit a frame-ancestors restriction.
     * @param bool                      $partitioned    partition the cookie per top-level site (CHIPS). Recommended true.
     */
    public function withEmbeddable(array|string|null $frameAncestors = null, bool $partitioned = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->sessionCookieSameSite = 'None';
        $this->secureCookie = true;              // SameSite=None requires Secure
        $this->sessionCookiePartitioned = $partitioned;
        if ($frameAncestors !== null) {
            $this->frameAncestors = array_values(array_map(strval(...), (array) $frameAncestors));
        }

        return $this;
    }

    /**
     * Restrict action POST requests to the given list of Origin header values.
     *
     * Each entry should be a full origin without trailing slash, e.g. 'https://example.com'.
     * With null (the default) the Origin host must match the Host header instead. A request
     * without Origin is denied outside dev mode either way, see withAllowMissingOrigin().
     *
     * @param null|list<string> $origins
     */
    public function withTrustedOrigins(?array $origins): self {
        $this->assertMutable(__FUNCTION__);
        $this->trustedOrigins = $origins;

        return $this;
    }

    /**
     * Accept action requests that carry no Origin header outside dev mode.
     *
     * Browsers send Origin on every POST, so only non-browser clients (curl, server-to-server
     * calls, uptime checks) need this. Off by default: such requests get 403 in production,
     * with or without withTrustedOrigins(). Dev mode always accepts them. Also applies to the
     * Dev Bar's /_via/signal and /_via/reset.
     */
    public function withAllowMissingOrigin(bool $allow = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->allowMissingOrigin = $allow;

        return $this;
    }

    /**
     * Make TAB signals server-owned unless declared with clientWritable: true.
     *
     * Off by default: a TAB signal declared without clientWritable accepts the value the browser
     * posts with every action. In strict mode the server ignores that value, so only signals the
     * page binds or assigns in the browser need clientWritable: true. An explicit
     * clientWritable: false is honoured in either mode. Revival does not restore server-owned
     * signals from the browser either, so they start from the handler's initial value. With
     * worker_num > 1 that rebuild also happens on every action another worker takes, so
     * server-owned TAB signals are per-worker state: use worker_num = 1 or a scoped signal.
     */
    public function withStrictTabSignals(bool $strict = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->strictTabSignals = $strict;

        return $this;
    }

    /**
     * Rate-limit action requests per IP.
     *
     * @param int $maxRequests   Maximum requests per window (0 = no limit)
     * @param int $windowSeconds Window size in seconds (default 60)
     */
    public function withActionRateLimit(int $maxRequests, int $windowSeconds = 60): self {
        $this->assertMutable(__FUNCTION__);
        $this->actionRateLimit = max(0, $maxRequests);
        $this->actionRateWindow = max(1, $windowSeconds);

        return $this;
    }

    /**
     * Set how a worker runs PHP's cycle collector, whose every run walks all live objects.
     *
     * By default PHP runs the collector itself, once 10,000 or more possible roots wait, and each worker also runs
     * it every $ms.
     *
     * With $onGrowth, a worker turns PHP's own runs off and runs the collector when its memory has grown by half
     * since the last run (by 32 MiB at least, by half the room left below memory_limit at most), and every $ms while
     * possible roots wait. In a burst of page views, or an app whose requests leave cycles, that walks the live
     * contexts far less often. The risk: a loop that creates cycles without waiting on I/O frees them only once it
     * ends, and when they outgrow memory_limit first, the worker dies with a fatal error and takes all its tabs with
     * it, where PHP's runs would have freed them. Turn it on only when no request runs such a loop, or call
     * gc_collect_cycles() inside it.
     *
     * @param int  $ms       milliseconds between timed runs, 30 s by default; 0 runs none
     * @param bool $onGrowth turn PHP's own runs off and run the collector when memory grows
     */
    public function withGcIntervalMs(int $ms, bool $onGrowth = false): self {
        $this->assertMutable(__FUNCTION__);
        $this->gcIntervalMs = max(0, $ms);
        $this->gcOnGrowth = $onGrowth;

        return $this;
    }

    /**
     * Set how long a context lives without an SSE stream; null keeps a timer as it is.
     *
     * - $cleanupDelayMs (default 5 s): after a tab's stream disconnects, the context waits this long for a
     *   reconnect or a page navigation before it is destroyed. 0 destroys it at once. Longer delays tolerate
     *   flakier clients and hold idle contexts, with their view payloads, in memory longer.
     * - $connectMs (default 30 s): a page load whose stream never connects (a crawler, a prefetch, a tab
     *   closed early), and a context an action rebuilt on a worker the tab does not stream from, are destroyed
     *   after this long. A connect cancels the timer, and every action on such a context starts it again. 0
     *   keeps such contexts until the worker stops.
     * - $reconnectMs (default 60 s): an action that reaches a context whose stream is down (it dropped, or the
     *   action just revived the context) keeps it this long, so the patches the action queued reach the tab
     *   when it reconnects. It must exceed the client's longest wait between reconnects: Datastar backs off to
     *   30 s by default (retryMaxWait). 0 uses $connectMs.
     * - $revivalWindowMs (default 10 min): for this long after a context is destroyed, a returning tab gets an
     *   equivalent one (same id, handler run again, signals seeded from the browser) instead of a full reload.
     *   Context::tabState() values come back; other server-only state such as #[Persist] starts over, as on a
     *   reload. 0 turns revival off: with more than one worker, a tab's actions still reach the worker that holds
     *   it, but a stream that reaches another worker reloads the tab.
     * - $forwardMs (default 60 s): with more than one worker, an action or a download that reaches a worker other
     *   than the one holding its tab is passed there, and the worker that got it answers 504 when no answer comes
     *   this long after the request, or after the last chunk of a download. The action may still finish. Minimum 1 s.
     *
     * The context's onCleanup() callbacks run when it is destroyed, whichever timer did it.
     */
    public function withContextTimeouts(?int $cleanupDelayMs = null, ?int $connectMs = null, ?int $reconnectMs = null, ?int $revivalWindowMs = null, ?int $forwardMs = null): self {
        $this->assertMutable(__FUNCTION__);
        if ($cleanupDelayMs !== null) {
            $this->contextCleanupDelayMs = max(0, $cleanupDelayMs);
        }
        if ($connectMs !== null) {
            $this->contextConnectTimeoutMs = max(0, $connectMs);
        }
        if ($reconnectMs !== null) {
            $this->contextReconnectTimeoutMs = max(0, $reconnectMs);
        }
        if ($revivalWindowMs !== null) {
            $this->contextRevivalWindowMs = max(0, $revivalWindowMs);
        }
        if ($forwardMs !== null) {
            $this->contextForwardTimeoutMs = max(1000, $forwardMs);
        }

        return $this;
    }

    /**
     * How long after a context is destroyed a returning tab can still revive it, in milliseconds; 0 when revival is off.
     */
    public function getContextRevivalWindowMs(): int {
        return $this->contextRevivalWindowMs;
    }

    /**
     * Enable HTTPS by providing paths to the SSL certificate and private key files.
     * Also enables HTTP/2 automatically (open_http2_protocol).
     *
     * @param string $certFile Path to PEM certificate file
     * @param string $keyFile  Path to PEM private key file
     */
    public function withCertificate(string $certFile, string $keyFile): self {
        $this->assertMutable(__FUNCTION__);
        $this->sslCertFile = $certFile;
        $this->sslKeyFile = $keyFile;

        return $this;
    }

    /**
     * Returns true if SSL certificate and key have been configured.
     */
    public function isHttps(): bool {
        return $this->sslCertFile !== null && $this->sslKeyFile !== null;
    }

    /**
     * Brotli compression: $enabled turns it on for pages and the SSE stream, $staticLevel sets it for static files.
     *
     * **Pages and SSE** need $enabled, withCertificate() (direct HTTPS) or withH2c() (proxy h2c), and ext-brotli;
     * start() throws if one is missing.
     *
     * **Static files** (withStaticDir() files of a compressible type, /datastar.js, /via.css and the Dev Bar
     * assets) get Brotli at level 11 whenever ext-brotli is loaded, also without a call to withBrotli().
     * `withBrotli(false)` turns that off too, `withBrotli(false, staticLevel: 11)` keeps it for static files only.
     * Files up to 128 KiB are compressed in the master process before the server listens (2.3 s at most, not in dev
     * mode), bigger ones by a helper process right after start and changed ones on their first request, so a worker
     * never compresses at this level. A precompressed foo.css.br next to foo.css, at least as new, is sent as it is,
     * even without ext-brotli.
     * See https://via.zweiundeins.gmbh/docs/deployment#static-compression
     *
     * **The dynamic level is a memory decision, not just a bandwidth one.** A streaming Brotli
     * encoder holds per-connection state that grows toward the window cap as the stream feeds it,
     * lazily (7 KB at init) but saturating after ~8 MB of traffic, and it never shrinks.
     * Measured on real 127 KB Game-of-Life SSE frames, ext-brotli 0.21.0:
     *
     *   level | per encoder | at 2,000 conns |   ratio | CPU per frame
     *       1 |      574 KB |         1.1 GB |  19.0:1 |      90 us
     *       2 |     8573 KB |        16.4 GB |  26.9:1 |     190 us   <- default
     *       3 |     8567 KB |        16.3 GB |  27.8:1 |     218 us
     *       4 |     8851 KB |        16.9 GB |  30.3:1 |     277 us
     *       5 |     9677 KB |        18.5 GB |  40.3:1 |     450 us
     *       8 |    13577 KB |        25.9 GB |  49.5:1 |    1094 us
     *      11 |    31474 KB |        60.0 GB |  75.3:1 |   94551 us
     *
     * So the default costs ~8.6 MB per *busy* long-lived stream. That is fine for hundreds of
     * connections and ruinous for thousands: pick level 1 when connection count matters more
     * than egress (15x less memory, half the CPU, 42% more bytes on the wire), and raise the
     * level only when streams are few or low-volume.
     *
     * Note the cost is driven by traffic, not connections: an idle stream stays near 7 KB. A
     * counter that ticks occasionally never approaches these numbers; a Game-of-Life board does.
     *
     * The sliding window itself is NOT tunable. ext-brotli's brotli_compress_init() takes only
     * (level, mode, dict) and hardcodes BROTLI_DEFAULT_WINDOW (22 = 4 MB), so the window cannot
     * be lowered to save memory or raised for the compression Anders Murphy reports from larger
     * windows. Changing that needs an upstream extension change.
     *
     * @param bool     $enabled      Brotli for pages and SSE
     * @param int      $dynamicLevel level for pages and SSE (0 to 11)
     * @param null|int $staticLevel  level for static files (1 to 11), 0 for none; null: 11, or 0 if $enabled is false
     */
    public function withBrotli(bool $enabled = true, int $dynamicLevel = 2, ?int $staticLevel = null): self {
        $this->assertMutable(__FUNCTION__);
        $this->brotli = $enabled;
        $this->brotliDynamicLevel = max(0, min(11, $dynamicLevel));
        $this->brotliStaticLevel = max(0, min(11, $staticLevel ?? ($enabled ? 11 : 0)));

        return $this;
    }

    /**
     * Enable HTTP/2 cleartext (h2c) mode for use behind a TLS-terminating reverse proxy.
     *
     * Use this when Caddy or Nginx handles TLS certs and proxies to OpenSwoole via h2c
     * (e.g. `reverse_proxy h2c://localhost:3000` in Caddy). Satisfies the withBrotli()
     * HTTPS requirement without needing withCertificate().
     *
     * Do NOT enable on a server exposed directly to untrusted traffic.
     */
    public function withH2c(bool $enabled = true): self {
        $this->assertMutable(__FUNCTION__);
        $this->h2c = $enabled;

        return $this;
    }

    /**
     * Set the message broker for multi-node broadcasting.
     *
     * A broker enables broadcast() to reach contexts on other nodes (workers,
     * servers, containers). Without one, a single worker uses the no-op InMemoryBroker
     * and more than one worker (withWorkerNum()) SwooleBroker, which reaches the
     * workers of this server only.
     *
     * Example:
     * ```php
     * (new Config())->withBroker(new RedisBroker('127.0.0.1', 6379))
     * ```
     */
    public function withBroker(MessageBroker $broker): self {
        $this->assertMutable(__FUNCTION__);
        $this->broker = $broker;

        return $this;
    }

    /**
     * Register a callable to be invoked when the broker loses its connection and
     * is attempting to reconnect. Use this to log alerts or expose health metrics.
     *
     * The callable receives the \Throwable that caused the drop.
     *
     * **Security note:** Do NOT log `$e->getMessage()` verbatim in production if the
     * message may contain connection strings, auth tokens, or hostnames that should
     * not appear in log files. Log a safe summary or use a structured logger with
     * redaction.
     *
     * Example:
     * ```php
     * (new Config())
     *     ->withBroker(new RedisBroker('127.0.0.1', 6379))
     *     ->onBrokerError(fn (\Throwable $e) => $logger->error('Broker error: ' . $e->getMessage()))
     * ```
     *
     * @param callable(\Throwable): void $handler
     */
    public function onBrokerError(callable $handler): self {
        $this->assertMutable(__FUNCTION__);
        $this->brokerErrorHandler = $handler;

        return $this;
    }

    /**
     * Set the number of OpenSwoole worker processes.
     *
     * Using more than one worker distributes CPU-bound actions across cores.
     * Broadcasts then cross workers through SwooleBroker, unless withBroker() sets
     * RedisBroker or NatsBroker for several servers. Passing InMemoryBroker to
     * withBroker() makes start() throw.
     *
     * Session data, GlobalState and scoped signal values move to shared-memory tables sized
     * at start-up; see withSessionTableSize() and the other with*TableSize() methods. Values
     * there are copied, so a live object kept in globalState() only works with one worker.
     *
     * Example:
     * ```php
     * (new Config())->withWorkerNum(\OpenSwoole\Util::getCPUNum())
     * ```
     */
    public function withWorkerNum(int $n): self {
        $this->assertMutable(__FUNCTION__);
        $this->workerNum = max(1, $n);

        return $this;
    }

    /**
     * Tune the OpenSwoole\Table that backs GlobalState in multi-worker mode.
     *
     * $maxRows is a FLOOR, not a ceiling. OpenSwoole rounds the allocation up (power of two,
     * floor 64) and then admits well past it (1024 rows takes ~1776 keys, 4096 takes ~8043),
     * after which keys are rejected by hash, intermittently, with no eviction. Size for the key
     * count you need and treat anything above $maxRows as headroom you cannot rely on. Exceeding
     * it raises \OverflowException from GlobalState writes.
     *
     * Integer values are stored in a dedicated atomic column and ignore $maxValueBytes (1024
     * counters measured at +0.1 MB); everything else is PHP-serialized and must fit within it.
     *
     *
     * The byte cap costs nothing until it is used. OpenSwoole maps the table lazily, so the
     * nominal size is not resident memory: a 1024-row table costs a flat ~8 MB whether the value
     * column is 4 KB or 64 KB, and grows only as rows are actually written with large values
     * (1024 full 64 KB rows measured at +60 MB, 1024 full 4 KB rows at +0.1 MB). The cap is
     * therefore a guardrail against a runaway value, not a memory budget. Raise it freely for
     * values you intend to store.
     *
     * @param int $maxRows       Guaranteed number of distinct global-state keys (default 1024)
     * @param int $maxValueBytes Maximum serialized byte size per value (default 32768)
     */
    public function withGlobalStateTableSize(int $maxRows, int $maxValueBytes = 32768): self {
        $this->assertMutable(__FUNCTION__);
        $this->globalStateTableRows = max(1, $maxRows);
        $this->globalStateTableValueBytes = max(64, $maxValueBytes);

        return $this;
    }

    /**
     * Tune the OpenSwoole\Table that backs scoped signal VALUES in multi-worker mode.
     *
     * One row per scoped (non-TAB) signal of a scope some context on any worker uses; the rows of a
     * scope go when its last context is destroyed. As with withGlobalStateTableSize(), $maxRows is a
     * floor rather than a ceiling: size for the peak. A write to a full table is dropped and logged.
     *
     * Integer signals are stored in a dedicated atomic column and ignore $maxValueBytes;
     * everything else is PHP-serialized and must fit within it.
     *
     *
     * The byte cap costs nothing until it is used. OpenSwoole maps the table lazily, so the
     * nominal size is not resident memory: a 1024-row table costs a flat ~8 MB whether the value
     * column is 4 KB or 64 KB, and grows only as rows are actually written with large values
     * (1024 full 64 KB rows measured at +60 MB, 1024 full 4 KB rows at +0.1 MB). The cap is
     * therefore a guardrail against a runaway value, not a memory budget. Raise it freely for
     * values you intend to store.
     *
     * @param int $maxRows       Guaranteed number of distinct scoped signals (default 1024)
     * @param int $maxValueBytes Maximum serialized byte size per non-integer value (default 32768)
     */
    public function withScopedSignalTableSize(int $maxRows, int $maxValueBytes = 32768): self {
        $this->assertMutable(__FUNCTION__);
        $this->scopedSignalTableRows = max(1, $maxRows);
        $this->scopedSignalTableValueBytes = max(64, $maxValueBytes);

        return $this;
    }

    /**
     * Tune the cross-worker context directory used in multi-worker mode.
     *
     * One row per live (or recently destroyed) context across all workers, so size it for peak
     * concurrent tabs. As with the other shared tables, $maxRows is a floor rather than a
     * ceiling. Overflow is logged, not thrown: the affected context simply loses cross-worker
     * reachability and its actions fall back to HTTP 400.
     *
     * $ttlSeconds bounds how long a record survives without a heartbeat. Every worker rewrites
     * the records of the contexts it streams to every quarter of $ttlSeconds or of the revival
     * window, whichever is shorter, so this only governs entries left behind by a crashed worker.
     *
     * The record also holds the tab's Context::setTabState() values, serialized together, so
     * every worker reads the same ones. A write that would take the tab past $maxTabStateBytes
     * throws \OverflowException. The column is reserved for every row: each KB costs about
     * 2 KB × $maxRows of shared memory, resident from start-up (8 MB at the defaults).
     *
     * @param int $maxRows          Guaranteed number of tracked contexts (default 4096)
     * @param int $maxRecordBytes   Serialized bytes per record (default 1024; real records are 92-341, plus a page
     *                              query of up to 512)
     * @param int $ttlSeconds       Expiry for a record with no heartbeat (default 3600)
     * @param int $maxTabStateBytes Serialized bytes of one tab's tabState() values (default 1024)
     */
    public function withContextDirectorySize(int $maxRows, int $maxRecordBytes = 1024, int $ttlSeconds = 3600, int $maxTabStateBytes = 1024): self {
        $this->assertMutable(__FUNCTION__);
        $this->contextDirectoryRows = max(1, $maxRows);
        $this->contextDirectoryRecordBytes = max(128, $maxRecordBytes);
        $this->contextDirectoryTtlSeconds = max(60, $ttlSeconds);
        $this->contextDirectoryTabStateBytes = max(64, $maxTabStateBytes);

        return $this;
    }

    /**
     * Tune the shared-memory table that holds session data when worker_num > 1.
     *
     * One row per session that holds data, with all of its keys serialized together, so
     * $maxBytesPerSession caps the whole session and a write past it throws \OverflowException.
     * Rows have no age limit: a session holds its row from its first write until its last key is
     * cleared or it is evicted, so the count includes visitors who left long ago. Once more than
     * $maxSessions sessions are held, the leader worker drops the least recently used ones every
     * second and logs a warning, and a write that finds the table full drops them on its own worker
     * first. Values must be serializable; one that is not throws \InvalidArgumentException. A single
     * worker keeps session data in a PHP array with no byte cap and drops the least recently used
     * past 10,000 sessions. The record of the cookies regenerateSession() replaced has 4 × $maxSessions
     * rows, at least 40,000 with a single worker.
     *
     * The table reserves about 2 × $maxSessions (rounded up to a power of two) × $maxBytesPerSession
     * of shared memory: 33 MB at the defaults, 260 MB for 5000 sessions. About 9 MB of it is
     * resident from start-up whether or not the app stores session data. The rest becomes resident
     * as sessions store data and stays resident after they are cleared or evicted, so size memory
     * limits for the reservation. If the kernel refuses it, start-up fails with a fatal error.
     *
     * @param int $maxSessions        Sessions holding data kept before eviction starts (default 1024)
     * @param int $maxBytesPerSession Serialized byte cap for all of one session's data (default 16384)
     */
    public function withSessionTableSize(int $maxSessions, int $maxBytesPerSession = 16384): self {
        $this->assertMutable(__FUNCTION__);
        $this->sessionTableRows = max(1, $maxSessions);
        $this->sessionTableValueBytes = max(64, $maxBytesPerSession);

        return $this;
    }

    /**
     * Persist GlobalState to a SQLite file so it survives a server restart.
     *
     * Reads never touch SQLite. Writes land in shared memory at full speed and set a dirty flag;
     * a timer on the leader worker drains the dirty set into one batched transaction. Measured
     * flush cost is ~1 us per changed key (100 keys in 102 us), plus a sub-millisecond WAL
     * checkpoint every few thousand writes, versus 2.8 us on EVERY read if SQLite sat in front
     * instead, each one non-yielding CPU that stalls the whole worker's event loop.
     *
     * The trade is a bounded loss window: anything written since the last flush is lost if the
     * process dies. Lower $flushMs to narrow it, at the cost of more frequent (but still
     * sub-millisecond) stalls.
     *
     * Enabling this also allocates the shared table in single-worker mode, so that GlobalState
     * has somewhere to be dirty-tracked. Reads stay at ~0.19 us.
     *
     * @param string $path    SQLite file to persist to; created if absent
     * @param int    $flushMs How often the leader worker drains the dirty set (default 1000)
     */
    public function withPersistentGlobalState(string $path, int $flushMs = 1000): self {
        $this->assertMutable(__FUNCTION__);
        $this->globalStatePath = $path;
        $this->globalStateFlushMs = max(50, $flushMs);

        return $this;
    }

    /**
     * Turn the Via Dev Bar on or off: a tabbed debug overlay (traces, signals, SSE patches, request, scopes,
     * errors) injected into every page, plus the `/_via/*` endpoints and the standalone console.
     *
     * Without this call it is on in dev mode only. false turns it off in dev mode, true turns it on outside dev
     * mode, read-only, for an admin-only or demo deployment. Every visitor of such a deployment sees the traces,
     * scopes, context ids and signal values of all tabs on the worker, like `/_stats`. Editing signals needs dev
     * mode in any case, see withDevBarOptions().
     */
    public function withDevBar(bool $enabled): self {
        $this->assertMutable(__FUNCTION__);
        $this->devBar = $enabled;

        return $this;
    }

    /**
     * Tune the Dev Bar; null keeps a setting as it is, so a second call changes only what it names.
     *
     * @param null|bool $writes let the Signals panel write values back to the server. Writes need dev mode in
     *                          addition, so a Dev Bar on outside dev mode stays read-only. Without this, the
     *                          VIA_DEVBAR_WRITES=1 env var turns them on. Any visitor who can reach the page could
     *                          then change ROUTE, SESSION and GLOBAL state shared with other users.
     * @param null|int  $traces traces kept per worker (default 100)
     * @param null|int  $pollMs how often the Dev Bar's trace and log stream checks for new records (default 100 ms)
     */
    public function withDevBarOptions(?bool $writes = null, ?int $traces = null, ?int $pollMs = null): self {
        $this->assertMutable(__FUNCTION__);
        $this->devBarWrites = $writes ?? $this->devBarWrites;
        if ($traces !== null) {
            $this->traceBufferSize = max(1, $traces);
        }
        if ($pollMs !== null) {
            $this->ssePollIntervalMs = max(1, $pollMs);
        }

        return $this;
    }

    /**
     * @deprecated removed in 0.14; throws and names withDevBar()
     */
    public function withTracing(?bool $enabled = true): never {
        Removed::method('Config::withTracing()', 'Use ->withDevBar(true) or ->withDevBar(false).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withDevBarOptions()
     */
    public function withTracingWrites(?bool $enabled = null): never {
        Removed::method('Config::withTracingWrites()', 'Use ->withDevBarOptions(writes: true).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withDevBarOptions()
     */
    public function withTraceBufferSize(int $traces = 100, int $maxTraceBytes = 16_384): never {
        Removed::method('Config::withTraceBufferSize()', 'Use ->withDevBarOptions(traces: $traces).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withDevBarOptions()
     */
    public function withSsePollIntervalMs(int $ms): never {
        Removed::method('Config::withSsePollIntervalMs()', 'Use ->withDevBarOptions(pollMs: $ms).');
    }

    /**
     * @deprecated removed in 0.14; throws and names isDevMode()
     */
    public function getDevMode(): never {
        Removed::method('Config::getDevMode()', 'Use ->isDevMode().');
    }

    /**
     * @deprecated removed in 0.14; throws and names withGcIntervalMs()
     */
    public function withGcInterval(int $ms): never {
        Removed::method('Config::withGcInterval()', 'Use ->withGcIntervalMs($ms).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withContextTimeouts()
     */
    public function withContextCleanupDelay(int $ms): never {
        Removed::method('Config::withContextCleanupDelay()', 'Use ->withContextTimeouts(cleanupDelayMs: $ms).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withContextTimeouts()
     */
    public function withContextConnectTimeout(int $ms): never {
        Removed::method('Config::withContextConnectTimeout()', 'Use ->withContextTimeouts(connectMs: $ms).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withContextTimeouts()
     */
    public function withContextReconnectTimeout(int $ms): never {
        Removed::method('Config::withContextReconnectTimeout()', 'Use ->withContextTimeouts(reconnectMs: $ms).');
    }

    /**
     * @deprecated removed in 0.14; throws and names withContextTimeouts()
     */
    public function withContextRevivalWindow(int $ms): never {
        Removed::method('Config::withContextRevivalWindow()', 'Use ->withContextTimeouts(revivalWindowMs: $ms).');
    }

    /** @internal */
    public function getTwigCacheDir(): false|string {
        return $this->twigCacheDir;
    }

    /** @internal */
    public function getStaticDir(): ?string {
        return $this->staticDir;
    }

    /**
     * @internal
     *
     * @param string $filePath  absolute path of the file being served
     * @param string $mimeType  resolved MIME type without a charset suffix, e.g. 'text/css'
     * @param bool   $versioned the URL carries the file's current content version, such as the Datastar URL
     */
    public function getStaticCacheControl(string $filePath, string $mimeType, bool $versioned = false): string {
        return Settings::cacheControl($this->staticCacheControl, $this->devMode, $filePath, $mimeType, $versioned);
    }

    /** @internal */
    public function getSsePollIntervalMs(): int {
        return $this->ssePollIntervalMs;
    }

    /** @internal */
    public function getSseKeepAliveMs(): int {
        return $this->sseKeepAliveMs;
    }

    /** @internal */
    public function getSseMaxQueuedBytes(): int {
        return $this->sseMaxQueuedBytes;
    }

    /** @internal */
    public function isBroadcastCoalescingEnabled(): bool {
        return $this->broadcastCoalescing;
    }

    /** @internal */
    public function getBroadcastTickMs(): int {
        return $this->broadcastTickMs;
    }

    /** @internal */
    public function getHost(): string {
        return $this->host;
    }

    /** @internal */
    public function getPort(): int {
        return $this->port;
    }

    /** @internal */
    public function getLogLevel(): string {
        return $this->logLevel;
    }

    /** @internal */
    public function getTemplateDir(): ?string {
        return $this->templateDir;
    }

    /** @internal */
    public function getShellTemplate(): ?string {
        return $this->shellTemplate;
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public function getSwooleSettings(): array {
        return $this->openSwooleSettings;
    }

    /** @internal */
    public function getSecureCookie(): bool {
        return $this->secureCookie;
    }

    /** @internal */
    public function getSessionCookieSameSite(): string {
        return $this->sessionCookieSameSite;
    }

    /** @internal */
    public function isSessionCookiePartitioned(): bool {
        return $this->sessionCookiePartitioned;
    }

    /**
     * @internal
     *
     * @return null|list<string>
     */
    public function getFrameAncestors(): ?array {
        return $this->frameAncestors;
    }

    /**
     * @internal
     *
     * @return null|list<string>
     */
    public function getTrustedOrigins(): ?array {
        return $this->trustedOrigins;
    }

    /** @internal */
    public function getAllowMissingOrigin(): bool {
        return $this->allowMissingOrigin;
    }

    /** @internal */
    public function getStrictTabSignals(): bool {
        return $this->strictTabSignals;
    }

    /** @internal */
    public function getActionRateLimit(): int {
        return $this->actionRateLimit;
    }

    /** @internal */
    public function getActionRateWindow(): int {
        return $this->actionRateWindow;
    }

    /** @internal */
    public function getGcIntervalMs(): int {
        return $this->gcIntervalMs;
    }

    /** @internal */
    public function getContextCleanupDelayMs(): int {
        return $this->contextCleanupDelayMs;
    }

    /** @internal */
    public function getContextConnectTimeoutMs(): int {
        return $this->contextConnectTimeoutMs;
    }

    /** @internal */
    public function getContextReconnectTimeoutMs(): int {
        return $this->contextReconnectTimeoutMs;
    }

    /** @internal */
    public function getSslCertFile(): ?string {
        return $this->sslCertFile;
    }

    /** @internal */
    public function getSslKeyFile(): ?string {
        return $this->sslKeyFile;
    }

    /** @internal */
    public function getBrotli(): bool {
        return $this->brotli;
    }

    /** @internal */
    public function getBrotliDynamicLevel(): int {
        return $this->brotliDynamicLevel;
    }

    /** @internal */
    public function getBrotliStaticLevel(): int {
        return $this->brotliStaticLevel;
    }

    /** @internal */
    public function isH2c(): bool {
        return $this->h2c;
    }

    /**
     * @internal
     *
     * @return null|callable(\Throwable): void
     */
    public function getBrokerErrorHandler(): ?callable {
        return $this->brokerErrorHandler;
    }

    /** @internal */
    public function getBroker(): MessageBroker {
        return $this->broker ?? Settings::defaultBroker($this->workerNum);
    }

    /** @internal */
    public function getWorkerNum(): int {
        return $this->workerNum;
    }

    /** @internal */
    public function getSessionTableRows(): int {
        return $this->sessionTableRows;
    }

    /** @internal */
    public function getSessionTableValueBytes(): int {
        return $this->sessionTableValueBytes;
    }

    /** @internal */
    public function getContextDirectoryRows(): int {
        return $this->contextDirectoryRows;
    }

    /** @internal */
    public function getContextDirectoryRecordBytes(): int {
        return $this->contextDirectoryRecordBytes;
    }

    /** @internal */
    public function getContextDirectoryTtlSeconds(): int {
        return $this->contextDirectoryTtlSeconds;
    }

    /** @internal */
    public function getScopedSignalTableRows(): int {
        return $this->scopedSignalTableRows;
    }

    /** @internal */
    public function getScopedSignalTableValueBytes(): int {
        return $this->scopedSignalTableValueBytes;
    }

    /** @internal */
    public function getGlobalStatePath(): ?string {
        return $this->globalStatePath;
    }

    /** @internal */
    public function getGlobalStateFlushMs(): int {
        return $this->globalStateFlushMs;
    }

    /** @internal */
    public function getGlobalStateTableRows(): int {
        return $this->globalStateTableRows;
    }

    /** @internal */
    public function getGlobalStateTableValueBytes(): int {
        return $this->globalStateTableValueBytes;
    }

    /** @internal */
    public function isTracingEnabled(): bool {
        return $this->devBar ?? $this->devMode;
    }

    /** @internal */
    public function isTracingWritesEnabled(): bool {
        return Settings::devBarWritesEnabled($this->devMode, $this->isTracingEnabled(), $this->devBarWrites);
    }

    /** @internal */
    public function getTraceBufferSize(): int {
        return $this->traceBufferSize;
    }

    /** @internal */
    public function isDatastarRocketEnabled(): bool {
        return $this->datastarRocket;
    }

    /**
     * Freeze this Config, so every later with* call throws, and return what the framework reads from it.
     * A second call returns the same Settings.
     *
     * @internal called by new Via()
     *
     * @throws \LogicException when withTemplateEngine() and withTemplateDir() or withTwigCacheDir() are both set,
     *                         or withTemplateDir() is set without twig/twig; the Config then stays unfrozen
     */
    public function freeze(): Settings {
        return $this->settings ??= new Settings(
            host: $this->host,
            port: $this->port,
            devMode: $this->devMode,
            logLevel: $this->logLevel,
            templateEngine: $this->templateEngine(),
            shellTemplate: $this->shellTemplate,
            basePath: $this->basePath,
            staticDir: $this->staticDir,
            datastarRocketEnabled: $this->datastarRocket,
            datastarUrl: $this->getDatastarUrl(),
            importMapJson: $this->datastarRocket || $this->importMapImports !== [] || $this->importMapIntegrity !== []
                ? json_encode($this->getImportMap(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR)
                : null,
            ssePollIntervalMs: $this->ssePollIntervalMs,
            sseKeepAliveMs: $this->sseKeepAliveMs,
            sseMaxQueuedBytes: $this->sseMaxQueuedBytes,
            broadcastCoalescingEnabled: $this->broadcastCoalescing,
            broadcastTickMs: $this->broadcastTickMs,
            broadcastThrottles: $this->broadcastThrottles,
            swooleSettings: $this->openSwooleSettings,
            secureCookie: $this->secureCookie,
            sessionCookieSameSite: $this->sessionCookieSameSite,
            sessionCookiePartitioned: $this->sessionCookiePartitioned,
            frameAncestors: $this->frameAncestors,
            trustedOrigins: $this->trustedOrigins,
            allowMissingOrigin: $this->allowMissingOrigin,
            strictTabSignals: $this->strictTabSignals,
            actionRateLimit: $this->actionRateLimit,
            actionRateWindow: $this->actionRateWindow,
            gcIntervalMs: $this->gcIntervalMs,
            gcOnGrowth: $this->gcOnGrowth,
            contextCleanupDelayMs: $this->contextCleanupDelayMs,
            contextConnectTimeoutMs: $this->contextConnectTimeoutMs,
            contextReconnectTimeoutMs: $this->contextReconnectTimeoutMs,
            contextRevivalWindowMs: $this->contextRevivalWindowMs,
            contextForwardTimeoutMs: $this->contextForwardTimeoutMs,
            sslCertFile: $this->sslCertFile,
            sslKeyFile: $this->sslKeyFile,
            https: $this->isHttps(),
            brotli: $this->brotli,
            brotliDynamicLevel: $this->brotliDynamicLevel,
            brotliStaticLevel: $this->brotliStaticLevel,
            h2c: $this->h2c,
            brokerErrorHandler: $this->brokerErrorHandler === null ? null : \Closure::fromCallable($this->brokerErrorHandler),
            workerNum: $this->workerNum,
            sessionTableRows: $this->sessionTableRows,
            sessionTableValueBytes: $this->sessionTableValueBytes,
            contextDirectoryRows: $this->contextDirectoryRows,
            contextDirectoryRecordBytes: $this->contextDirectoryRecordBytes,
            contextDirectoryTtlSeconds: $this->contextDirectoryTtlSeconds,
            contextDirectoryTabStateBytes: $this->contextDirectoryTabStateBytes,
            scopedSignalTableRows: $this->scopedSignalTableRows,
            scopedSignalTableValueBytes: $this->scopedSignalTableValueBytes,
            globalStatePath: $this->globalStatePath,
            globalStateFlushMs: $this->globalStateFlushMs,
            globalStateTableRows: $this->globalStateTableRows,
            globalStateTableValueBytes: $this->globalStateTableValueBytes,
            tracingEnabled: $this->devBar ?? $this->devMode,
            traceBufferSize: $this->traceBufferSize,
            devBarWrites: $this->devBarWrites,
            configuredBroker: $this->broker,
            staticCacheControlPolicy: $this->staticCacheControl,
        );
    }

    /**
     * The engine from withTemplateEngine(), or the TwigEngine withTemplateDir() describes; null when there is neither.
     */
    private function templateEngine(): ?TemplateEngine {
        if ($this->templateEngine !== null) {
            if ($this->templateDir !== null || $this->twigCacheDir !== false) {
                throw new \LogicException('withTemplateEngine() replaces withTemplateDir() and withTwigCacheDir(): set only the engine, and give a TwigEngine its directories as new TwigEngine($templateDir, $cacheDir).');
            }

            return $this->templateEngine;
        }

        return $this->templateDir === null ? null : new TwigEngine($this->templateDir, $this->twigCacheDir);
    }

    private function assertMutable(string $method): void {
        if ($this->settings !== null) {
            throw new \LogicException(
                "Config::{$method}() was called after new Via(\$config), which freezes the Config: a later change would be "
                . 'ignored or only half applied. Make every with* call before new Via().'
            );
        }
    }

    /**
     * @return array{version: ?string, integrity: ?string}
     */
    private function datastarFingerprint(): array {
        $path = DatastarBundle::path($this->datastarRocket);

        return $this->datastarFingerprints[$path] ??= DatastarBundle::fingerprint($path);
    }

    /**
     * @param mixed $value a key or value of a withImportMap() array, whose types PHP does not check; a list
     *                     or a numeric specifier arrives as an int key
     */
    private static function importMapString(mixed $value, string $what): string {
        if (!\is_string($value) || $value === '' || !mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException("Invalid import map {$what}: expected a non-empty UTF-8 string, got " . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @param mixed $value a key or value of a withImportMap() array, whose types PHP does not check
     */
    private static function importMapUrl(mixed $value, string $what): string {
        $url = self::importMapString($value, $what);
        // Every page gets the same map, and the browser resolves './' and '../' against each page's URL
        if (preg_match('#^(?:/|[a-zA-Z][a-zA-Z0-9+.-]*:)#', $url) !== 1) {
            throw new \InvalidArgumentException("Invalid import map {$what}: expected an absolute URL or one starting with '/', got '{$url}'");
        }

        return $url;
    }

    /**
     * One or more space-separated hashes whose base64 digest has the algorithm's length.
     */
    private static function isIntegrity(string $value): bool {
        foreach (explode(' ', $value) as $hash) {
            if (preg_match('#^sha(256|384|512)-([A-Za-z0-9+/]+={0,2})$#', $hash, $m) !== 1) {
                return false;
            }
            $digest = base64_decode($m[2], true);
            if ($digest === false || \strlen($digest) * 8 !== (int) $m[1] || base64_encode($digest) !== $m[2]) {
                return false;
            }
        }

        return true;
    }
}
