# Results

Measured on 22 December 2026 with `./run.sh`: php-via 0.15.0 (`e771496`), Slim 4.16.3, Symfony 8.2.2, Laravel 13.49.0
with Octane 2.28.0, Livewire 4.4.13, Mercure hub 1.1.9, PHP 8.5, OpenSwoole 26.2.0. The server ran on two physical
P-cores of an Intel i5-13500 (cores 2 and 4) held at full clock by idle-class busy loops (see
`bench/capacity/README.md`), the load generator on cores 6 to 11. Every figure is the median of three rounds. CPU per
page varied by under 10% between rounds, CPU per click by up to 28%. The README says what each scenario does and what
to watch out for when comparing.

## Loading the page

32 visitors, a page of 11 to 14 KB with 100 rows, no compression.

| | Pages per second | CPU per page | p50 / p99 |
|---|---|---|---|
| **PHP-FPM and nginx** | | | |
| Plain PHP | 15,251 | 0.13 ms | 2 / 3 ms |
| Slim | 3,878 | 0.42 ms | 8 / 13 ms |
| Symfony | 1,952 | 0.81 ms | 16 / 23 ms |
| Laravel | 986 | 1.71 ms | 32 / 44 ms |
| Laravel with Livewire | 526 | 3.10 ms | 58 / 81 ms |
| **OpenSwoole, two workers** | | | |
| Slim | 8,830 | 0.20 ms | 3 / 7 ms |
| php-via | 6,964 | 0.26 ms | 4 / 10 ms |
| Symfony | 4,642 | 0.36 ms | 6 / 12 ms |
| Laravel (Octane) | 1,507 | 1.04 ms | 20 / 33 ms |
| Laravel with Livewire (Octane) | 754 | 2.09 ms | 42 / 67 ms |

php-via keeps a context for every page until its stream connects or 30 s pass. These clients never open one, so its
memory grew to 960 MB in this scenario; the others stayed between 29 and 162 MB. Opening a tab with its stream cost
0.35 ms in the open tabs scenario, against 0.30 ms for Symfony and 1.05 ms for Laravel on the same server.

## Clicking a counter

32 visitors click again as soon as the new count has arrived: in the response, or for php-via on the stream.

| | Clicks per second | CPU per click | p50 / p99 |
|---|---|---|---|
| **PHP-FPM and nginx** | | | |
| Plain PHP | 33,115 | 0.05 ms | 1 / 3 ms |
| Slim | 8,016 | 0.24 ms | 4 / 6 ms |
| Symfony | 2,504 | 0.60 ms | 13 / 20 ms |
| Laravel | 1,129 | 1.51 ms | 27 / 43 ms |
| Laravel with Livewire | 591 | 2.80 ms | 54 / 74 ms |
| **OpenSwoole, two workers** | | | |
| Slim | 41,246 | 0.04 ms | 1 / 4 ms |
| php-via | 38,701 | 0.04 ms | 0.4 / 6 ms |
| Symfony | 10,226 | 0.17 ms | 3 / 7 ms |
| Laravel (Octane) | 1,984 | 0.83 ms | 16 / 27 ms |
| Laravel with Livewire (Octane) | 1,008 | 1.62 ms | 29 / 47 ms |

## Keeping 200 tabs up to date

A shared number changes twice a second. "Delay" is the time until a tab has the new value.

| | How | CPU | Delay p50 / p99 | Memory |
|---|---|---|---|---|
| php-via | push | 0.5% | 1.3 / 4.3 ms | 100 MB |
| Symfony with Mercure, OpenSwoole | push | 0.5% | 1.1 / 1.4 ms | 96 MB |
| Symfony with Mercure, FPM | push | 0.5% | 1.9 / 3.6 ms | 108 MB |
| Slim, OpenSwoole | poll, 1 s | 1.0% | 501 / 989 ms | 30 MB |
| Symfony, OpenSwoole | poll, 1 s | 2.3% | 503 / 990 ms | 36 MB |
| Laravel, Octane | poll, 1 s | 12.7% | 498 / 982 ms | 133 MB |
| Laravel with Livewire, Octane | poll, 1 s | 34.7% | 499 / 988 ms | 158 MB |
| Plain PHP, FPM | poll, 1 s | 0.8% | 501 / 989 ms | 37 MB |
| Slim, FPM | poll, 1 s | 4.7% | 498 / 981 ms | 45 MB |
| Symfony, FPM | poll, 1 s | 10.7% | 498 / 982 ms | 48 MB |
| Laravel, FPM | poll, 1 s | 24.2% | 500 / 984 ms | 63 MB |
| Laravel with Livewire, FPM | poll, 1 s | 56.0% | 504 / 985 ms | 71 MB |

100% is one core. CPU is read in steps of 10 ms over 6 s, so differences under 0.3% say nothing. The delay of a polling
app is set by its interval, not by the framework.

## Watching a busy board

300 tabs watch a board of 400 coloured cells, 7 KB of HTML, while 20 visitors change 20 cells a second between them.
Every change reaches a tab as HTML, compressed with the best method its server has.

| | How | CPU | Delay p50 / p99 | KB per tab and second | Memory |
|---|---|---|---|---|---|
| Symfony with Mercure, OpenSwoole | push, zstd | 12.5% | 2.1 / 4.8 ms | 1.60 | 115 MB |
| Symfony with Mercure, FPM | push, zstd | 13.7% | 3.0 / 7.5 ms | 1.59 | 128 MB |
| php-via | push, Brotli | 15.2% | 3.5 / 7.5 ms | 0.99 | 194 MB |
| Slim, OpenSwoole | poll, 50 ms, gzip | 72.2% | 26 / 50 ms | 9.45 | 31 MB |
| Symfony, OpenSwoole | poll, 50 ms, gzip | 105.3% | 37 / 92 ms | 10.43 | 37 MB |
| Laravel, Octane | poll, 50 ms, gzip | 150.2% | 222 / 318 ms | 3.52 | 135 MB |

php-via and Mercure cost about the same CPU. php-via sends 38% fewer bytes and holds more memory per tab, about 350 KB
against 80 KB. At 50 ms, polling matches the rate of the changes. Laravel cannot keep up with 6,000 polls a second on
two cores, so its tabs get fewer updates, later.

Polled once a second, the board costs less than pushing in the lighter frameworks, and a tab sees one state in twenty:

| Poll, 1 s | CPU on OpenSwoole | CPU on FPM | Delay p50 / p99 | KB per tab and second |
|---|---|---|---|---|
| Plain PHP | | 3.7% | 500 / 991 ms | 0.55 |
| Slim | 4.8% | 11.8% | 501 / 992 ms | 0.47 to 0.55 |
| Symfony | 7.0% | 19.8% | 501 / 992 ms | 0.52 to 0.59 |
| Laravel | 24.3% | 44.2% | 503 / 993 ms | 0.52 to 0.59 |
| Laravel with Livewire | 60.0% | 98.8% | 510 / 999 ms | 1.84 to 1.93 |

## 2,000 tabs that only read

Every visitor opens the page and leaves it open. Nothing changes.

| | Memory with 2,000 tabs | Memory per tab |
|---|---|---|
| php-via | 879 MB | 403 KB |
| php-via, no compression | 209 MB | 60 KB |
| Laravel with Livewire, Octane | 162 MB | 5 KB |
| Slim, Symfony and Laravel, OpenSwoole | 29 to 133 MB | none |
| Plain PHP, Slim, Symfony, Laravel and Livewire, FPM | 38 to 71 MB | up to 1 KB |

The others forget a visitor once the page is sent, apart from a session file. php-via holds a context, a stream and a
Brotli encoder for each, and the encoder is 340 of the 403 KB. With
`withBrotli(dynamicLevel: 1)` a tab holds 82 KB (two rounds), and the busy board above then takes 14.2% CPU and 7.1 KB
per tab and second. The CPU with 2,000 idle tabs was 1.2% of a core; this scenario ran on slower E-cores.

## Clicking while others keep the CPU busy

64 visitors click their counter twice a second. 4 others each ask for 200 ms of CPU work every second, 40% of the two
cores. The figures are for the clicks.

| | p50 | p90 | p99 | Over 100 ms |
|---|---|---|---|---|
| **PHP-FPM and nginx, 8 children** | | | | |
| Plain PHP | 0.2 ms | 1 ms | 4 ms | 0% |
| Slim | 0.5 ms | 2 ms | 5 ms | 0% |
| Symfony | 1 ms | 4 ms | 7 ms | 0% |
| Laravel | 3 ms | 7 ms | 11 ms | 0% |
| Laravel with Livewire | 8 ms | 15 ms | 25 ms | 0% |
| **OpenSwoole, two workers** | | | | |
| Symfony | 54 ms | 232 ms | 296 ms | 42% |
| Slim | 56 ms | 247 ms | 373 ms | 46% |
| Laravel with Livewire (Octane) | 110 ms | 353 ms | 477 ms | 52% |
| Laravel (Octane) | 143 ms | 360 ms | 521 ms | 57% |
| php-via | 198 ms | 457 ms | 618 ms | 64% |
| **OpenSwoole, eight workers** | | | | |
| Slim | 0.2 ms | 126 ms | 295 ms | 11% |
| php-via | 0.4 ms | 217 ms | 477 ms | 18% |
| Symfony | 0.6 ms | 110 ms | 272 ms | 11% |
| Laravel (Octane) | 2 ms | 108 ms | 338 ms | 10% |
| Laravel with Livewire (Octane) | 4 ms | 61 ms | 286 ms | 9% |

A worker that computes answers nobody else until it is done. FPM gives a click to a free child, and the kernel shares
the cores between the children. On OpenSwoole a request or connection can land on the busy worker. A click in php-via
can wait twice: for the worker that accepts the action, and for the one that holds the tab's stream. More workers make
that rarer and do not remove it, so long CPU work belongs in a separate process. With
`OpenSwoole\Coroutine\System::exec()` running the work in a child process, php-via on two workers had a median of 0.2 ms,
a p99 of 4 ms and no click over 100 ms (two rounds). Waiting for a database or an HTTP API
is another case, which this scenario does not measure. The medians on two workers varied a lot between rounds (Symfony
3 to 78 ms), the share over 100 ms by up to 14 points.
