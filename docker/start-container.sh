#!/bin/sh
set -eu

PORT="${PORT:-10000}"
case "$PORT" in
    ''|*[!0-9]*)
        echo "PORT must be a numeric TCP port" >&2
        exit 1
        ;;
esac
if [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
    echo "PORT must be between 1 and 65535" >&2
    exit 1
fi
sed -i "s/10000/${PORT}/g" /etc/apache2/sites-available/000-default.conf

: "${TS_AUTHKEY:?TS_AUTHKEY must be configured as a Render secret}"

tailscale_pid=
gost_pid=
reverb_pid=
apache_pid=

cleanup() {
    for pid in $apache_pid $reverb_pid $gost_pid $tailscale_pid; do
        kill "$pid" 2>/dev/null || true
    done
    for pid in $apache_pid $reverb_pid $gost_pid $tailscale_pid; do
        wait "$pid" 2>/dev/null || true
    done
}
trap cleanup EXIT
trap 'exit 0' INT TERM

wait_for_tcp_port() {
    service_name=$1
    port=$2
    service_pid=$3
    attempt=0

    while [ "$attempt" -lt 30 ]; do
        if php -r '$socket = @fsockopen("127.0.0.1", (int) $argv[1], $errno, $error, 1); if ($socket === false) { exit(1); } fclose($socket);' "$port"; then
            echo "$service_name is listening on 127.0.0.1:$port"
            return 0
        fi
        if ! kill -0 "$service_pid" 2>/dev/null; then
            echo "$service_name stopped before port $port became ready" >&2
            return 1
        fi
        attempt=$((attempt + 1))
        sleep 1
    done

    echo "Timed out waiting for $service_name on 127.0.0.1:$port" >&2
    return 1
}

wait_for_mysql_connection() {
    attempt=0

    while [ "$attempt" -lt 15 ]; do
        if php -r '$dsn = "mysql:host=127.0.0.1;port=3307;dbname=" . getenv("DB_DATABASE") . ";charset=utf8mb4"; try { new PDO($dsn, getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]); } catch (Throwable $e) { exit(1); }'; then
            echo "Authenticated MySQL connection established through Tailscale and GOST"
            return 0
        fi
        if ! kill -0 "$gost_pid" 2>/dev/null; then
            echo "GOST stopped before the MySQL tunnel became ready" >&2
            return 1
        fi
        if ! kill -0 "$tailscale_pid" 2>/dev/null; then
            echo "Tailscale stopped before the MySQL tunnel became ready" >&2
            return 1
        fi
        attempt=$((attempt + 1))
        sleep 1
    done

    echo "Timed out waiting for an authenticated MySQL connection through the Tailscale/GOST tunnel" >&2
    return 1
}

mkdir -p /var/run/tailscale
env -u TS_AUTHKEY tailscaled --state=mem: --tun=userspace-networking \
    --socks5-server=127.0.0.1:1055 &
tailscale_pid=$!

attempt=0
until [ -S /var/run/tailscale/tailscaled.sock ]; do
    if ! kill -0 "$tailscale_pid" 2>/dev/null; then
        echo "Tailscale daemon stopped before its control socket was ready" >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 30 ]; then
        echo "Timed out waiting for the Tailscale control socket" >&2
        exit 1
    fi
    sleep 1
done

if ! tailscale up --auth-key="$TS_AUTHKEY" --hostname=sigdi-render --accept-dns=false; then
    echo "Tailscale authentication failed; check the Render TS_AUTHKEY secret and tailnet policy" >&2
    exit 1
fi
unset TS_AUTHKEY

if ! wait_for_tcp_port "Tailscale SOCKS5 proxy" 1055 "$tailscale_pid"; then
    exit 1
fi

gost -L=tcp://127.0.0.1:3307/100.69.214.94:3306 \
    -F=socks5://127.0.0.1:1055 &
gost_pid=$!

if ! wait_for_mysql_connection; then
    exit 1
fi

start_reverb() {
    php artisan reverb:start --host=127.0.0.1 --port=8080 &
    reverb_pid=$!
}

start_reverb

if ! wait_for_tcp_port "Laravel Reverb" 8080 "$reverb_pid"; then
    exit 1
fi

apache2-foreground &
apache_pid=$!

if ! wait_for_tcp_port "Apache" "$PORT" "$apache_pid"; then
    exit 1
fi

while :; do
    for service in "Apache:$apache_pid" "GOST:$gost_pid" "Tailscale:$tailscale_pid"; do
        service_name=${service%%:*}
        service_pid=${service#*:}
        if ! kill -0 "$service_pid" 2>/dev/null; then
            echo "$service_name stopped unexpectedly; shutting down the container" >&2
            exit 1
        fi
    done

    if ! kill -0 "$reverb_pid" 2>/dev/null; then
        reverb_status=0
        wait "$reverb_pid" || reverb_status=$?
        echo "Laravel Reverb exited with status $reverb_status; restarting it" >&2
        start_reverb
        if ! wait_for_tcp_port "Laravel Reverb" 8080 "$reverb_pid"; then
            echo "Laravel Reverb failed to restart; shutting down the container" >&2
            exit 1
        fi
    fi

    sleep 2
done
