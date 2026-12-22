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
