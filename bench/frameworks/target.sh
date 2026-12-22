#!/bin/bash
# Runs inside the container: starts one target on the server's cores, then the load generator on the others.
#   target.sh <target> <scenario> [option=value ...]
set -e
target=$1 app=${1%%:*} mode=${1#*:}
mkdir -p /tmp/sessions && echo 0 > /dev/shm/bench-live
if [ "$app" = symfony-mercure ]; then app=symfony; export BENCH_KERNEL=mercure; fi
case $2 in board | idle) export BENCH_COMPRESS=1 ;; esac
serve() { setsid taskset -c "$SERVER_CPUS" "$@" & }
if [ -n "$BENCH_KERNEL" ]; then serve mercure run --config /etc/mercure.Caddyfile --adapter caddyfile; fi
case $mode in
  fpm)
    ln -sfn "$PWD/apps/$app" /tmp/app
    serve php-fpm -F -R
    serve nginx -g 'daemon off;'
    ;;
  openswoole)
    if [ "$app" = laravel ] || [ "$app" = livewire ]; then
      cd "apps/$app" && serve php artisan octane:start --server=swoole --host=127.0.0.1 --port=8080 --workers="${WORKERS:-2}" --task-workers=1 --max-requests=1000000000 -q && cd - > /dev/null
    elif [ "$app" = php-via ]; then
      serve php apps/php-via/app.php
    else
      serve php "apps/$app/server.php"
    fi
    ;;
esac
exec taskset -c "$CLIENT_CPUS" php bench.php "$@"
