#!/bin/sh
set -eu
APP_KEY=$(cat /app-secrets/key)
DB_PASSWORD=$(cat /app-secrets/password)
export APP_KEY DB_PASSWORD
exec sh /app/docker/start.sh "$@"
