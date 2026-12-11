#!/bin/sh
set -eu

RW_TABLES="
booking_seats
bookings
cinema_staff
cinemas
failed_jobs
film_genre
films
genres
password_reset_tokens
payment_attempts
pricing_rules
seats
showtimes
studios
tickets
users
"

APPEND_ONLY_TABLES="
audit_logs
payment_webhook_events
ticket_validations
"

NO_GRANT_TABLES="
migrations
"

MODE="apply"
if [ "$#" -gt 1 ]; then
    echo "Usage: $0 [--apply|--check]" >&2
    exit 1
elif [ "$#" -eq 1 ]; then
    case "$1" in
        --apply) MODE="apply" ;;
        --check) MODE="check" ;;
        *)
            echo "Usage: $0 [--apply|--check]" >&2
            exit 1
            ;;
    esac
fi

DB_DATABASE="${DB_DATABASE:-${MYSQL_DATABASE:-richie_cinema}}"
DB_APP_USER="${DB_APP_USER:-${DB_APP_USERNAME:-richie_cinema_app}}"
DB_ROOT_USER="${DB_ROOT_USER:-root}"
ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-${DB_ROOT_PASSWORD:-}}"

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
validate_identifier "DB_APP_USER" "${DB_APP_USER}"
validate_identifier "DB_ROOT_USER" "${DB_ROOT_USER}"

if [ -z "${ROOT_PASSWORD}" ]; then
    echo "Missing MYSQL_ROOT_PASSWORD or DB_ROOT_PASSWORD" >&2
    exit 1
fi

ALL_MAPPED="$(printf '%s\n%s\n%s\n' "${RW_TABLES}" "${APPEND_ONLY_TABLES}" "${NO_GRANT_TABLES}" | sed '/^[[:space:]]*$/d' | sort)"
UNIQUE_MAPPED="$(printf '%s\n' "${ALL_MAPPED}" | uniq)"

if [ "${ALL_MAPPED}" != "${UNIQUE_MAPPED}" ]; then
    echo "Duplicate table detected in grant mapping:" >&2
    printf '%s\n' "${ALL_MAPPED}" | uniq -d >&2
    exit 1
fi

ACTUAL_TABLES="$(mysql_exec -N -B -e "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '${DB_DATABASE}' AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME;" | sort)"

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "${TMP_DIR}"' EXIT

printf '%s\n' "${UNIQUE_MAPPED}" > "${TMP_DIR}/mapped.txt"
printf '%s\n' "${ACTUAL_TABLES}" | sed '/^[[:space:]]*$/d' > "${TMP_DIR}/actual.txt"

MISSING_IN_MAP="$(comm -23 "${TMP_DIR}/actual.txt" "${TMP_DIR}/mapped.txt")"
STALE_IN_MAP="$(comm -13 "${TMP_DIR}/actual.txt" "${TMP_DIR}/mapped.txt")"

if [ -n "${MISSING_IN_MAP}" ]; then
    echo "Unmapped tables found in database ${DB_DATABASE}:" >&2
    printf '%s\n' "${MISSING_IN_MAP}" >&2
    exit 1
fi

if [ -n "${STALE_IN_MAP}" ]; then
    echo "Mapped tables not found in database ${DB_DATABASE}:" >&2
    printf '%s\n' "${STALE_IN_MAP}" >&2
    exit 1
fi

if [ "${MODE}" = "check" ]; then
    echo "Grant mapping verified for ${DB_DATABASE}."
    exit 0
fi

USER_EXISTS="$(mysql_exec -N -B -e "SELECT COUNT(*) FROM mysql.user WHERE User = '${DB_APP_USER}' AND Host = '%';")"
if [ "${USER_EXISTS}" = "0" ]; then
    echo "Database user '${DB_APP_USER}'@'%' does not exist." >&2
    exit 1
fi

SCHEMA_GRANTS="$(mysql_exec -N -B -e "SELECT TABLE_SCHEMA FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE = CONCAT('''', '${DB_APP_USER}', '''@''%''') AND REPLACE(TABLE_SCHEMA, '\\\\_', '_') = '${DB_DATABASE}';")"
if [ -n "${SCHEMA_GRANTS}" ]; then
    printf '%s\n' "${SCHEMA_GRANTS}" | while IFS= read -r schema_name; do
        [ -z "${schema_name}" ] && continue
        case "${schema_name}" in
            *[!a-zA-Z0-9_\\]*)
                echo "Unexpected schema privilege name: ${schema_name}" >&2
                exit 1
                ;;
        esac
        mysql_exec <<-EOSQL
            REVOKE ALL PRIVILEGES ON \`${schema_name}\`.* FROM '${DB_APP_USER}'@'%';
EOSQL
    done
fi

for tbl in ${RW_TABLES}; do
    validate_identifier "RW_TABLE" "${tbl}"
    mysql_exec <<-EOSQL
        GRANT SELECT, INSERT, UPDATE, DELETE ON \`${DB_DATABASE}\`.\`${tbl}\` TO '${DB_APP_USER}'@'%';
EOSQL
done

for tbl in ${APPEND_ONLY_TABLES}; do
    validate_identifier "APPEND_ONLY_TABLE" "${tbl}"
    mysql_exec <<-EOSQL
        GRANT SELECT, INSERT ON \`${DB_DATABASE}\`.\`${tbl}\` TO '${DB_APP_USER}'@'%';
EOSQL
done

is_in_list() {
    target="$1"
    list="$2"
    for item in ${list}; do
        if [ "${item}" = "${target}" ]; then
            return 0
        fi
    done
    return 1
}

TABLE_PRIVS="$(mysql_exec -N -B -e "SELECT TABLE_NAME, PRIVILEGE_TYPE FROM information_schema.TABLE_PRIVILEGES WHERE GRANTEE = CONCAT('''', '${DB_APP_USER}', '''@''%''') AND TABLE_SCHEMA = '${DB_DATABASE}' ORDER BY TABLE_NAME, PRIVILEGE_TYPE;")"
if [ -n "${TABLE_PRIVS}" ]; then
    printf '%s\n' "${TABLE_PRIVS}" | while IFS="$(printf '\t')" read -r granted_table priv_type; do
        [ -z "${granted_table}" ] && continue
        validate_identifier "TABLE_NAME" "${granted_table}"

        case "${priv_type}" in
            *[!A-Z_\ ]*)
                echo "Unexpected privilege type: ${priv_type}" >&2
                exit 1
                ;;
        esac

        if is_in_list "${granted_table}" "${RW_TABLES}"; then
            case "${priv_type}" in
                SELECT|INSERT|UPDATE|DELETE) continue ;;
            esac
        elif is_in_list "${granted_table}" "${APPEND_ONLY_TABLES}"; then
            case "${priv_type}" in
                SELECT|INSERT) continue ;;
            esac
        fi

        mysql_exec <<-EOSQL
            REVOKE ${priv_type} ON \`${DB_DATABASE}\`.\`${granted_table}\` FROM '${DB_APP_USER}'@'%';
EOSQL
    done
fi

mysql_exec -e "FLUSH PRIVILEGES;"
echo "Applied per-table grants for '${DB_APP_USER}'@'%' on ${DB_DATABASE}."
