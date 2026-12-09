#!/usr/bin/env bash
# VaultChat one-command test runner.
#
# Runs BOTH suites end-to-end against the real Docker stack:
#   1. unit_tests/  -> PHPUnit inside a dev-dependency container ("test" profile),
#                      against an isolated PostgreSQL 'vaultchat_test' database.
#   2. API_tests/   -> curl/bash against the live HTTP API (localhost:8080),
#                      using data seeded by the application.
#
# Prints a per-case PASS/FAIL line for every test and a combined summary:
#   Total / Passed / Failed.
# Exit code is 0 only when every case passes. The script is repeatable: it can
# be run multiple times without manual cleanup.
#
# Requirements: docker (with the compose plugin), curl, jq. No Python.
set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT_DIR"

BASE_URL="${BASE_URL:-http://localhost:8080}"
ARTIFACTS_DIR="$ROOT_DIR/.test-artifacts"
JUNIT_PATH="$ARTIFACTS_DIR/unit-junit.xml"

# Choose the docker compose invocation (plugin vs legacy binary).
if docker compose version >/dev/null 2>&1; then
    DC="docker compose"
elif command -v docker-compose >/dev/null 2>&1; then
    DC="docker-compose"
else
    echo "ERROR: docker compose is required but was not found." >&2
    exit 2
fi

GREEN=''; RED=''; BOLD=''; RESET=''
if [ -t 1 ]; then
    GREEN='\033[0;32m'; RED='\033[0;31m'; BOLD='\033[1m'; RESET='\033[0m'
fi

UNIT_TOTAL=0; UNIT_PASSED=0; UNIT_FAILED=0
API_TOTAL=0;  API_PASSED=0;  API_FAILED=0

line() { printf '%s\n' "----------------------------------------------------------------------"; }

print_case() {
    # print_case <PASS|FAIL> <name>
    if [ "$1" = "PASS" ]; then
        printf "${GREEN}PASS${RESET}  %s\n" "$2"
    else
        printf "${RED}FAIL${RESET}  %s\n" "$2"
    fi
}

cleanup() {
    rc=$?
    echo
    echo "Cleaning up test runner container..."
    $DC rm -fsv tests >/dev/null 2>&1
    exit "$rc"
}
trap cleanup EXIT

mkdir -p "$ARTIFACTS_DIR"
rm -f "$JUNIT_PATH"

# ===========================================================================
# Phase 1: Unit tests (PHPUnit in the "test" profile container).
# ===========================================================================
echo
printf "${BOLD}== Phase 1: Unit tests (PHPUnit) ==${RESET}\n"
line

echo "Building images and starting the database..."
if ! $DC build db; then
    echo "ERROR: failed to build the database image." >&2
    exit 1
fi
$DC up -d db >/dev/null 2>&1

echo "Building the test image (installs dev dependencies)..."
if ! $DC --profile test build tests; then
    echo "ERROR: failed to build the test image." >&2
    exit 1
fi

echo "Running PHPUnit suite inside the container..."
# --abort-on-container-exit makes compose return the test container's exit code.
$DC --profile test run --rm tests >/tmp/vc_unit_stdout 2>&1
UNIT_RUN_RC=$?
cat /tmp/vc_unit_stdout

echo
echo "Per-case unit results:"

if [ -f "$JUNIT_PATH" ]; then
    # Parse the JUnit XML with a pure-bash/grep approach (no Python).
    # Each <testcase .../> or <testcase>...</testcase> is one case; a nested
    # <failure> or <error> marks it failed.
    while IFS=$'\t' read -r status name; do
        [ -z "$name" ] && continue
        UNIT_TOTAL=$((UNIT_TOTAL + 1))
        if [ "$status" = "PASS" ]; then
            UNIT_PASSED=$((UNIT_PASSED + 1))
        else
            UNIT_FAILED=$((UNIT_FAILED + 1))
        fi
        print_case "$status" "unit: $name"
    done < <(
        awk '
            # Collapse the XML to one testcase per record by tracking state.
            /<testcase/ {
                # Extract class and name attributes.
                cls = $0; sub(/.*classname="/, "", cls); sub(/".*/, "", cls);
                nm  = $0; sub(/.*name="/, "", nm);        sub(/".*/, "", nm);
                # Self-closed testcase => immediate pass.
                if ($0 ~ /\/>/) {
                    printf "PASS\t%s::%s\n", cls, nm;
                    next;
                }
                # Open testcase: look ahead for failure/error before the close.
                pending_cls = cls; pending_nm = nm; failed = 0; open = 1;
                next;
            }
            open && (/<failure/ || /<error/) { failed = 1 }
            open && /<\/testcase>/ {
                printf "%s\t%s::%s\n", (failed ? "FAIL" : "PASS"), pending_cls, pending_nm;
                open = 0;
            }
        ' "$JUNIT_PATH"
    )
fi

if [ "$UNIT_TOTAL" -eq 0 ]; then
    # No JUnit report produced -> treat as a single failed case so the run is
    # not silently green.
    UNIT_TOTAL=1
    UNIT_FAILED=1
    print_case "FAIL" "unit: PHPUnit produced no results (see output above)"
fi

# ===========================================================================
# Phase 2: API tests (curl/bash against the live stack).
# ===========================================================================
echo
printf "${BOLD}== Phase 2: API tests (curl) ==${RESET}\n"
line

echo "Starting the full application stack..."
$DC up -d --build db app web queue scheduler
echo "Waiting for the application to finish migrations/seeds and serve traffic..."

# run_api_tests.sh waits on /up internally; just invoke it.
chmod +x "$ROOT_DIR/API_tests/run_api_tests.sh"
BASE_URL="$BASE_URL" "$ROOT_DIR/API_tests/run_api_tests.sh" >/tmp/vc_api_stdout 2>&1
API_RUN_RC=$?

# Re-print per-case lines from the API suite with unified formatting, and read
# the machine-readable summary.
while IFS= read -r ln; do
    case "$ln" in
        PASS:*) print_case "PASS" "api: ${ln#PASS: }" ;;
        FAIL:*) print_case "FAIL" "api: ${ln#FAIL: }" ;;
        API_SUMMARY*)
            API_TOTAL=$(printf '%s' "$ln"  | sed -n 's/.*total=\([0-9]*\).*/\1/p')
            API_PASSED=$(printf '%s' "$ln" | sed -n 's/.*passed=\([0-9]*\).*/\1/p')
            API_FAILED=$(printf '%s' "$ln" | sed -n 's/.*failed=\([0-9]*\).*/\1/p')
            ;;
    esac
done < /tmp/vc_api_stdout

# Fallback if the summary line was missing (suite crashed early).
if [ -z "${API_TOTAL:-}" ] || [ "$API_TOTAL" -eq 0 ]; then
    echo "----- raw API output -----"
    cat /tmp/vc_api_stdout
    API_TOTAL=${API_TOTAL:-1}
    API_FAILED=${API_FAILED:-1}
fi

# ===========================================================================
# Combined summary.
# ===========================================================================
TOTAL=$((UNIT_TOTAL + API_TOTAL))
PASSED=$((UNIT_PASSED + API_PASSED))
FAILED=$((UNIT_FAILED + API_FAILED))

echo
printf "${BOLD}== Test summary ==${RESET}\n"
line
printf "Unit tests : Total %3d | Passed %3d | Failed %3d\n" "$UNIT_TOTAL" "$UNIT_PASSED" "$UNIT_FAILED"
printf "API tests  : Total %3d | Passed %3d | Failed %3d\n" "$API_TOTAL"  "$API_PASSED"  "$API_FAILED"
line
printf "${BOLD}TOTAL      : Total %3d | Passed %3d | Failed %3d${RESET}\n" "$TOTAL" "$PASSED" "$FAILED"
line

if [ "$FAILED" -eq 0 ] && [ "$TOTAL" -gt 0 ]; then
    printf "${GREEN}${BOLD}ALL TESTS PASSED${RESET}\n"
    exit 0
fi

printf "${RED}${BOLD}SOME TESTS FAILED${RESET}\n"
exit 1
