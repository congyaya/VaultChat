#!/usr/bin/env bash
# Unit-test entrypoint for the "test" Compose service.
#
# Prepares an isolated PostgreSQL test database (so the production data seeded
# into the primary database is never touched), then runs the PHPUnit suite.
# A JUnit XML report is written to the bind-mounted artifacts directory so the
# host-side run_tests.sh can render per-case PASS/FAIL output.
set -uo pipefail

APP_DIR=/var/www/html
cd "$APP_DIR"

DB_HOST="${DB_HOST:-db}"
DB_PORT="${DB_PORT:-5432}"
DB_USERNAME="${DB_USERNAME:-vaultchat}"
DB_PASSWORD="${DB_PASSWORD:-vaultchat_secret}"
TEST_DB="${DB_DATABASE:-vaultchat_test}"

ARTIFACTS_DIR="${ARTIFACTS_DIR:-$APP_DIR/.test-artifacts}"
JUNIT_PATH="${JUNIT_PATH:-$ARTIFACTS_DIR/unit-junit.xml}"
mkdir -p "$ARTIFACTS_DIR"

echo "[unit] Waiting for PostgreSQL at ${DB_HOST}:${DB_PORT}..."
until pg_isready -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" >/dev/null 2>&1; do
    sleep 2
done

# Create the dedicated test database if it does not already exist (idempotent).
echo "[unit] Ensuring test database '${TEST_DB}' exists..."
export PGPASSWORD="$DB_PASSWORD"
if ! psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres -tAc \
        "SELECT 1 FROM pg_database WHERE datname='${TEST_DB}'" | grep -q 1; then
    createdb -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" "$TEST_DB"
    echo "[unit] Created database '${TEST_DB}'."
else
    echo "[unit] Database '${TEST_DB}' already present."
fi

echo "[unit] Running PHPUnit..."
php vendor/bin/phpunit \
    --colors=never \
    --log-junit "$JUNIT_PATH" \
    "$@"
exit $?
