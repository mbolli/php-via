#!/bin/bash
# Builds the image and runs every target through every scenario, results as JSON lines in results.jsonl.
#   ./run.sh                                  everything, 3 rounds
#   ROUNDS=1 TARGETS="slim:fpm php-via:openswoole" SCENARIOS=page ./run.sh
set -e
cd "$(dirname "$0")"
: "${SERVER_CPUS:=2,4}" "${CLIENT_CPUS:=6-11}" "${ROUNDS:=3}" "${FPM_CHILDREN:=8}" "${OUT:=results.jsonl}"
: "${TARGETS:=plain:fpm slim:fpm symfony:fpm laravel:fpm livewire:fpm symfony-mercure:fpm slim:openswoole symfony:openswoole symfony-mercure:openswoole laravel:openswoole livewire:openswoole php-via:openswoole}"
: "${SCENARIOS:=page action live board idle block}"
[ -n "$NO_BUILD" ] || docker build -q -t php-via-bench -f Dockerfile ../.. > /dev/null
for round in $(seq "$ROUNDS"); do
  for scenario in $SCENARIOS; do
    # Every other round runs in reverse, so a drift of the machine does not favour one end of the list.
    list=$TARGETS; [ $((round % 2)) = 1 ] || list=$(echo "$TARGETS" | tr ' ' '\n' | tac)
    for target in $list; do
      # Mercure only changes how open tabs hear about a change; the rest is plain Symfony.
      case $target-$scenario in symfony-mercure:*-live | symfony-mercure:*-board) ;; symfony-mercure:*) continue ;; esac
      # One worker, so the result does not depend on which worker the slow visitors land on; half of them, as it has one core.
      workers=$WORKERS extra=
      case $target-$scenario in *:openswoole-block) [ -n "$WORKERS" ] || { workers=1; extra=slow=2; } ;; esac
      docker run --rm --init --cpuset-cpus "$SERVER_CPUS,$CLIENT_CPUS" --memory 4g --tmpfs /tmp:exec --shm-size 512m --network none \
        -e SERVER_CPUS="$SERVER_CPUS" -e CLIENT_CPUS="$CLIENT_CPUS" -e FPM_CHILDREN="$FPM_CHILDREN" -e WORKERS="$workers" \
        php-via-bench "$target" "$scenario" round="$round" $extra $OPTIONS | tee -a "$OUT"
    done
  done
done
