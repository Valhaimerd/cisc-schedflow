#!/bin/sh
set -eu
umask 077
make_secret() {
    path=$1
    prefix=$2
    if [ ! -s "$path" ]; then
        printf '%s' "$prefix" > "$path.new"
        head -c 32 /dev/urandom | base64 >> "$path.new"
        chmod 0444 "$path.new"
        mv "$path.new" "$path"
    fi
}
make_secret /admin/password ''
make_secret /app-secrets/password ''
make_secret /app-secrets/key 'base64:'
