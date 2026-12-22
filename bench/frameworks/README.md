# php-via next to other PHP frameworks

The same small app in plain PHP, Slim, Symfony, Laravel, Laravel with Livewire, Symfony with a Mercure hub, and
php-via, measured with one load generator. Results are in [RESULTS.md](RESULTS.md).

```bash
./run.sh                                                    # builds the image, three rounds, about 45 minutes
ROUNDS=1 TARGETS="slim:fpm php-via:openswoole" SCENARIOS=page ./run.sh
OPTIONS="tabs=1000 poll=5" SCENARIOS=live ./run.sh          # options of bench.php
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

In `live`, php-via pushes over the tab's stream, `symfony-mercure` publishes to a hub that pushes to the tabs, and the
others poll once a second. Each run first checks the app: 100 rows, the counter goes 1, 2, and another tab sees a change.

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
- Sessions are files in memory. Compression is off everywhere, php-via's Brotli included.
- The apps are tiny. In a real one, queries and templates weigh more and the framework less.
- Symfony UX Live Components, Laravel Reverb and FrankenPHP's worker mode are not covered.
