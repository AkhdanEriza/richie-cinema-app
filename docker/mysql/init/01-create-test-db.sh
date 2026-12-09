#!/bin/sh
set -eu

mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<-EOSQL
    CREATE DATABASE IF NOT EXISTS \`richie_cinema_test\`
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci;
EOSQL

if [ -n "${MYSQL_USER:-}" ]; then
    case "${MYSQL_USER}" in
        *[!a-zA-Z0-9_]*)
            echo "Invalid MYSQL_USER value" >&2
            exit 1
            ;;
    esac
    mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<-EOSQL
        GRANT ALL PRIVILEGES ON \`richie_cinema_test\`.* TO '${MYSQL_USER}'@'%';
        FLUSH PRIVILEGES;
EOSQL
fi
