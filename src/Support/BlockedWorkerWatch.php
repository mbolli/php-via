<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Support;

/**
 * Notices when a worker could not run its event loop for a while, and names the code that ran then.
 *
 * tick() runs on a timer, which fires late when something holds the worker. begin() and end() mark the
 * actions, pages, timers and tasks, so a late tick can tell which of them ran in the gap.
 *
 * @internal See Config::withBlockedWorkerWarning()
 */
final class BlockedWorkerWatch {
    public const int TICK_MS = 50;

    /** The same code is reported once per this many seconds. */
    private const int REPEAT_SECONDS = 60;

    private int $lastKey = 0;
    private ?int $lastTickNs = null;

    /** @var array<int, array{string, int}> label and start of what runs now, parked coroutines included */
    private array $running = [];

    /** @var array<string, int> label => ns, what ended since the last tick after at least the threshold */
    private array $ended = [];

    /** @var array<string, int> label => ns of its last report */
    private array $reported = [];

    /**
     * @param int                    $thresholdMs report a gap of at least this long
     * @param \Closure(string): void $report
     */
    public function __construct(private readonly int $thresholdMs, private readonly \Closure $report) {}

    /** @return int the key for end() */
    public function begin(string $label, ?int $nowNs = null): int {
        $this->running[++$this->lastKey] = [$label, $nowNs ?? hrtime(true)];

        return $this->lastKey;
    }

    public function end(int $key, ?int $nowNs = null): void {
        [$label, $start] = $this->running[$key];
        unset($this->running[$key]);
        $now = $nowNs ?? hrtime(true);
        $ns = $now - max($start, $this->lastTickNs ?? $start);
        if ($ns >= $this->thresholdMs * 1_000_000) {
            $this->ended[$label] = max($ns, $this->ended[$label] ?? 0);
        }
    }

    public function tick(?int $nowNs = null): void {
        $now = $nowNs ?? hrtime(true);
        $ended = $this->ended;
        $this->ended = [];
        $last = $this->lastTickNs;
        $this->lastTickNs = $now;
        if ($last === null) {
            return;
        }
        // How late the tick is, up to TICK_MS short of the gap, or the time measured exactly.
        $blockedMs = max(intdiv($now - $last, 1_000_000) - self::TICK_MS, intdiv(max([0, ...array_values($ended)]), 1_000_000));
        if ($blockedMs < $this->thresholdMs) {
            return;
        }

        // What ended in the gap held the worker. Otherwise it ran and then waited, so it is among those still running.
        arsort($ended);
        $labels = array_keys($ended);
        if ($labels === []) {
            $labels = array_values(array_unique(array_column($this->running, 0)));
        }
        $what = $labels === []
            ? 'a render, a callback or the cycle collector'
            : implode(', ', \array_slice($labels, 0, 3)) . (\count($labels) > 3 ? ' or another of ' . \count($labels) : '');

        if ($now - ($this->reported[$what] ?? PHP_INT_MIN >> 1) < self::REPEAT_SECONDS * 1_000_000_000) {
            return;
        }
        $this->reported = array_filter($this->reported, static fn (int $at): bool => $now - $at < self::REPEAT_SECONDS * 1_000_000_000);
        $this->reported[$what] = $now;

        ($this->report)("The worker was blocked for about {$blockedMs} ms, and all its tabs waited. Running then: {$what}. "
            . 'Move CPU work to Context::offload(), and look for calls that block: https://via.zweiundeins.gmbh/docs/deployment#cpu-work');
    }
}
