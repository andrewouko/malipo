#!/usr/bin/env bash
# Opens a public HTTPS tunnel to the local API so Safaricom's sandbox can reach the M-Pesa callback.
# Writes the tunnel URL into laravel/.env as MPESA_PUBLIC_URL, then waits; Ctrl+C closes the tunnel.
#
# Usage:  scripts/tunnel.sh
#         NGROK_URL=https://your-name.ngrok-free.app scripts/tunnel.sh   # a fixed free ngrok domain, if you have one
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="$ROOT/laravel/.env"
PORT=8000
INSPECTOR=http://127.0.0.1:4040
LOG="${TMPDIR:-/tmp}/malipo-ngrok.log"

fail() { echo "tunnel: $*" >&2; exit 1; }

command -v ngrok >/dev/null || fail "ngrok is not installed. See https://ngrok.com/download, then run: ngrok config add-authtoken <your token>"
ngrok config check >/dev/null 2>&1 || fail "ngrok has no valid config. Run: ngrok config add-authtoken <your token>"
[ -f "$ENV_FILE" ] || fail "laravel/.env is missing. Copy laravel/.env.example to laravel/.env and fill in the Daraja keys."
curl -s -o /dev/null "http://127.0.0.1:$PORT/up" || fail "the API is not answering on port $PORT. Start it with: docker compose up -d"
curl -s -o /dev/null "$INSPECTOR/api/tunnels" && fail "another ngrok is already running (its inspector is on $INSPECTOR). Stop it first."

args=(http "$PORT" --log=stdout --log-level=warn)
[ -n "${NGROK_URL:-}" ] && args+=(--url "$NGROK_URL")
ngrok "${args[@]}" > "$LOG" 2>&1 &
NGROK_PID=$!
trap 'kill "$NGROK_PID" 2>/dev/null; echo; echo "tunnel closed"' EXIT

# Wait up to 15 seconds for ngrok to report its public HTTPS address.
PUBLIC_URL=""
for _ in $(seq 1 30); do
  PUBLIC_URL=$(curl -s "$INSPECTOR/api/tunnels" 2>/dev/null \
    | python3 -c 'import json,sys; print(next((t["public_url"] for t in json.load(sys.stdin)["tunnels"] if t["public_url"].startswith("https://")), ""))' 2>/dev/null || true)
  [ -n "$PUBLIC_URL" ] && break
  kill -0 "$NGROK_PID" 2>/dev/null || fail "ngrok stopped. Its log: $LOG"
  sleep 0.5
done
[ -n "$PUBLIC_URL" ] || fail "ngrok gave no public URL within 15 seconds. Its log: $LOG"

# Replace only the MPESA_PUBLIC_URL line in .env (append it if absent). Nothing else in the file is read or printed.
tmp=$(mktemp)
awk -v url="$PUBLIC_URL" '
  /^MPESA_PUBLIC_URL=/ { print "MPESA_PUBLIC_URL=" url; done = 1; next }
  { print }
  END { if (!done) print "MPESA_PUBLIC_URL=" url }
' "$ENV_FILE" > "$tmp"
cat "$tmp" > "$ENV_FILE" && rm -f "$tmp"   # cat keeps the file's owner and permissions

# Forget any cached config so the next request and the next artisan command see the new URL.
(cd "$ROOT" && docker compose exec -T api php artisan config:clear >/dev/null)

cat <<EOF

Tunnel open:   $PUBLIC_URL  ->  http://127.0.0.1:$PORT
Callback URL:  $PUBLIC_URL/api/mpesa/<MPESA_CALLBACK_TOKEN>/stk-callback   (token kept out of the terminal)
Saved to:      laravel/.env  (MPESA_PUBLIC_URL)
Requests:      $INSPECTOR   (every callback Safaricom sends shows up here)

Send a test payment from another terminal (sandbox test number):
  docker compose exec api php artisan mpesa:pay 0708374149 1

Ctrl+C closes the tunnel. A free ngrok URL changes each time; just run this script again.
EOF

wait "$NGROK_PID"
