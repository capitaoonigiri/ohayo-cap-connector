#!/usr/bin/env bash
# HTTP checks for the public API (DVB-510): CORS, caching and read-only behaviour against the running site.
# Run with `make test-api` (needs `make up` + `make setup`; the allowed origins are seeded by setup).
#   BASE=http://localhost:8085 ALLOWED=http://localhost:3000 tests/api.sh
set -u

BASE="${BASE:-http://localhost:8085}"
ALLOWED="${ALLOWED:-http://localhost:3000}"
URL="$BASE/wp-json/ohayo/v1/landing"
fail=0

check() { # name, command that succeeds when the check holds
	if eval "$2"; then echo "PASS $1"; else echo "FAIL $1"; fail=$((fail + 1)); fi
}
headers() { curl -s -D - -o /dev/null "$@" | tr -d '\r'; }

plain="$(headers "$URL")"
allowed="$(headers -H "Origin: $ALLOWED" "$URL")"
foreign="$(headers -H "Origin: https://evil.example" "$URL")"
preflight="$(headers -X OPTIONS -H "Origin: $ALLOWED" -H 'Access-Control-Request-Method: GET' "$URL")"
foreign_preflight="$(headers -X OPTIONS -H "Origin: https://evil.example" -H 'Access-Control-Request-Method: GET' "$URL")"
etag="$(printf '%s' "$plain" | awk 'tolower($1)=="etag:" {print $2}')"

check "200 and the contract version" "curl -s '$URL' | grep -Eq '\"version\":\"ohayo\\\\?/v1\"'"
check "Cache-Control public, max-age=60" "printf '%s' \"\$plain\" | grep -qi '^cache-control: public, max-age=60'"
check "ETag is sent" "[ -n '$etag' ]"
check "304 on a matching If-None-Match" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' -H 'If-None-Match: $etag' '$URL')\" = 304 ]"
check "allowed origin: Allow-Origin is that origin" "printf '%s' \"\$allowed\" | grep -qi '^access-control-allow-origin: $ALLOWED\$'"
check "allowed origin: Vary: Origin" "printf '%s' \"\$allowed\" | grep -qi '^vary: .*origin'"
check "allowed origin: never with credentials" "! printf '%s' \"\$allowed\" | grep -qi 'access-control-allow-credentials'"
check "foreign origin: no Allow-Origin" "! printf '%s' \"\$foreign\" | grep -qi 'access-control-allow-origin'"
check "foreign origin: no credentials header" "! printf '%s' \"\$foreign\" | grep -qi 'access-control-allow-credentials'"
check "no Origin: no Allow-Origin" "! printf '%s' \"\$plain\" | grep -qi 'access-control-allow-origin'"
check "preflight from the allowed origin" "printf '%s' \"\$preflight\" | grep -qi '^access-control-allow-origin: $ALLOWED'"
check "preflight from a foreign origin: no Allow-Origin" "! printf '%s' \"\$foreign_preflight\" | grep -qi 'access-control-allow-origin'"
check "POST on the landing is refused (the landing stays read-only)" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' -X POST '$URL')\" -ge 400 ]"
POLL="$BASE/wp-json/ohayo/v1/poll"
check "poll: POST without the secret is 401 (or 503 when not configured)" "code=\$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'content-type: application/json' -d '{\"visitorId\":\"00000000-0000-4000-8000-000000000000\",\"answer\":\"yes\"}' '$POLL'); [ \"\$code\" = 401 ] || [ \"\$code\" = 503 ]"
check "poll: POST with a wrong secret is refused" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'x-ohayo-secret: wrong' -H 'content-type: application/json' -d '{}' '$POLL')\" -ge 400 ]"
check "poll: GET is refused (write only)" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' '$POLL')\" -ge 400 ]"

echo
if [ "$fail" -gt 0 ]; then echo "$fail failed"; exit 1; fi
echo "all passed"
