#!/bin/bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
LOG_FILE="${PROJECT_DIR}/storage/logs/local-admin-abuse-push.log"
PHP_BIN="${PHP_BIN:-/opt/homebrew/bin/php}"

mkdir -p "$(dirname "${LOG_FILE}")"
cd "${PROJECT_DIR}"

{
    echo "[$(date -u '+%Y-%m-%dT%H:%M:%SZ')] Starting local admin-abuse auto-collect & push..."
    "${PHP_BIN}" artisan seo:sab-admin-abuse-log --auto-collect --push
    echo "[$(date -u '+%Y-%m-%dT%H:%M:%SZ')] Done."
} >> "${LOG_FILE}" 2>&1
