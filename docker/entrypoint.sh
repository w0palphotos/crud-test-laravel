#!/bin/sh
set -e

# Dokploy runs one replica and sets RUN_MIGRATIONS=true. Vercel leaves it off:
# concurrent serverless cold starts would race over the migrations table.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
