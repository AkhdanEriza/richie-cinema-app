#!/bin/sh
set -eu

umask 077
cp /etc/redis/redis.conf /tmp/redis.conf

if [ -n "${REDIS_PASSWORD:-}" ]; then
    nl='
'
    case "$REDIS_PASSWORD" in
        *"$nl"*)
            echo "REDIS_PASSWORD contains invalid control characters" >&2
            exit 1
            ;;
    esac
    if printf '%s' "$REDIS_PASSWORD" | LC_ALL=C grep -q '[[:cntrl:]]'; then
        echo "REDIS_PASSWORD contains invalid control characters" >&2
        exit 1
    fi
    escaped_password=$(printf '%s' "$REDIS_PASSWORD" | sed 's/\\/\\\\/g; s/"/\\"/g')
    printf 'requirepass "%s"\n' "$escaped_password" >> /tmp/redis.conf
fi

exec redis-server /tmp/redis.conf
