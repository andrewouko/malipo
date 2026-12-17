# malipo

Pay for an order with M-Pesa (Safaricom Daraja, STK push), watch the status change live, and record each payment
exactly once even when Safaricom sends the same callback twice, or never sends it.

Laravel 13 (PHP 8.4), PostgreSQL 17, React 19 with TypeScript, TanStack Query and Tailwind, Docker Compose.

## Run it

```bash
cp laravel/.env.example laravel/.env      # then fill in the Daraja sandbox keys (see below)
cp .env.example .env                      # compose's settings: the ngrok authtoken
docker compose up -d                      # Postgres, the API (:8000), the queue worker, the page (:5173)
docker compose exec api php artisan migrate
docker compose exec api php artisan test   # 38 tests
```

Then open **http://localhost:5173**: create an order, enter a phone number, tap **Pay with M-Pesa**, and the status
changes by itself when the payment completes. Real payments need the tunnel below.

Postgres is also published on `localhost:5432` (user and password `malipo`) for pgAdmin or psql.

## How it works

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant W as Page (React)
    participant A as API (Laravel)
    participant DB as Postgres
    participant Q as Worker
    participant S as Safaricom (Daraja)

    C->>W: Create order, enter phone, tap Pay
    W->>A: POST /api/orders/{id}/pay
    A->>S: STK push (callback URL = public address + secret path)
    S-->>A: CheckoutRequestID
    A->>DB: save payment request (waiting)
    W->>A: GET /api/orders/{id}/events (SSE stays open)
    S->>C: PIN prompt on the phone
    C->>S: enters PIN
    S->>A: POST /api/mpesa/{token}/stk-callback
    A->>DB: save raw callback once + queue job (one transaction)
    A-->>S: 200 Accepted (about 100 ms)
    Q->>DB: lock message, request, order
    Q->>DB: mark paid, failed or needs review
    A-->>W: SSE status event: paid, receipt
    W-->>C: "Paid, receipt ULH3..."
```

**When the callback never comes,** the "Check status" button asks Safaricom and feeds a definite failure into the same
inbox; a "paid" answer is shown but not recorded, because it has no receipt:

```mermaid
sequenceDiagram
    participant W as Page
    participant A as API
    participant S as Safaricom
    W->>A: POST /api/orders/{id}/check
    A->>S: stkQuery(CheckoutRequestID)
    alt still processing (no ResultCode, 4999, or unknown)
        S-->>A: ResultCode 4999
        A-->>W: processing (nothing recorded)
    else paid
        S-->>A: ResultCode 0 (no receipt)
        A-->>W: confirmed, waiting for the receipt
    else cancelled, timed out, wrong PIN
        S-->>A: ResultCode 1032
        A->>A: failed callback into the inbox (SaveMessage)
        A-->>W: failed
    end
```

| Part | File |
| --- | --- |
| Send the prompt | `app/Payments/RequestPayment.php`, `Daraja.php` |
| The callback address | `app/Payments/PublicUrl.php`: `MPESA_PUBLIC_URL` if set, otherwise asks the ngrok container |
| Save each callback once | `app/Payments/SaveMessage.php` |
| Turn a callback into a paid order | `app/Payments/ProcessMessage.php` (run by `app/Jobs/ProcessMpesaMessage.php`) |
| The order as the page sees it | `app/Payments/OrderView.php` |
| Live status | `OrderController::events` (server), `web/src/useOrderEvents.ts` (browser) |
| Recover a lost callback | `app/Payments/CheckOrder.php` |
| The page | `web/src/App.tsx`, `web/src/api.ts` |

## Design decisions

- **Inbox, then process.** The callback is stored as received and acknowledged at once; a worker does the business
  logic. Safaricom never waits on our code, and a crash after saving loses nothing.
- **Exactly once.** `createOrFirst` on the unique `checkout_request_id`, so a duplicate callback finds the existing row
  and queues nothing. The message row and its job commit in one transaction (the queue is the database).
- **Row locks in a fixed order** (message, request, order). Queues deliver at least once, and two different payments for
  one order must not both mark it paid: the second goes to a person.
- **A person reviews anything odd:** an unknown request, a different amount, or a second payment for a paid order.
- **Fail before money moves.** No reachable callback address means no prompt is sent (`NoPublicUrl`, a 503).
- **A lost callback is a normal case.** "Check status" asks Safaricom. Its answer has no receipt, so it may close a
  payment as **failed** (through the same inbox) but never mark it paid; recording "paid" would block the real callback.
  Only known final codes count: `4999` ("still under processing") and unknown codes are treated as still processing.
- **SSE for live status,** with the button as a fallback. The stream sends the current state at once, then only changes,
  and ends on a final state or after 2 minutes; the page closes it on a final state so the browser doesn't reconnect.
- **Callbacks carry a secret in the path,** because Daraja does not sign them.

## Roadmap

- [ ] **A second backend in Python (FastAPI).** The same API contract (`web/src/api.ts`), the same Postgres tables
  and the same tests, so the React page runs against either backend. Planned pieces: SQLAlchemy models with
  `INSERT ... ON CONFLICT DO NOTHING` for the inbox, `SELECT ... FOR UPDATE` in the same lock order, a worker for the
  queue, and SSE from an async generator.
- [ ] **A public demo anyone can try.** Host it so the page and the callback address are reachable from anywhere,
  without a laptop tunnel. Before opening it up: rate limits per IP and per phone number, a cap on the amount, and a
  way to stop strangers sending payment prompts to numbers that aren't theirs (for example, a sign-in or a
  one-time code before the first prompt to a new number).
- [ ] Postgres `LISTEN/NOTIFY` (or Laravel broadcasting) so the stream wakes on change instead of checking every second.
- [ ] A scheduled job that runs the "Check status" logic for payments waiting more than a few minutes, and Daraja's
  Transaction Status API to fetch the receipt when Safaricom confirms a payment whose callback never came.
- [ ] PHP-FPM or Octane behind nginx instead of `artisan serve`, and a production image that copies the code in.

## Testing callbacks for real

Safaricom sends the payment result to a public HTTPS address, so a laptop needs a tunnel. The `ngrok` service in
`compose.yaml` opens one to the API, and the app asks ngrok for the tunnel's address each time it starts a payment
(`app/Payments/PublicUrl.php`), so no address is ever copied by hand.

```mermaid
flowchart LR
    S["Safaricom"] -- HTTPS --> E["ngrok servers<br/>your-name.ngrok-free.dev"]
    E == "tunnel, opened outbound<br/>by the agent" ==> N["ngrok container"]
    N --> A["api:8000"]
    A -- "GET ngrok:4040/api/tunnels" --> N
```

The app reads the tunnel's address from ngrok's local API and uses it as the base of the callback URL.

### What you need

- A Daraja sandbox app with **M-PESA EXPRESS Sandbox** enabled ([developer.safaricom.co.ke](https://developer.safaricom.co.ke)).
  Put its consumer key and secret in `laravel/.env`, with the sandbox shortcode `174379` and its passkey.
- `MPESA_CALLBACK_TOKEN` in `laravel/.env`: any long random string. Daraja does not sign callbacks, so this secret part of the
  callback path is what stops strangers posting fake payments. Generate one with `openssl rand -hex 16`.
- An ngrok account (free). Put its authtoken in `.env` (next to `compose.yaml`) as `NGROK_AUTHTOKEN`.
- Leave `MPESA_PUBLIC_URL` in `laravel/.env` empty. Set it only where the app has a real address (production).

### Steps

1. Start everything, tunnel included: `docker compose --profile tunnel up -d`
2. Pay from the page at http://localhost:5173, or from the terminal:
   `docker compose exec api php artisan mpesa:pay 07XXXXXXXX 1` (KES 1). With your own number the prompt appears on
   your phone; the sandbox test number `0708374149` has no phone behind it.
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
