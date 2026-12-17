# malipo: the page

React 19 with TypeScript, TanStack Query and Tailwind, built with Vite. It talks only to the API described in the
[main README](../README.md#api), so it works with any backend that honours that contract.

## Where things are

| File | What |
| --- | --- |
| `src/api.ts` | The API's types (`Order`, `Payment`, ...) and one function per endpoint; `isFinal` mirrors the backend's rule |
| `src/App.tsx` | The page: new order, pay, live status with "Check status", recent orders; `statusLine` maps an order to what the customer reads |
| `src/useOrderEvents.ts` | The live status: an `EventSource` on `/api/orders/{id}/events` that writes each `status` event into the query cache |
| `src/main.tsx` | The query client (no refetch on window focus: the stream and the button are the update sources) |
| `vite.config.ts` | Dev server on port 5173; `/api` is proxied to the backend |

## How it gets its data

- **Fetching** is TanStack Query: `['order', id]` and `['orders']`, with `staleTime: Infinity` on the order (nothing polls).
- **Live updates** come from SSE: each `status` event is written with `setQueryData(['order', id], order)`, and the
  recent list is invalidated. The stream is open only while the payment is `waiting` and not under review, so a retry
  (failed, then waiting again) re-opens it.
- **Closing:** the hook closes the stream on a final state; otherwise the browser's `EventSource` would reconnect after
  the server ends it, every few seconds, for good. It also closes in the effect's cleanup (React's StrictMode mounts
  effects twice in development).
- **"Check status"** writes the order it gets back into the same cache entry, and shows Safaricom's answer.

## Choosing the backend

The proxy target is the `API_URL` environment variable of the `web` service in `compose.yaml` (default
`http://api:8000`). Pointing it at another backend is the only change needed.

## Commands

The `web` service runs `npm install` and the dev server on start (http://localhost:5173). Others:

```bash
docker compose exec web npx tsc -p tsconfig.app.json --noEmit   # type-check
docker compose exec web npm run lint                             # oxlint
docker compose exec web npm run build                            # production build into dist/
```
