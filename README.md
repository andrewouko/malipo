# malipo

Pay for an order with M-Pesa (Safaricom Daraja, STK push), and record each payment exactly once even when Safaricom
sends the same callback twice.

Laravel 13, PostgreSQL 17, Docker Compose.

## Run it

```bash
cp laravel/.env.example laravel/.env      # then fill in the Daraja sandbox keys (see below)
docker compose up -d
docker compose exec api php artisan migrate
docker compose exec api php artisan test
```

## Testing callbacks for real

Safaricom sends the payment result to a public HTTPS address, so a laptop needs a tunnel. `scripts/tunnel.sh` opens one
with ngrok and points the app at it.

### What you need

- A Daraja sandbox app with **M-PESA EXPRESS Sandbox** enabled ([developer.safaricom.co.ke](https://developer.safaricom.co.ke)).
  Put its consumer key and secret in `laravel/.env`, with the sandbox shortcode `174379` and its passkey.
- `MPESA_CALLBACK_TOKEN` in `laravel/.env`: any long random string. Daraja does not sign callbacks, so this secret part of the
  callback path is what stops strangers posting fake payments. Generate one with `openssl rand -hex 16`.
- An ngrok account (free) and its authtoken: `ngrok config add-authtoken <token>`.

### Steps

1. Start the app: `docker compose up -d`
2. Open the tunnel: `scripts/tunnel.sh`. It writes the public address into `laravel/.env` as `MPESA_PUBLIC_URL` and prints it.
   Leave it running.
3. In another terminal, send a prompt to the sandbox test number:
   `docker compose exec api php artisan mpesa:pay 0708374149 1`
4. Watch the callback arrive at [http://127.0.0.1:4040](http://127.0.0.1:4040) (ngrok's request inspector), then check the order:
   `docker compose exec db psql -U malipo -c "select reference, status from orders order by id desc limit 3;"`

Press Ctrl+C to close the tunnel. Free ngrok accounts get a fixed `*.ngrok-free.dev` address; if yours changes, run the script
again. To force an address, set it first: `NGROK_URL=https://your-name.ngrok-free.app scripts/tunnel.sh`.

**When the sandbox is slow:** Safaricom's sandbox sometimes takes minutes to call back, or never does. A missing callback is
a real case the app has to handle, not a bug in the tunnel.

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
