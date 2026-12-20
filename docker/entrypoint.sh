#!/bin/sh
set -e
cd /app

# Render injects PORT; keep Caddy on it
PORT="${PORT:-10000}"
export SERVER_NAME=":${PORT}"

# Wait for the database (up to ~60s), then migrate
i=0
until php artisan migrate --force; do
  i=$((i+1))
  if [ "$i" -ge 12 ]; then echo "Database never became ready"; exit 1; fi
  echo "Migrate failed, retrying in 5s ($i/12)..."
  sleep 5
done

php artisan storage:link 2>/dev/null || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Free plan has no background workers: run the queue worker in this container
php artisan queue:work --sleep=3 --tries=3 --max-time=3600 &

exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
