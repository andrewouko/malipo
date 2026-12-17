# malipo: the Laravel backend

The API for malipo, in Laravel 13 on PHP 8.4. What the system does, the rules it follows and the API contract are in
the [main README](../README.md); this one covers how they are built here. Run commands from the repository root.

## Where things are

| Concern | Files |
| --- | --- |
| Routes | `routes/api.php` (HTTP), `routes/console.php` (`mpesa:pay`) |
| Controllers | `app/Http/Controllers/`: `OrderController` (create, list, show, check, SSE), `PayOrderController`, `StkCallbackController` |
| Send the prompt | `app/Payments/RequestPayment.php` (normalises the phone, sends the push, saves the request), `Daraja.php` (the HTTP client; reuses its login for 55 minutes) |
| The callback address | `app/Payments/PublicUrl.php`, `NoPublicUrl.php` |
| Parse a callback | `app/Payments/StkCallback.php` (`fromPayload`) |
| Save each callback once | `app/Payments/SaveMessage.php` |
| Turn a callback into a paid order | `app/Payments/ProcessMessage.php`, run by the job `app/Jobs/ProcessMpesaMessage.php` |
| Check status | `app/Payments/CheckOrder.php` |
| The order as the page sees it | `app/Payments/OrderView.php` (one shape for show, check and every SSE event) |
| Models and statuses | `app/Models/` (`Order`, `PaymentRequest`, `MpesaMessage`), `app/Enums/` |
| Schema | `database/migrations/2026_12_14_000001_create_payment_tables.php` |
| Settings | `config/mpesa.php`, read from `.env` (see `.env.example`) |

## How the rules are implemented

| Rule (main README) | Here |
| --- | --- |
| Inbox, exactly once | `MpesaMessage::createOrFirst(['checkout_request_id' => ...])` inside `DB::transaction`, then `ProcessMpesaMessage::dispatch($id)` only if `wasRecentlyCreated`. `createOrFirst` inserts first and reads on a unique violation (in a savepoint, so Postgres doesn't abort the transaction); `firstOrCreate` would read first and race |
| Row and job in one transaction | `QUEUE_CONNECTION=database`: the job is a row in `jobs`, so it commits with the message |
| Locks in a fixed order | `lockForUpdate()` on the message, then the request, then `$request->order()` (the relation as a query, so it can be locked) |
| Retries | The worker runs `queue:work --tries=5 --backoff=5,30,120`. A callback that can't be saved throws, Laravel answers 500, and Safaricom retries |
| Fail before money moves | `PublicUrl` runs before the push: `MPESA_PUBLIC_URL` if set, otherwise `GET http://ngrok:4040/api/tunnels` (2 s timeout), picking the `https` tunnel. `NoPublicUrl` or a `ConnectionException` becomes a 503 in `PayOrderController` |
| Check status | `CheckOrder`: no `ResultCode` or code `0` records nothing; codes outside `[1, 1019, 1032, 1037, 2001]` mean processing; a final failure is built into a callback payload and passed through `StkCallback::fromPayload` and `SaveMessage`. The query's `ResultCode` is a string, so it is cast before comparing |
| SSE | `response()->eventStream(...)` with a generator: yield the current `OrderView`, then every second `$order->refresh()` and yield on change; stop when final or after `mpesa.stream_seconds` (120); no end marker |
| One request per process | `artisan serve` handles one request at a time, so compose sets `PHP_CLI_SERVER_WORKERS: 4`: an open stream can't block a callback |

## Commands

```bash
docker compose exec api php artisan test                      # 38 tests, against the malipo_test database
docker compose exec api php artisan test --filter=OrderEventsTest
docker compose exec api php artisan migrate
docker compose exec api php artisan mpesa:pay 07XXXXXXXX 1    # create an order and send a real prompt (needs the tunnel)
docker compose restart worker                                 # after changing job code: the worker keeps code in memory
```

Tests fake Daraja and ngrok with `Http::fake`; the test queue runs jobs at once (`sync`), so a saved callback is
processed inside the request.

## Roadmap (this backend)

- [ ] Serve with PHP-FPM behind nginx, or Octane, instead of `php artisan serve`.
- [ ] A production image that copies the code in and runs `composer install --no-dev` at build time (the dev image only
      installs PHP; the code is mounted).
- [ ] The lost-callback sweeper as a scheduled command in `routes/console.php`, reusing `CheckOrder`.
- [ ] Wake the stream on change: Postgres `LISTEN/NOTIFY` from `ProcessMessage`, or Laravel broadcasting (Reverb).
