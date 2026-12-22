# php-via next to other PHP frameworks

The same small app in plain PHP, Slim, Symfony, Laravel, Laravel with Livewire, Symfony with a Mercure hub, and
php-via, measured with one load generator. Results are in [RESULTS.md](RESULTS.md).

```bash
./run.sh                                                    # builds the image, three rounds, about 75 minutes
ROUNDS=1 TARGETS="slim:fpm php-via:openswoole" SCENARIOS=page ./run.sh
OPTIONS="tabs=1000 poll=5" SCENARIOS=live ./run.sh          # options of bench.php
WORKERS=8 TARGETS="slim:openswoole php-via:openswoole" SCENARIOS=page ./run.sh   # OpenSwoole workers, default 2
SERVER_CPUS=0,1 CLIENT_CPUS=2-5 ./run.sh                    # the cores of server and generator
```

It needs Docker and six cores, and appends one JSON line per run to `results.jsonl`.

## The app

A page with a table of 100 rows, a counter of the visitor's own and a number every visitor shares. Each app builds it
the way its documentation does: a session and a CSRF token, the framework's router and its template engine.

| Scenario | What the clients do | What counts |
|---|---|---|
| `page` | 32 visitors load the page over and over | pages per second, CPU per page |
| `action` | 32 visitors click their counter as soon as the last click has shown | CPU per click, time until the new count is at the client |
| `live` | 200 tabs stay open while the shared number changes every 500 ms | CPU of the server, time until a tab shows the change |
| `board` | 300 tabs watch a board of 400 coloured cells while 20 visitors paint 20 cells per second between them | CPU of the server, bytes per tab, time until a tab shows the change |
| `idle` | 2,000 visitors open the page and read | memory per tab, CPU |
| `block` | 64 visitors click their counter twice a second while 4 others each ask for 200 ms of CPU work every second | time until a click shows, clicks over 100 ms |

In `live`, php-via pushes over the tab's stream, `symfony-mercure` publishes to a hub that pushes to the tabs, and the
others poll once a second. Each run first checks the app: 100 rows, the counter goes 1, 2, and another tab sees a change.
For `board` it looks for the 400 cells instead, and for `block` it measures that the work used the CPU.

The board is a page of its own. A change sends all its HTML, 7 KB, in every app. php-via renders it once per change for
all tabs with `shareRender`, the Mercure app renders it once and publishes it, the others render it for every poll.

`page` and `action` leave out `symfony-mercure`, which is plain Symfony there, and so do `idle` and `block`.

## Targets

- `:fpm` is nginx with 8 static PHP-FPM children. `:openswoole` is a server with 2 workers that keeps the app in
  memory: Laravel Octane for Laravel and Livewire, a small server in `apps/shared/server.php` for Slim and Symfony.
- All run in one image: PHP 8.5, opcache without file checks, no JIT, production mode, warmed framework caches.
- CPU and memory cover every server process, so nginx, the FPM master and the Mercure hub count.

## Reading the numbers

- Compare targets with the same server first. php-via against an FPM target compares two server models as well.
- `page` for php-via leaves out the stream a browser opens next. The others have nothing like it.
- Polling cost follows the interval: with `poll=5`, the others need about a fifth of the CPU and show a change later.
- The generator writes the shared number for the polling apps to a file in memory, the cheapest store there is. A
  database or Redis costs them more. php-via and Mercure pay for the change itself.
- Sessions are files in memory. `page`, `action`, `live` and `block` run without compression.
- `board` and `idle` ask for Brotli, zstd or gzip, and each server uses what it has: php-via Brotli for the whole stream,
  the Mercure hub (Caddy) zstd for the whole stream, nginx and OpenSwoole gzip for each response.
- In `board`, a polling app sends the board once a second and a pushing one up to 20 times, so compare the bytes of
  php-via with those of Mercure.
- `idle` closes the connection of a page that is loaded, as a browser does soon after. php-via keeps its stream. Memory
  is that of the processes, without the kernel's socket buffers.
- `block` runs the OpenSwoole apps with one worker and 2 slow visitors instead of 4, unless `WORKERS` is set. With more
  workers the result depends on which one the slow visitors land on.
- `block` counts a click from the moment it was due, so one that queues behind another counts in full.
- The apps are tiny. In a real one, queries and templates weigh more and the framework less.
- Symfony UX Live Components, Laravel Reverb and FrankenPHP's worker mode are not covered.
