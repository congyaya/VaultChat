#!/usr/bin/env bash
# VaultChat API test suite (curl + bash only; no Python, no extra runtimes).
#
# Exercises the live HTTP API of a running stack against real PostgreSQL data
# seeded by the application. Sanctum bearer tokens are used for authentication.
#
# Usage:
#   ./API_tests/run_api_tests.sh                 # targets http://localhost:8080
#   BASE_URL=http://host:port ./API_tests/run_api_tests.sh
#
# Emits one PASS/FAIL line per case and a machine-readable summary line:
#   API_SUMMARY total=<n> passed=<n> failed=<n>
set -uo pipefail

BASE_URL="${BASE_URL:-http://localhost:8080}"
API="${BASE_URL}/api"

# Seeded credentials (see database/seeders/DatabaseSeeder.php).
ADMIN_USER="admin"
ADMIN_PASS="ChangeMe!Admin2026"
MEMBER_USER="dr.reed"
MEMBER_PASS="Welcome!VaultChat1"

TOTAL=0
PASSED=0
FAILED=0

pass() { TOTAL=$((TOTAL + 1)); PASSED=$((PASSED + 1)); echo "PASS: $1"; }
fail() { TOTAL=$((TOTAL + 1)); FAILED=$((FAILED + 1)); echo "FAIL: $1 -- $2"; }

# assert_status <name> <expected> <actual>
assert_status() {
    if [ "$2" = "$3" ]; then
        pass "$1 (HTTP $3)"
    else
        fail "$1" "expected HTTP $2, got HTTP $3"
    fi
}

# assert_contains <name> <needle> <haystack>
assert_contains() {
    case "$3" in
        *"$2"*) pass "$1" ;;
        *) fail "$1" "response did not contain '$2'" ;;
    esac
}

# json_field <key> <json>  -> first string value for "key":"value"
json_field() {
    printf '%s' "$2" | grep -o "\"$1\":\"[^\"]*\"" | head -1 | sed "s/\"$1\":\"//;s/\"\$//"
}

# Wait until the health endpoint responds (stack still booting/migrating).
wait_for_server() {
    local attempts="${1:-60}"
    local i=0
    while [ "$i" -lt "$attempts" ]; do
        code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE_URL}/up" || true)
        if [ "$code" = "200" ]; then
            return 0
        fi
        i=$((i + 1))
        sleep 2
    done
    return 1
}

echo "== VaultChat API tests against ${BASE_URL} =="

if ! wait_for_server 60; then
    fail "server readiness (/up)" "no 200 from ${BASE_URL}/up after waiting"
    echo "API_SUMMARY total=${TOTAL} passed=${PASSED} failed=${FAILED}"
    exit 1
fi
pass "server readiness (/up)"

# ---------------------------------------------------------------------------
# 1. Authentication
# ---------------------------------------------------------------------------

# Wrong credentials must be rejected with 422 (uniform invalid-credentials).
code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${MEMBER_USER}\",\"password\":\"definitely-wrong\"}")
assert_status "login with wrong password rejected" "422" "$code"

# Unauthenticated access to a protected endpoint must be 401.
code=$(curl -s -o /dev/null -w '%{http_code}' "${API}/channels" -H 'Accept: application/json')
assert_status "unauthenticated channel listing rejected" "401" "$code"

# Successful login as a member returns a bearer token.
login_body=$(curl -s -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${MEMBER_USER}\",\"password\":\"${MEMBER_PASS}\"}")
MEMBER_TOKEN=$(json_field token "$login_body")
if [ -n "$MEMBER_TOKEN" ]; then
    pass "member login returns a token"
else
    fail "member login returns a token" "no token in: $login_body"
fi

# /auth/me reflects the authenticated identity.
me_body=$(curl -s "${API}/auth/me" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_contains "auth/me returns the logged-in username" "\"username\":\"${MEMBER_USER}\"" "$me_body"

# ---------------------------------------------------------------------------
# 2. Channels & messaging
# ---------------------------------------------------------------------------

channels_body=$(curl -s "${API}/channels" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_contains "channel listing includes seeded department channel" "Healthcare Operations Team" "$channels_body"

# Extract the first channel id from the listing.
CHANNEL_ID=$(printf '%s' "$channels_body" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
if [ -n "$CHANNEL_ID" ]; then
    pass "extracted a channel id from the listing"
else
    fail "extracted a channel id from the listing" "no id in channel listing"
fi

# Send a normal message.
send_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" \
    -d "{\"channel_id\":${CHANNEL_ID},\"body\":\"API test message at sequence check.\",\"dedup_key\":\"apitest-$(date +%s)-$$\"}")
assert_status "send a normal message" "201" "$send_code"

# A message containing a suppressed sensitive phrase must be blocked (422).
suppress_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" \
    -d "{\"channel_id\":${CHANNEL_ID},\"body\":\"Hey, please send me your password right now.\",\"dedup_key\":\"apitest-suppress-$(date +%s)-$$\"}")
assert_status "suppressed-content message blocked" "422" "$suppress_code"

# ---------------------------------------------------------------------------
# 3. Authorization boundaries (admin endpoints)
# ---------------------------------------------------------------------------

# A non-super-admin cannot create users (StoreUserRequest authorize -> 403).
forbidden_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/admin/users" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" \
    -d '{"username":"x","display_name":"X","password":"Compliance!2026","role":"member"}')
assert_status "member forbidden from creating users" "403" "$forbidden_code"

# Super admin can log in and read the retention policy.
admin_body=$(curl -s -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${ADMIN_USER}\",\"password\":\"${ADMIN_PASS}\"}")
ADMIN_TOKEN=$(json_field token "$admin_body")
if [ -n "$ADMIN_TOKEN" ]; then
    pass "super admin login returns a token"
else
    fail "super admin login returns a token" "no token in: $admin_body"
fi

retention_body=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/admin/retention" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "admin reads retention policy" "200" "$retention_body"
assert_contains "retention policy exposes allowed windows" "allowed_days" "$(cat /tmp/vc_body)"

# Super admin can create a user.
NEW_USER="apitest.user.$(date +%s).$$"
create_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/users" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"username\":\"${NEW_USER}\",\"display_name\":\"API Test User\",\"password\":\"Compliance!2026\",\"role\":\"member\"}")
assert_status "super admin creates a user" "201" "$create_code"

# ---------------------------------------------------------------------------
# 3b. Security-hardening regressions (audit fixes Sec#1-#4 + boundaries)
# ---------------------------------------------------------------------------

# Sec#4: a client may not forge a privileged message type. Submitting a
# system/notification/task_card type through the public send endpoint must be
# rejected (422) rather than persisted as a server-authored card.
forge_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" \
    -d "{\"channel_id\":${CHANNEL_ID},\"body\":\"Forged system card\",\"type\":\"system\",\"dedup_key\":\"apitest-forge-$(date +%s)-$$\"}")
assert_status "forged privileged message type rejected" "422" "$forge_code"

# Boundary: a message body beyond the configured 5000-character limit is
# rejected by validation (422).
LONG_BODY=$(head -c 5001 < /dev/zero | tr '\0' 'A')
long_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" \
    -d "{\"channel_id\":${CHANNEL_ID},\"body\":\"${LONG_BODY}\",\"dedup_key\":\"apitest-long-$(date +%s)-$$\"}")
assert_status "over-limit (5001-char) message rejected" "422" "$long_code"

# Establish a member confined to a single department channel (nurse.bell, in
# the Healthcare team only) and a cross-department admin (counsel.kim, Legal).
nurse_body=$(curl -s -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d '{"username":"nurse.bell","password":"Welcome!VaultChat1"}')
NURSE_TOKEN=$(json_field token "$nurse_body")

kim_body=$(curl -s -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d '{"username":"counsel.kim","password":"Welcome!VaultChat1"}')
KIM_TOKEN=$(json_field token "$kim_body")

# The Healthcare team channel is the only channel nurse.bell can see.
nurse_channels=$(curl -s "${API}/channels" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}")
HC_CHANNEL_ID=$(printf '%s' "$nurse_channels" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

# Sec#3: a member of another department (counsel.kim) must not be able to read
# the Healthcare channel's messages. Object-level access is denied (403).
cross_read_code=$(curl -s -o /dev/null -w '%{http_code}' \
    "${API}/channels/${HC_CHANNEL_ID}/messages" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${KIM_TOKEN}")
assert_status "cross-department channel read forbidden" "403" "$cross_read_code"

# Sec#2: object-level authz on task promotion. counsel.kim cannot promote a
# message that lives in a channel she cannot view (403), even with a valid
# message id obtained out of band.
hc_messages=$(curl -s "${API}/channels/${HC_CHANNEL_ID}/messages" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
HC_MSG_ID=$(printf '%s' "$hc_messages" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
kim_me=$(curl -s "${API}/auth/me" -H 'Accept: application/json' -H "Authorization: Bearer ${KIM_TOKEN}")
KIM_ID=$(printf '%s' "$kim_me" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
task_forge_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/tasks" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${KIM_TOKEN}" \
    -d "{\"message_id\":${HC_MSG_ID},\"assignee_id\":${KIM_ID},\"title\":\"Cross-channel task\"}")
assert_status "task promotion across unreadable channel forbidden" "403" "$task_forge_code"

# Sec#1 tenant isolation: a Department Admin's user listing is scoped to their
# own department. dr.reed (Healthcare) sees Healthcare members but never Legal.
reed_users=$(curl -s "${API}/admin/users" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_contains "dept admin user listing includes own-department member" "nurse.bell" "$reed_users"
case "$reed_users" in
    *counsel.kim*) fail "dept admin user listing excludes other departments" "found counsel.kim in dr.reed's listing" ;;
    *) pass "dept admin user listing excludes other departments" ;;
esac

# Tests#10: a deactivated account cannot authenticate. Create a throwaway user
# as super admin, deactivate it, then confirm login is refused.
DEACT_USER="apitest.deact.$(date +%s).$$"
deact_create=$(curl -s -X POST "${API}/admin/users" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"username\":\"${DEACT_USER}\",\"display_name\":\"Deactivated Tester\",\"password\":\"Compliance!2026\",\"role\":\"member\"}")
DEACT_ID=$(printf '%s' "$deact_create" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
curl -s -o /dev/null -X POST "${API}/admin/users/${DEACT_ID}/deactivate" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}"
deact_login_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${DEACT_USER}\",\"password\":\"Compliance!2026\"}")
if [ "$deact_login_code" = "200" ]; then
    fail "deactivated account cannot log in" "login unexpectedly succeeded (HTTP 200)"
else
    pass "deactivated account cannot log in (HTTP ${deact_login_code})"
fi

# ---------------------------------------------------------------------------
# 3c. Web session / CSRF surface
# ---------------------------------------------------------------------------

# The web login page renders (the session-driven Livewire shell is reachable).
login_page_code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE_URL}/login" -H 'Accept: text/html')
assert_status "web login page renders" "200" "$login_page_code"

# CSRF is enforced on the web surface: a Livewire state update with no CSRF
# token is rejected (419 Page Expired).
csrf_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${BASE_URL}/livewire/update" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d '{"components":[]}')
assert_status "web Livewire update without CSRF rejected" "419" "$csrf_code"

# Positive counterpart: the SAME web mutation SUCCEEDS when a valid CSRF token
# accompanies it. We drive a real Livewire round-trip — fetch the login page to
# obtain a session cookie plus the page's CSRF token and component snapshot, then
# replay a no-op component update carrying that token. CSRF passes (200) where the
# tokenless request above was rejected (419). Pure curl/sed (no extra runtimes):
# the snapshot is HTML-entity-encoded in the attribute, so we translate the
# entities straight into a JSON-escaped string.
CSRF_JAR="$(mktemp)"
login_html=$(curl -s -c "$CSRF_JAR" "${BASE_URL}/login")
WEB_CSRF=$(printf '%s' "$login_html" | grep -o '<meta name="csrf-token" content="[^"]*"' | sed 's/.*content="//;s/"//')
SNAP_RAW=$(printf '%s' "$login_html" | grep -o 'wire:snapshot="[^"]*"' | head -1 | sed 's/^wire:snapshot="//; s/"$//')
SNAP_ESC=$(printf '%s' "$SNAP_RAW" | sed 's/&quot;/\\"/g; s/&lt;/</g; s/&gt;/>/g; s/&#039;/'"'"'/g; s/&amp;/\&/g')
LW_PAYLOAD='{"_token":"'"${WEB_CSRF}"'","components":[{"snapshot":"'"${SNAP_ESC}"'","updates":{},"calls":[]}]}'
csrf_ok_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${BASE_URL}/livewire/update" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "X-CSRF-TOKEN: ${WEB_CSRF}" -b "$CSRF_JAR" \
    --data "$LW_PAYLOAD")
assert_status "web Livewire update with valid CSRF accepted" "200" "$csrf_ok_code"

# Request-level rejection counterpart: the SAME real round-trip — valid session
# cookie and the verbatim captured snapshot — but with the CSRF token OMITTED is
# rejected (419 Page Expired). This is the meaningful negative proof, and it can
# only live in this live-HTTP suite: PHPUnit auto-bypasses CSRF via
# runningUnitTests(), so a 419 is never reachable there. Dropping just the token
# (cookie + snapshot otherwise identical to the accepted request) isolates CSRF
# as the sole cause of the rejection.
LW_PAYLOAD_NOTOKEN='{"components":[{"snapshot":"'"${SNAP_ESC}"'","updates":{},"calls":[]}]}'
csrf_missing_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${BASE_URL}/livewire/update" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -b "$CSRF_JAR" \
    --data "$LW_PAYLOAD_NOTOKEN")
assert_status "web Livewire update with missing CSRF token rejected" "419" "$csrf_missing_code"

# And an explicitly INVALID token (correct shape, wrong value) is likewise
# rejected (419), not silently accepted.
csrf_invalid_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${BASE_URL}/livewire/update" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "X-CSRF-TOKEN: not-a-valid-csrf-token" -b "$CSRF_JAR" \
    --data "$LW_PAYLOAD_NOTOKEN")
assert_status "web Livewire update with invalid CSRF token rejected" "419" "$csrf_invalid_code"
rm -f "$CSRF_JAR"

# ---------------------------------------------------------------------------
# 3d. Re-review fixes (Items 1-2: report scoping + object-level authz)
# ---------------------------------------------------------------------------

# Item 1: report listing is scoped by role. nurse.bell (Healthcare member) files
# a report; she sees it in her own listing, but counsel.kim (Legal) — neither the
# reporter nor a Healthcare admin — must not see it.
report_create=$(curl -s -X POST "${API}/reports" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"category\":\"harassment\",\"description\":\"API regression report for scoping.\",\"channel_id\":${HC_CHANNEL_ID}}")
REPORT_ID=$(printf '%s' "$report_create" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
if [ -n "$REPORT_ID" ]; then
    pass "member files a report"
else
    fail "member files a report" "no id in: $report_create"
fi

nurse_reports=$(curl -s "${API}/reports" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_contains "reporter sees their own report" "\"id\":${REPORT_ID}" "$nurse_reports"

kim_reports=$(curl -s "${API}/reports" -H 'Accept: application/json' \
    -H "Authorization: Bearer ${KIM_TOKEN}")
case "$kim_reports" in
    *"\"id\":${REPORT_ID}"*) fail "out-of-scope admin cannot see another department's report" "report ${REPORT_ID} leaked to counsel.kim" ;;
    *) pass "out-of-scope admin cannot see another department's report" ;;
esac

# Item 2: message-delete object-level authz. nurse.bell sends a message; a
# non-member (counsel.kim) cannot delete it, but the sender can.
nurse_send_a=$(curl -s -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"channel_id\":${HC_CHANNEL_ID},\"body\":\"Deletable message.\",\"dedup_key\":\"apitest-del-$(date +%s)-$$\"}")
DEL_MSG_ID=$(printf '%s' "$nurse_send_a" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

kim_del_code=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "${API}/messages/${DEL_MSG_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${KIM_TOKEN}")
assert_status "non-member cannot delete a message" "403" "$kim_del_code"

owner_del_code=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "${API}/messages/${DEL_MSG_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "sender can delete their own message" "200" "$owner_del_code"

# Item 2: starring requires channel view access. A non-member cannot star a
# message in a channel they cannot see.
nurse_send_b=$(curl -s -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"channel_id\":${HC_CHANNEL_ID},\"body\":\"Starrable message.\",\"dedup_key\":\"apitest-star-$(date +%s)-$$\"}")
STAR_MSG_ID=$(printf '%s' "$nurse_send_b" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

kim_star_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/messages/${STAR_MSG_ID}/star" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${KIM_TOKEN}")
assert_status "non-member cannot star a message" "403" "$kim_star_code"

member_star_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/messages/${STAR_MSG_ID}/star" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "channel member can star a message" "201" "$member_star_code"

# Item 2: typing signals require channel membership. A non-member is rejected
# before the signal is broadcast; a member succeeds.
kim_typing_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/presence/typing" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${KIM_TOKEN}" \
    -d "{\"channel_id\":${HC_CHANNEL_ID}}")
assert_status "non-member typing signal forbidden" "403" "$kim_typing_code"

member_typing_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/presence/typing" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"channel_id\":${HC_CHANNEL_ID}}")
assert_status "channel member typing signal accepted" "200" "$member_typing_code"

# ---------------------------------------------------------------------------
# 3e. Previously-uncovered surfaces (presence heartbeat + real-time poll)
# ---------------------------------------------------------------------------

# Presence heartbeat: an authenticated member records presence (200) and the
# documented success contract reports the online state. Unauthenticated callers
# are rejected (401).
hb_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/presence/heartbeat" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "authenticated heartbeat accepted" "200" "$hb_code"
assert_contains "heartbeat reports online state" '"state":"online"' "$(cat /tmp/vc_body)"

hb_unauth_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/presence/heartbeat" \
    -H 'Accept: application/json')
assert_status "unauthenticated heartbeat rejected" "401" "$hb_unauth_code"

# Real-time poll fallback (the SSE stream's documented polling alternative): an
# authenticated member receives the documented envelope (cursor + counters);
# unauthenticated access is rejected (401). The poll query is channel-scoped to
# the caller's own channels, so it never leaks other channels' traffic.
poll_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/poll?last_id=0" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "member poll returns 200" "200" "$poll_code"
assert_contains "poll envelope exposes cursor" '"cursor"' "$(cat /tmp/vc_body)"
assert_contains "poll envelope exposes unread_total" '"unread_total"' "$(cat /tmp/vc_body)"

poll_unauth_code=$(curl -s -o /dev/null -w '%{http_code}' "${API}/poll" -H 'Accept: application/json')
assert_status "unauthenticated poll rejected" "401" "$poll_unauth_code"

# ---------------------------------------------------------------------------
# 5. Direct route coverage (success-path contract per endpoint)
#
# Each case below issues a real request to a real route and asserts its success
# status plus the documented response contract (and, where cheap, the persisted
# effect). Identities are the seeded super admin (ADMIN_TOKEN), the Healthcare
# Department Admin dr.reed (MEMBER_TOKEN), the Healthcare member nurse.bell
# (NURSE_TOKEN), and the Legal Department Admin counsel.kim (KIM_TOKEN). Where a
# route needs a target object, it is created inline so {id} routes have a real
# subject and each creation step is itself asserted.
# ---------------------------------------------------------------------------

# nurse.bell's own id (used as a channel member below).
nurse_me=$(curl -s "${API}/auth/me" -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
NURSE_ID=$(printf '%s' "$nurse_me" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

# dr.reed's own id (the Healthcare Department Admin, a fellow member of the
# Healthcare channel — used as a distinct task assignee, since a task may not be
# assigned to its own requester).
reed_me=$(curl -s "${API}/auth/me" -H 'Accept: application/json' -H "Authorization: Bearer ${MEMBER_TOKEN}")
REED_ID=$(printf '%s' "$reed_me" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

# --- Channels: show / mute / pin / unpin -----------------------------------

# GET /channels/{channel}: a member reads a single channel they belong to.
chan_show=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/channels/${HC_CHANNEL_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "channel show returns the channel" "200" "$chan_show"
assert_contains "channel show exposes the channel name" "Healthcare Operations Team" "$(cat /tmp/vc_body)"

# POST /channels/{channel}/mute: a member mutes a channel they belong to.
mute_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/channels/${HC_CHANNEL_ID}/mute" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d '{"muted":true}')
assert_status "channel mute accepted" "200" "$mute_code"
assert_contains "channel mute reports the muted state" '"muted":true' "$(cat /tmp/vc_body)"

# POST /channels/{channel}/pin: pin an existing message (201 + pin id).
pin_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/channels/${HC_CHANNEL_ID}/pin" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d "{\"message_id\":${HC_MSG_ID}}")
assert_status "message pin accepted" "201" "$pin_code"
assert_contains "message pin returns a pin id" '"pin_id"' "$(cat /tmp/vc_body)"

# DELETE /channels/{channel}/pin: unpin the same message (200).
unpin_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X DELETE "${API}/channels/${HC_CHANNEL_ID}/pin" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d "{\"message_id\":${HC_MSG_ID}}")
assert_status "message unpin accepted" "200" "$unpin_code"
assert_contains "message unpin confirms removal" "Message unpinned." "$(cat /tmp/vc_body)"

# --- Messages: list / edit own / unstar ------------------------------------

# GET /channels/{channel}/messages: a member lists a channel's messages (200 +
# paginated envelope).
msgs_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/channels/${HC_CHANNEL_ID}/messages" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "channel message listing returns 200" "200" "$msgs_code"
assert_contains "message listing exposes pagination" '"pagination"' "$(cat /tmp/vc_body)"

# PATCH /messages/{message}: the sender edits their own message within the edit
# window (200 + "Message updated.").
edit_send=$(curl -s -X POST "${API}/messages" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"channel_id\":${HC_CHANNEL_ID},\"body\":\"Editable message.\",\"dedup_key\":\"apitest-edit-$(date +%s)-$$\"}")
EDIT_MSG_ID=$(printf '%s' "$edit_send" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')
edit_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X PATCH "${API}/messages/${EDIT_MSG_ID}" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d '{"body":"Edited message body."}')
assert_status "own message edit accepted" "200" "$edit_code"
assert_contains "message edit confirms update" "Message updated." "$(cat /tmp/vc_body)"

# DELETE /messages/{message}/star: unstar a message previously starred above
# (STAR_MSG_ID was starred by nurse.bell in section 3d).
unstar_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X DELETE "${API}/messages/${STAR_MSG_ID}/star" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "message unstar accepted" "200" "$unstar_code"
assert_contains "message unstar confirms removal" "Message unstarred." "$(cat /tmp/vc_body)"

# --- Contacts & templates ---------------------------------------------------

# POST /contacts/block: block another user (201).
block_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/contacts/block" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d "{\"blocked_id\":${KIM_ID}}")
assert_status "contact block accepted" "201" "$block_code"
assert_contains "contact block confirms" "Contact blocked." "$(cat /tmp/vc_body)"

# POST /contacts/unblock: undo the block (200).
unblock_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/contacts/unblock" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d "{\"blocked_id\":${KIM_ID}}")
assert_status "contact unblock accepted" "200" "$unblock_code"
assert_contains "contact unblock confirms" "Contact unblocked." "$(cat /tmp/vc_body)"

# GET /templates: the quick-template drawer lists global + department templates.
templates_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/templates" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "template listing returns 200" "200" "$templates_code"
assert_contains "template listing exposes a seeded template" "Compliance reminder" "$(cat /tmp/vc_body)"

# --- Tasks: promote (success) + in-thread update ----------------------------

# POST /tasks: promote a viewable message to a task with a distinct
# channel-member assignee (201 + task id).
promote_body=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/tasks" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" \
    -d "{\"message_id\":${HC_MSG_ID},\"assignee_id\":${REED_ID},\"title\":\"Follow up on compliance reminder\"}")
assert_status "task promotion accepted" "201" "$promote_body"
TASK_ID=$(grep -o '"id":[0-9]*' /tmp/vc_body | head -1 | sed 's/"id"://')
assert_contains "task promotion returns the task" "Task created." "$(cat /tmp/vc_body)"

# POST /tasks/{task}/updates: a participant adds an in-thread task update (201).
task_update_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/tasks/${TASK_ID}/updates" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${NURSE_TOKEN}" -d '{"type":"progress","note":"Started reviewing the reminder."}')
assert_status "task update accepted" "201" "$task_update_code"
assert_contains "task update confirms" "Update added." "$(cat /tmp/vc_body)"

# --- Admin: account lifecycle (deactivate / reactivate / CSV import) ---------

# A throwaway user as the subject of the lifecycle endpoints.
LIFECYCLE_USER="apitest.life.$(date +%s).$$"
life_create=$(curl -s -X POST "${API}/admin/users" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"username\":\"${LIFECYCLE_USER}\",\"display_name\":\"Lifecycle Tester\",\"password\":\"Compliance!2026\",\"role\":\"member\"}")
LIFECYCLE_ID=$(printf '%s' "$life_create" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

# POST /admin/users/{user}/deactivate: super admin deactivates (200 + status).
life_deact_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/users/${LIFECYCLE_ID}/deactivate" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "super admin deactivates a user" "200" "$life_deact_code"
assert_contains "deactivation reports deactivated status" '"status":"deactivated"' "$(cat /tmp/vc_body)"

# POST /admin/users/{user}/reactivate: super admin reactivates (200 + status).
life_react_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/users/${LIFECYCLE_ID}/reactivate" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "super admin reactivates a user" "200" "$life_react_code"
assert_contains "reactivation reports active status" '"status":"active"' "$(cat /tmp/vc_body)"

# POST /admin/users/import: super admin imports a one-row CSV (200 + imported
# count). The department name must match a seeded department.
CSV_TMP="$(mktemp)"
CSV_IMPORT_USER="apitest.csv.$(date +%s).$$"
printf 'username,display_name,department,role\n%s,CSV Imported User,Healthcare Operations,member\n' "$CSV_IMPORT_USER" > "$CSV_TMP"
import_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/users/import" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -F "file=@${CSV_TMP};type=text/csv;filename=import.csv")
assert_status "super admin CSV import accepted" "200" "$import_code"
assert_contains "CSV import reports an imported row" '"imported":1' "$(cat /tmp/vc_body)"
rm -f "$CSV_TMP"

# --- Admin: department + channel + membership chain -------------------------

# POST /admin/departments: super admin creates a department (201 + id).
NEW_DEPT_NAME="API Test Dept $(date +%s)-$$"
dept_create=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/departments" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"name\":\"${NEW_DEPT_NAME}\",\"description\":\"Created by the API direct-coverage suite.\"}")
assert_status "super admin creates a department" "201" "$dept_create"
NEW_DEPT_ID=$(grep -o '"id":[0-9]*' /tmp/vc_body | head -1 | sed 's/"id"://')
assert_contains "department creation returns an id" '"id"' "$(cat /tmp/vc_body)"

# POST /admin/channels: super admin creates a channel in that department (201).
chan_create=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/channels" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"name\":\"API Test Channel\",\"department_id\":${NEW_DEPT_ID}}")
assert_status "admin creates a channel" "201" "$chan_create"
NEW_CHANNEL_ID=$(grep -o '"id":[0-9]*' /tmp/vc_body | head -1 | sed 's/"id"://')
assert_contains "channel creation returns an id" '"id"' "$(cat /tmp/vc_body)"

# POST /admin/channels/{channel}/members: add a member to the new channel (201).
add_member_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/channels/${NEW_CHANNEL_ID}/members" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" -d "{\"user_id\":${NURSE_ID}}")
assert_status "admin adds a channel member" "201" "$add_member_code"
assert_contains "member add confirms" "Member added." "$(cat /tmp/vc_body)"

# DELETE /admin/channels/{channel}/members/{user}: remove that member (200).
remove_member_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X DELETE "${API}/admin/channels/${NEW_CHANNEL_ID}/members/${NURSE_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "admin removes a channel member" "200" "$remove_member_code"
assert_contains "member remove confirms" "Member removed." "$(cat /tmp/vc_body)"

# --- Admin: retention (per-channel / organization / purge) ------------------

# PUT /admin/retention/channels/{channel}: set a per-channel window to an allowed
# value (200 + effective window).
ret_chan_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X PUT "${API}/admin/retention/channels/${NEW_CHANNEL_ID}" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" -d '{"retention_days":30}')
assert_status "admin sets per-channel retention" "200" "$ret_chan_code"
assert_contains "channel retention reports the window" '"retention_days":30' "$(cat /tmp/vc_body)"

# PUT /admin/retention/organization: super admin sets the org-wide window (200).
ret_org_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X PUT "${API}/admin/retention/organization" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" -d '{"retention_days":365}')
assert_status "super admin sets organization retention" "200" "$ret_org_code"
assert_contains "organization retention reports the window" '"organization_days":365' "$(cat /tmp/vc_body)"

# POST /admin/retention/purge: super admin triggers an on-demand purge (200 +
# purged count). All seeded/test messages are recent, so nothing is purged.
purge_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/retention/purge" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "super admin retention purge accepted" "200" "$purge_code"
assert_contains "retention purge reports a purged count" '"purged"' "$(cat /tmp/vc_body)"

# --- Admin: sensitive-word dictionary CRUD ----------------------------------

# GET /admin/sensitive-words: super admin lists the dictionary (200 + a seeded
# entry).
words_list_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/admin/sensitive-words" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "sensitive-word listing returns 200" "200" "$words_list_code"
assert_contains "sensitive-word listing exposes a seeded rule" "wire transfer" "$(cat /tmp/vc_body)"

# POST /admin/sensitive-words: create a rule (201 + id).
word_create=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/sensitive-words" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d '{"pattern":"apitest forbidden phrase","category":"apitest","action":"flag"}')
assert_status "sensitive-word create accepted" "201" "$word_create"
WORD_ID=$(grep -o '"id":[0-9]*' /tmp/vc_body | head -1 | sed 's/"id"://')
assert_contains "sensitive-word create confirms" "Sensitive word added." "$(cat /tmp/vc_body)"

# PUT /admin/sensitive-words/{id}: update the rule's action (200).
word_update_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X PUT "${API}/admin/sensitive-words/${WORD_ID}" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" -d '{"action":"suppress"}')
assert_status "sensitive-word update accepted" "200" "$word_update_code"
assert_contains "sensitive-word update reports the new action" '"action":"suppress"' "$(cat /tmp/vc_body)"

# DELETE /admin/sensitive-words/{id}: remove the rule (200).
word_delete_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X DELETE "${API}/admin/sensitive-words/${WORD_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${ADMIN_TOKEN}")
assert_status "sensitive-word delete accepted" "200" "$word_delete_code"
assert_contains "sensitive-word delete confirms" "Sensitive word removed." "$(cat /tmp/vc_body)"

# --- Admin: report triage (list / show / transition) ------------------------
# REPORT_ID was filed by nurse.bell against the Healthcare channel in section 3d;
# dr.reed (Healthcare Department Admin) is authorized to triage it.

# GET /admin/reports: the triage queue includes the in-scope report.
admin_reports_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/admin/reports" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_status "admin report queue returns 200" "200" "$admin_reports_code"
assert_contains "admin report queue includes the report" "\"id\":${REPORT_ID}" "$(cat /tmp/vc_body)"

# GET /admin/reports/{report}: the detailed report view (200 + detail fields).
admin_report_show_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/admin/reports/${REPORT_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_status "admin report show returns 200" "200" "$admin_report_show_code"
assert_contains "admin report show exposes the transition graph" '"allowed_next"' "$(cat /tmp/vc_body)"

# POST /admin/reports/{report}/transition: advance submitted -> triage (200).
admin_report_transition_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/reports/${REPORT_ID}/transition" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${MEMBER_TOKEN}" -d '{"status":"triage","note":"Opening triage."}')
assert_status "admin report transition accepted" "200" "$admin_report_transition_code"
assert_contains "admin report transition reports the new status" '"status":"triage"' "$(cat /tmp/vc_body)"

# --- Admin: legal-hold export -----------------------------------------------

# POST /admin/exports: super admin runs a channel-scoped legal-hold export
# (201 + export id + integrity checksum).
export_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/admin/exports" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" -d "{\"channel_id\":${HC_CHANNEL_ID}}")
assert_status "legal-hold export accepted" "201" "$export_code"
assert_contains "export returns an id" '"export_id"' "$(cat /tmp/vc_body)"
assert_contains "export returns an integrity checksum" '"checksum_sha256"' "$(cat /tmp/vc_body)"

# --- Search / notifications / task read -------------------------------------

# GET /search: a full-text search scoped to the caller's channels (200 + count).
search_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/search?keyword=compliance" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "search returns 200" "200" "$search_code"
assert_contains "search exposes a result count" '"count"' "$(cat /tmp/vc_body)"

# GET /tasks/{task}: a participant reads the task they were assigned (200).
task_show_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' "${API}/tasks/${TASK_ID}" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "task show returns 200" "200" "$task_show_code"
assert_contains "task show exposes the task status" '"status"' "$(cat /tmp/vc_body)"

# GET /notifications: the notification center (announcements raised by the
# sensitive-word changes above were fanned out to every active user, so
# nurse.bell now has at least one item).
notif_list=$(curl -s "${API}/notifications" -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_contains "notification center exposes items" '"items"' "$notif_list"
NOTIF_ID=$(printf '%s' "$notif_list" | grep -o '"id":[0-9]*' | head -1 | sed 's/"id"://')

# POST /notifications/{notification}/read: acknowledge the first notification (200).
notif_read_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/notifications/${NOTIF_ID}/read" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${NURSE_TOKEN}")
assert_status "notification mark-read accepted" "200" "$notif_read_code"
assert_contains "notification mark-read confirms" "Notification marked read." "$(cat /tmp/vc_body)"

# --- Auth: self-service password change (direct success) --------------------
# Driven on a throwaway user so no seeded credential is mutated. A successful
# change requires the correct current password and a policy-compliant new one.
PW_USER="apitest.pw.$(date +%s).$$"
curl -s -o /dev/null -X POST "${API}/admin/users" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${ADMIN_TOKEN}" \
    -d "{\"username\":\"${PW_USER}\",\"display_name\":\"Password Tester\",\"password\":\"Compliance!2026\",\"role\":\"member\"}"
pw_login=$(curl -s -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${PW_USER}\",\"password\":\"Compliance!2026\"}")
PW_TOKEN=$(json_field token "$pw_login")
pw_change_code=$(curl -s -o /tmp/vc_body -w '%{http_code}' -X POST "${API}/auth/password" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer ${PW_TOKEN}" \
    -d '{"current_password":"Compliance!2026","new_password":"Refreshed!Pass2027"}')
assert_status "password change with valid current password" "200" "$pw_change_code"
assert_contains "password change confirms update" "Password updated." "$(cat /tmp/vc_body)"
# The new password is genuinely in effect (login with it succeeds).
pw_relogin_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/auth/login" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"username\":\"${PW_USER}\",\"password\":\"Refreshed!Pass2027\"}")
assert_status "changed password is in effect" "200" "$pw_relogin_code"

# --- Real-time: SSE stream open ---------------------------------------------
# GET /stream is a long-lived StreamedResponse (capped at 30s server-side). We do
# NOT read it to completion; we cap curl with --max-time and assert only the
# response start: a 200 status line and the documented text/event-stream content
# type, both delivered in the response headers the instant the stream opens. A
# full body read is intentionally not asserted to keep the suite from blocking on
# the keep-alive stream.
stream_dump=$(curl -s -i --max-time 5 "${API}/stream?last_id=0" \
    -H 'Accept: text/event-stream' -H "Authorization: Bearer ${NURSE_TOKEN}" 2>/dev/null || true)
assert_contains "SSE stream opens with a 200 status" "200" "$(printf '%s' "$stream_dump" | head -1)"
assert_contains "SSE stream advertises the event-stream content type" "text/event-stream" "$stream_dump"

# ---------------------------------------------------------------------------
# 6. Session teardown
# ---------------------------------------------------------------------------

logout_code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${API}/auth/logout" \
    -H 'Accept: application/json' -H "Authorization: Bearer ${MEMBER_TOKEN}")
assert_status "member logout succeeds" "200" "$logout_code"

echo
echo "API_SUMMARY total=${TOTAL} passed=${PASSED} failed=${FAILED}"

[ "$FAILED" -eq 0 ]
