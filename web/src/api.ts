// The shapes the Laravel API returns, and one function per endpoint. Requests go to /api, which Vite proxies to the
// api container, so the page and the API share one origin.

export type OrderStatus = 'unpaid' | 'paid'
export type PaymentStatus = 'waiting' | 'paid' | 'failed'

/** The latest payment attempt for an order. */
export interface Payment {
  status: PaymentStatus
  receipt: string | null // the M-Pesa code, once paid (matches the customer's SMS)
  review: string | null // set when a person must look at it (e.g. "Amount mismatch"): treat as final
  description: string | null // Safaricom's words, e.g. "Request cancelled by user"
}

/** OrderView::of($order) on the server: the same shape from GET, "Check status" and every SSE event. */
export interface Order {
  id: number
  reference: string // e.g. ORD-TKWM0G
  amount: number // whole shillings
  status: OrderStatus
  payment: Payment | null // null until the first "Pay with M-Pesa"
}

/** What "Check status" learned from Safaricom: null when there was nothing to ask (no payment, or already final). */
export type SafaricomAnswer = 'processing' | 'confirmed' | 'failed' | null

/** Laravel's error bodies: validation (422) has `message` and `errors`; our own errors have `error`. */
export class ApiError extends Error {}

async function call<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(`/api${path}`, {
    ...init,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...init?.headers },
  })
  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    throw new ApiError(body.error ?? body.message ?? `Request failed (${response.status})`)
  }
  return body as T
}

export const api = {
  /** POST /api/orders: a new unpaid order. */
  createOrder: (amount: number) => call<Order>('/orders', { method: 'POST', body: JSON.stringify({ amount }) }),

  /** GET /api/orders: the latest 10, newest first. */
  recentOrders: () => call<Order[]>('/orders'),

  /** GET /api/orders/{id}: the current state, read only. */
  order: (id: number) => call<Order>(`/orders/${id}`),

  /** POST /api/orders/{id}/pay: sends the M-Pesa prompt to the phone. 202 when Safaricom accepted it. */
  pay: (id: number, phone: string) =>
    call<{ checkout_request_id: string; status: PaymentStatus }>(`/orders/${id}/pay`, {
      method: 'POST',
      body: JSON.stringify({ phone }),
    }),

  /** POST /api/orders/{id}/check: asks Safaricom about a waiting payment; may record a failure. */
  check: (id: number) => call<Order & { safaricom: SafaricomAnswer }>(`/orders/${id}/check`, { method: 'POST' }),

  /** GET /api/orders/{id}/events as an EventSource. Each `status` event carries an Order. */
  events: (id: number) => new EventSource(`/api/orders/${id}/events`),
}

/** Paid, failed or under review: nothing more will change. Mirrors isFinal() in OrderController. */
export function isFinal(order: Order): boolean {
  return order.status === 'paid' || order.payment?.status === 'failed' || order.payment?.review != null
}
