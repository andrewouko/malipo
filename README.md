# malipo

Pay for an order with M-Pesa (Safaricom Daraja, STK push), watch the status change live, and record each payment
exactly once, even when Safaricom sends the same callback twice or never sends it.

| Part | Folder | Stack |
| --- | --- | --- |
| API (backend) | [`laravel/`](laravel/README.md) | Laravel 13, PHP 8.4. A FastAPI backend with the same contract is on the [roadmap](#roadmap) |
| Page (frontend) | [`web/`](web/README.md) | React 19, TypeScript, TanStack Query, Tailwind, Vite |
| Database | `compose.yaml` (`db`) | PostgreSQL 17 |
| Everything together | `compose.yaml`, `docker/` | Docker Compose; ngrok for real callbacks |

This README describes the system: what it does, the rules it follows and the API every backend provides. Each folder's
README covers how that part is built.

## Run it

```bash
cp .env.example .env                      # compose's settings (the ngrok authtoken, for real callbacks)
cp laravel/.env.example laravel/.env      # the backend's settings (Daraja sandbox keys, see below)
docker compose up -d                      # Postgres, the API (:8000), the queue worker, the page (:5173)
docker compose exec api php artisan migrate
```

Then open **http://localhost:5173**: create an order, enter a phone number, tap **Pay with M-Pesa**, and the status
changes by itself when the payment completes. Real payments need the tunnel ([below](#testing-callbacks-for-real)).
Tests and other commands are in each folder's README. Postgres is published on `localhost:5432` (user and password
`malipo`) for pgAdmin or psql.

## How it works

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant W as Page
    participant A as API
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

**When the callback never comes,** the "Check status" button asks Safaricom. A definite failure goes into the same
inbox as a callback would; a "paid" answer is shown but not recorded, because it has no receipt:

```mermaid
sequenceDiagram
    participant W as Page
    participant A as API
    participant S as Safaricom
    W->>A: POST /api/orders/{id}/check
    A->>S: STK query (CheckoutRequestID)
    alt still processing (no ResultCode, 4999, or unknown)
        S-->>A: ResultCode 4999
        A-->>W: processing (nothing recorded)
    else paid
        S-->>A: ResultCode 0 (no receipt)
        A-->>W: confirmed, waiting for the receipt
    else cancelled, timed out, wrong PIN
        S-->>A: ResultCode 1032
        A->>A: failed callback into the inbox
        A-->>W: failed
    end
```

### The data

Three tables, each with its own status:

| Table | One row per | Status |
| --- | --- | --- |
| `orders` | thing being paid for | `unpaid` → `paid` |
| `payment_requests` | STK push sent (an order can have several: a cancel, then a retry) | `waiting` → `paid` / `failed` |
| `mpesa_messages` | callback received (the inbox), linked by `checkout_request_id` | `waiting` → `done` / `needs_review` |

## Design decisions

These are the rules every backend follows. How each one is implemented is in the backend's README.

- **Inbox, then process.** A callback is stored exactly as received and acknowledged at once; a worker does the
  business logic. Safaricom never waits on our code, and a crash after saving loses nothing.
- **Exactly once.** Saving a callback is put-if-absent on the unique `checkout_request_id`: a duplicate finds the
  existing row and queues nothing. The row and its queued job commit in one transaction.
- **Row locks in a fixed order** (message, request, order). Queues deliver at least once, and two different payments for
  one order must not both mark it paid: the second goes to a person.
- **A person reviews anything odd:** an unknown request, a different amount, or a second payment for a paid order.
- **Fail before money moves.** If there is no callback address Safaricom can reach, no prompt is sent (a 503).
- **A lost callback is a normal case.** "Check status" asks Safaricom. Its answer has no receipt, so it may close a
  payment as **failed** (through the same inbox) but never mark it paid: recording "paid" would block the real callback.
  Only known final codes count as failures (1 insufficient balance, 1019 expired, 1032 cancelled, 1037 unreachable,
  2001 wrong PIN); `4999` ("still under processing") and unknown codes mean "still processing".
- **SSE for live status,** with the button as a fallback. The stream sends the current state at once, then only changes,
  and ends on a final state or after 2 minutes; the page closes it on a final state so the browser doesn't reconnect.
- **Callbacks carry a secret in the path,** because Daraja does not sign them.

## API

The contract between the page and any backend. The TypeScript types are in [`web/src/api.ts`](web/src/api.ts).

| Endpoint | Body | Answer |
| --- | --- | --- |
| `POST /api/orders` | `{"amount": 150}`: whole shillings, 1 to 250,000 | **201** an Order |
| `GET /api/orders` | | **200** the latest 10 Orders, newest first |
| `GET /api/orders/{id}` | | **200** an Order |
| `POST /api/orders/{id}/pay` | `{"phone": "0712345678"}`: 07..., +254... or 254... | **202** `checkout_request_id` and `status` |
| `POST /api/orders/{id}/check` | | **200** an Order, plus `safaricom`: `processing`, `confirmed`, `failed` or `null` |
| `GET /api/orders/{id}/events` | | An event stream: a `status` event (an Order) now and on every change |
| `POST /api/mpesa/{token}/stk-callback` | Safaricom's callback | **200** `{"ResultCode":0,"ResultDesc":"Accepted"}` |

| Error | When |
| --- | --- |
| **404** | No such order; or a callback with the wrong token |
| **422** | Invalid amount or phone, an order already paid, or a body that isn't a callback |
| **502** | Safaricom refused the payment prompt |
| **503** | No callback address Safaricom can reach, or a service is unreachable: nothing was sent |
| **500** | A callback could not be saved; Safaricom retries it |

An **Order**:

```json
{
  "id": 6, "reference": "ORD-TKWM0G", "amount": 1, "status": "paid",
  "payment": { "status": "paid", "receipt": "ULH3W71ZD9", "review": null,
               "description": "The service request is processed successfully." }
}
```

`payment` is the latest attempt, `null` before the first. `review` is set when a person must look at it, which is final
even though the request is still `waiting`. Final states: order `paid`, payment `failed`, or `review` set.

## Testing callbacks for real

Safaricom sends the payment result to a public HTTPS address, so a laptop needs a tunnel. The `ngrok` service in
`compose.yaml` opens one to the API, and the API asks ngrok for the tunnel's address each time it starts a payment, so
no address is ever copied by hand.

```mermaid
flowchart LR
    S["Safaricom"] -- HTTPS --> E["ngrok servers<br/>your-name.ngrok-free.dev"]
    E == "tunnel, opened outbound<br/>by the agent" ==> N["ngrok container"]
    N --> A["api:8000"]
    A -- "GET ngrok:4040/api/tunnels" --> N
```

### What you need

- A Daraja sandbox app with **M-PESA EXPRESS Sandbox** enabled ([developer.safaricom.co.ke](https://developer.safaricom.co.ke)).
  Its consumer key and secret, the sandbox shortcode `174379` and its passkey go in the backend's settings
  (`laravel/.env`).
- A callback token in the same file (`MPESA_CALLBACK_TOKEN`): any long random string, e.g. `openssl rand -hex 16`.
  It is the secret part of the callback path.
- An ngrok account (free). Its authtoken goes in `.env` next to `compose.yaml`, as `NGROK_AUTHTOKEN`.
- Leave `MPESA_PUBLIC_URL` empty. Set it only where the API has a real public address (production).

### Steps

1. Start everything, tunnel included: `docker compose --profile tunnel up -d`
2. On http://localhost:5173, create a KES 1 order and pay with your own number: the prompt appears on your phone.
   (The sandbox test number `0708374149` has no phone behind it, and its callbacks often never arrive.)
3. Watch the callback arrive at [http://127.0.0.1:4040](http://127.0.0.1:4040) (ngrok's request inspector). The page
   flips to "Paid", and the receipt matches the one in the M-Pesa SMS.

**Real money:** the sandbox shortcode takes a real payment from a real number. Payments to it are commonly reported as
reversed, but treat the KES 1 as spent.

**When the sandbox is slow:** Safaricom's sandbox sometimes takes minutes to call back, and for the test number may never
do so. That is the case "Check status" exists for.

**Without the tunnel,** `docker compose up -d` leaves ngrok out, and paying fails with a 503 before any prompt is sent:
a push whose callback can't arrive would take money without recording it.

### Without Daraja keys

Post a sample callback straight to the API. The token must match `MPESA_CALLBACK_TOKEN`; the `CheckoutRequestID` must
match a payment request for an order to change.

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

The API answers `{"ResultCode":0,"ResultDesc":"Accepted"}`. Send it twice: the payment is still recorded once.

## Roadmap

For the whole project. Each folder's README has its own.

- [ ] **A second backend in Python (FastAPI)** in `fastapi/`: the same API contract, tables and tests, so the page runs
  against either backend.
- [ ] **A public demo anyone can try,** reachable from anywhere without a laptop tunnel. Before opening it up: rate limits
  per IP and per phone number, a cap on the amount, and a way to stop strangers sending payment prompts to numbers that
  aren't theirs (for example, a one-time code before the first prompt to a new number).
- [ ] **Recover lost callbacks automatically:** run the "Check status" logic for payments waiting more than a few
  minutes, and fetch the receipt with Daraja's Transaction Status API when Safaricom confirms a payment whose callback
  never came.
- [ ] **Push-based status:** wake the stream when a payment changes instead of checking once a second.
