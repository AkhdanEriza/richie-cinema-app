#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:-http://127.0.0.1:8000}"
BASE_URL="${BASE_URL%/}"

check_headers_on_path() {
    local path="$1"
    local expected_status="$2"
    local expected_camera_policy="$3"

    local raw_headers
    raw_headers="$(curl -sSI "${BASE_URL}${path}" | tr -d '\r')"

    local status_code
    status_code="$(printf '%s\n' "${raw_headers}" | awk 'NR==1 { print $2 }')"

    if [[ "${status_code}" != "${expected_status}" ]]; then
        echo "FAIL [${path}]: expected HTTP ${expected_status}, got ${status_code}" >&2
        exit 1
    fi

    local required_headers=(
        "strict-transport-security: max-age=31536000; includeSubDomains"
        "x-content-type-options: nosniff"
        "referrer-policy: strict-origin-when-cross-origin"
        "x-frame-options: DENY"
        "cross-origin-opener-policy: same-origin"
        "cross-origin-resource-policy: same-origin"
    )

    local lowered_headers
    lowered_headers="$(printf '%s\n' "${raw_headers}" | tr '[:upper:]' '[:lower:]')"

    for expected_line in "${required_headers[@]}"; do
        local lowered_expected
        lowered_expected="$(printf '%s' "${expected_line}" | tr '[:upper:]' '[:lower:]')"
        if ! grep -Fqx "${lowered_expected}" <<< "${lowered_headers}"; then
            echo "FAIL [${path}]: missing header '${expected_line}'" >&2
            exit 1
        fi
    done

    if ! grep -Eq '^content-security-policy-report-only: .*default-src '\''self'\''' <<< "${lowered_headers}"; then
        echo "FAIL [${path}]: missing Content-Security-Policy-Report-Only header" >&2
        exit 1
    fi

    if ! grep -Fq "permissions-policy: ${expected_camera_policy}" <<< "${lowered_headers}"; then
        echo "FAIL [${path}]: expected Permissions-Policy '${expected_camera_policy}'" >&2
        exit 1
    fi

    if grep -Eq '^x-powered-by:' <<< "${lowered_headers}"; then
        echo "FAIL [${path}]: unexpected X-Powered-By header exposed" >&2
        exit 1
    fi

    if grep -Eq '^server: nginx/[0-9]' <<< "${lowered_headers}"; then
        echo "FAIL [${path}]: nginx version exposed in Server header" >&2
        exit 1
    fi

    echo "PASS [${path}] (HTTP ${status_code}, ${expected_camera_policy})"
}

check_blocked_path() {
    local path="$1"
    local status_code
    status_code="$(curl -sS -o /dev/null -w '%{http_code}' "${BASE_URL}${path}")"

    if [[ "${status_code}" != "403" && "${status_code}" != "404" ]]; then
        echo "FAIL [${path}]: expected HTTP 403 or 404, got ${status_code}" >&2
        exit 1
    fi

    echo "PASS [${path}] blocked with HTTP ${status_code}"
}

check_headers_on_path "/" "200" "camera=(), microphone=(), geolocation=(), payment=()"
check_headers_on_path "/favicon.svg" "200" "camera=(), microphone=(), geolocation=(), payment=()"

if [[ -f "public/build/manifest.json" ]]; then
    check_headers_on_path "/build/manifest.json" "200" "camera=(), microphone=(), geolocation=(), payment=()"
fi

check_headers_on_path "/halaman-tidak-ditemukan-check" "404" "camera=(), microphone=(), geolocation=(), payment=()"
check_headers_on_path "/validator" "404" "camera=(self), microphone=(), geolocation=(), payment=()"

check_blocked_path "/.env"
check_blocked_path "/.git/HEAD"
check_blocked_path "/vendor/autoload.php"
check_blocked_path "/composer.json"
