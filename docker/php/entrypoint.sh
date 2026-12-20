#!/bin/sh
set -e
mkdir -p /app/runtime
chown -R www-data:www-data /app/runtime
exec docker-php-entrypoint "$@"
