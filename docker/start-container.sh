#!/bin/sh
set -eu

php artisan reverb:start --host=127.0.0.1 --port=8080 &
reverb_pid=$!

apache2-foreground &
apache_pid=$!

stop_services() {
    kill "$reverb_pid" "$apache_pid" 2>/dev/null || true
}
trap stop_services INT TERM

while kill -0 "$apache_pid" 2>/dev/null; do
    if ! kill -0 "$reverb_pid" 2>/dev/null; then
        echo "Laravel Reverb stopped unexpectedly" >&2
        kill "$apache_pid" 2>/dev/null || true
        wait "$apache_pid" || true
        exit 1
    fi
    sleep 2
done

wait "$apache_pid"
