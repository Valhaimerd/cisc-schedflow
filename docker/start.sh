#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    if [ "${APP_ENV:-local}" = production ]; then
        echo "Set a stable APP_KEY before starting SchedFlow in production." >&2
        exit 1
    fi
    APP_KEY=$(php artisan key:generate --show --no-ansi --no-interaction)
    export APP_KEY
fi

if [ -n "${SUPABASE_DB_CA_CERT:-}" ]; then
    PGSSLROOTCERT=$(mktemp)
    printf '%s\n' "$SUPABASE_DB_CA_CERT" > "$PGSSLROOTCERT"
    export PGSSLROOTCERT
    unset SUPABASE_DB_CA_CERT
fi

if [ "$#" -gt 0 ]; then
    exec "$@"
fi
exec frankenphp run --config /etc/frankenphp/Caddyfile
