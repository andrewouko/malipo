# malipo

Pay for an order with M-Pesa (Safaricom Daraja, STK push), and record each payment exactly once even when Safaricom
sends the same callback twice.

Laravel 13, PostgreSQL 17, Docker Compose.

## Run it

```bash
cp laravel/.env.example laravel/.env      # then fill in the Daraja sandbox keys (see below)
cp .env.example .env                      # compose's settings: the ngrok authtoken
docker compose up -d                      # Postgres, the API on http://localhost:8000, the queue worker
docker compose exec api php artisan migrate
docker compose exec api php artisan test
```

Postgres is also published on `localhost:5432` (user and password `malipo`) for pgAdmin or psql.

## Testing callbacks for real

Safaricom sends the payment result to a public HTTPS address, so a laptop needs a tunnel. The `ngrok` service in
`compose.yaml` opens one to the API, and the app asks ngrok for the tunnel's address each time it starts a payment
(`app/Payments/PublicUrl.php`), so no address is ever copied by hand.

```text
Safaricom ──HTTPS──▶ ngrok's servers ══ tunnel (opened outbound) ══▶ ngrok container ──▶ api:8000
api ── GET ngrok:4040/api/tunnels ──▶ "https://<your-domain>.ngrok-free.dev"   (used as the callback base)
```

### What you need

- A Daraja sandbox app with **M-PESA EXPRESS Sandbox** enabled ([developer.safaricom.co.ke](https://developer.safaricom.co.ke)).
  Put its consumer key and secret in `laravel/.env`, with the sandbox shortcode `174379` and its passkey.
- `MPESA_CALLBACK_TOKEN` in `laravel/.env`: any long random string. Daraja does not sign callbacks, so this secret part of the
  callback path is what stops strangers posting fake payments. Generate one with `openssl rand -hex 16`.
- An ngrok account (free). Put its authtoken in `.env` (next to `compose.yaml`) as `NGROK_AUTHTOKEN`.
- Leave `MPESA_PUBLIC_URL` in `laravel/.env` empty. Set it only where the app has a real address (production).

### Steps

1. Start everything, tunnel included: `docker compose --profile tunnel up -d`
2. Send a prompt: `docker compose exec api php artisan mpesa:pay 07XXXXXXXX 1` (KES 1). With your own number the prompt
   appears on your phone; the sandbox test number `0708374149` has no phone behind it.
3. Watch the callback arrive at [http://127.0.0.1:4040](http://127.0.0.1:4040) (ngrok's request inspector), then check the order:
   `docker compose exec db psql -U malipo -c "select reference, status from orders order by id desc limit 3;"`

The receipt code in the `payment_requests` table matches the one in the M-Pesa SMS.

**Real money:** the sandbox shortcode takes a real payment from a real number. Payments to it are commonly reported as
reversed, but treat the KES 1 as spent.

**When the sandbox is slow:** Safaricom's sandbox sometimes takes minutes to call back, and for the test number may never
do so. A missing callback is a real case the app has to handle, not a bug in the tunnel.

**Without the tunnel:** `docker compose up -d` leaves ngrok out. Starting a payment then fails before any prompt is sent
("no public https tunnel"), on purpose: a push whose callback can't arrive would take money without recording it.

### Without Daraja keys

Post a sample callback to the local server. The token must match `MPESA_CALLBACK_TOKEN` in `laravel/.env`; the
`CheckoutRequestID` must match a payment request in the database for the order to change.

```bash
curl -s -X POST "http://127.0.0.1:8000/api/mpesa/$MPESA_CALLBACK_TOKEN/stk-callback" \
  -H 'Content-Type: application/json' \
  -d '{"Body":{"stkCallback":{
        "MerchantRequestID":"sample-1",
        "CheckoutRequestID":"ws_CO_SAMPLE",
        "ResultCode":0,
        "ResultDesc":"The service request is processed successfully.",
        "CallbackMetadata":{"Item":[
          {"Name":"Amount","Value":1},
          {"Name":"MpesaReceiptNumber","Value":"SAMPLE0001"},
          {"Name":"TransactionDate","Value":20261216170000},
          {"Name":"PhoneNumber","Value":254708374149}]}}}}'
```

The app answers `{"ResultCode":0,"ResultDesc":"Accepted"}`. Send it twice: the payment is still recorded once.
