# malipo: the Laravel backend

The API behind the page in `../web`. Laravel 13 on PHP 8.4, PostgreSQL 17. Run everything from the repository root
with Docker Compose; see the [main README](../README.md) for setup, how it works and the design decisions.

## Where things are

| Concern | Files |
| --- | --- |
| Routes | `routes/api.php` (HTTP), `routes/console.php` (`mpesa:pay`) |
| Controllers | `app/Http/Controllers/`: `OrderController` (create, list, show, check, SSE events), `PayOrderController`, `StkCallbackController` |
| Payment logic | `app/Payments/`: `RequestPayment`, `Daraja`, `PublicUrl`, `SaveMessage`, `ProcessMessage`, `CheckOrder`, `OrderView`, `StkCallback` |
| The queued job | `app/Jobs/ProcessMpesaMessage.php` (runs `ProcessMessage`) |
| Models and statuses | `app/Models/` (`Order`, `PaymentRequest`, `MpesaMessage`), `app/Enums/` |
| Schema | `database/migrations/2026_12_14_000001_create_payment_tables.php` |
| Settings | `config/mpesa.php` (read from `.env`; see `.env.example`) |
| Tests | `tests/Feature/` (38 tests, against the `malipo_test` database) |

## Commands

```bash
docker compose exec api php artisan test                      # all tests
docker compose exec api php artisan test --filter=OrderEventsTest
docker compose exec api php artisan migrate
docker compose exec api php artisan mpesa:pay 07XXXXXXXX 1    # send a real prompt (needs the tunnel)
docker compose restart worker                                 # after changing job code: the worker keeps code in memory
```

## Roadmap (this backend)

- [ ] Serve with PHP-FPM behind nginx, or Octane, instead of `php artisan serve` (one request per process; four
      processes here so an open status stream can't block callbacks).
- [ ] A production image that copies the code in and runs `composer install --no-dev` at build time (the dev image only
      installs PHP; the code is mounted).
- [ ] The lost-callback sweeper as a scheduled command in `routes/console.php`, reusing `CheckOrder`.
- [ ] Wake the status stream on change: Postgres `LISTEN/NOTIFY` from `ProcessMessage`, or Laravel broadcasting
      (Reverb), instead of re-reading the order every second.
