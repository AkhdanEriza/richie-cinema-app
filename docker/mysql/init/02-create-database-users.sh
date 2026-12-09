#!/bin/sh
set -eu

DB_DATABASE="${DB_DATABASE:-${MYSQL_DATABASE:-richie_cinema}}"
DB_ROOT_USER="${DB_ROOT_USER:-root}"
ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-${DB_ROOT_PASSWORD:-}}"
DB_APP_USERNAME="${DB_APP_USERNAME:-richie_cinema_app}"
DB_APP_PASSWORD="${DB_APP_PASSWORD:-${MYSQL_PASSWORD:-}}"
DB_MIGRATOR_USERNAME="${DB_MIGRATOR_USERNAME:-richie_cinema_migrator}"
DB_MIGRATOR_PASSWORD="${DB_MIGRATOR_PASSWORD:-}"
DB_BACKUP_USERNAME="${DB_BACKUP_USERNAME:-richie_cinema_backup}"
DB_BACKUP_PASSWORD="${DB_BACKUP_PASSWORD:-}"

validate_identifier() {
    name="$1"
    value="$2"

    if [ -z "${value}" ]; then
        echo "Missing required identifier: ${name}" >&2
        exit 1
    fi

    case "${value}" in
        *[!a-zA-Z0-9_]*)
            echo "Invalid identifier for ${name}" >&2
            exit 1
            ;;
    esac
}

escape_sql_string() {
    value="$1"
    nl='
'
    cr="$(printf '\r')"

    case "${value}" in
        *"${nl}"*|*"${cr}"*)
            echo "Password must not contain newline characters" >&2
            exit 1
            ;;
    esac

    printf '%s' "${value}" | sed -e 's/\\/\\\\/g' -e "s/'/''/g"
}

mysql_exec() {
    if [ -n "${DB_HOST:-}" ]; then
        MYSQL_PWD="${ROOT_PASSWORD}" mysql \
            --protocol=tcp \
            -h "${DB_HOST}" \
            -P "${DB_PORT:-3306}" \
            -u "${DB_ROOT_USER}" \
            "$@"
    else
        MYSQL_PWD="${ROOT_PASSWORD}" mysql \
            --protocol=socket \
            -u "${DB_ROOT_USER}" \
            "$@"
    fi
}

validate_identifier "DB_DATABASE" "${DB_DATABASE}"
validate_identifier "DB_ROOT_USER" "${DB_ROOT_USER}"
validate_identifier "DB_APP_USERNAME" "${DB_APP_USERNAME}"
validate_identifier "DB_MIGRATOR_USERNAME" "${DB_MIGRATOR_USERNAME}"
validate_identifier "DB_BACKUP_USERNAME" "${DB_BACKUP_USERNAME}"

if [ -z "${ROOT_PASSWORD}" ]; then
    echo "Missing MYSQL_ROOT_PASSWORD or DB_ROOT_PASSWORD" >&2
    exit 1
fi

provision_user() {
    username="$1"
    password="$2"
    escaped_pw="$(escape_sql_string "${password}")"

    mysql_exec <<-EOSQL
        CREATE USER IF NOT EXISTS '${username}'@'%' IDENTIFIED BY '${escaped_pw}';
        ALTER USER '${username}'@'%' IDENTIFIED BY '${escaped_pw}';
EOSQL
}

if [ -n "${DB_APP_PASSWORD}" ]; then
    provision_user "${DB_APP_USERNAME}" "${DB_APP_PASSWORD}"

    schema_grants="$(mysql_exec -N -B -e "SELECT TABLE_SCHEMA FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE = CONCAT('''', '${DB_APP_USERNAME}', '''@''%''') AND REPLACE(TABLE_SCHEMA, '\\\\_', '_') = '${DB_DATABASE}';")"
    if [ -n "${schema_grants}" ]; then
        printf '%s\n' "${schema_grants}" | while IFS= read -r schema_name; do
            [ -z "${schema_name}" ] && continue
            case "${schema_name}" in
                *[!a-zA-Z0-9_\\]*)
                    echo "Unexpected schema privilege name: ${schema_name}" >&2
                    exit 1
                    ;;
            esac
            mysql_exec <<-EOSQL
                REVOKE ALL PRIVILEGES ON \`${schema_name}\`.* FROM '${DB_APP_USERNAME}'@'%';
EOSQL
        done
    fi
fi

if [ -n "${DB_MIGRATOR_PASSWORD}" ]; then
    provision_user "${DB_MIGRATOR_USERNAME}" "${DB_MIGRATOR_PASSWORD}"
    mysql_exec <<-EOSQL
        GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
            ON \`${DB_DATABASE}\`.* TO '${DB_MIGRATOR_USERNAME}'@'%';
EOSQL
fi

if [ -n "${DB_BACKUP_PASSWORD}" ]; then
    provision_user "${DB_BACKUP_USERNAME}" "${DB_BACKUP_PASSWORD}"
    mysql_exec <<-EOSQL
        GRANT SELECT, SHOW VIEW, TRIGGER
            ON \`${DB_DATABASE}\`.* TO '${DB_BACKUP_USERNAME}'@'%';
EOSQL
fi

mysql_exec -e "FLUSH PRIVILEGES;"
