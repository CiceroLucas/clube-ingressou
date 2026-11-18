#!/bin/sh
set -eu
if [ "$1" = "php" ] && [ "${3:-}" = "serve" ]; then
  mkdir -p "$(dirname "$DB_DATABASE")"
  touch "$DB_DATABASE"
  php artisan migrate --force
  php artisan db:seed --force
fi
exec "$@"
