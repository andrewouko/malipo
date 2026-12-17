import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState, type SubmitEvent } from "react";
import { api, type Order, type SafaricomAnswer } from "./api";
import { useOrderEvents } from "./useOrderEvents";

/** One page: create an order, pay it with M-Pesa, watch the status live, and see recent orders. */
export default function App() {
  const queryClient = useQueryClient();
  const [orderId, setOrderId] = useState<number | null>(null);
  const [amount, setAmount] = useState("1");
  const [phone, setPhone] = useState("");
  const [safaricomAnswer, setSafaricomAnswer] = useState<SafaricomAnswer>(null);

  const currentOrder = useQuery({
    queryKey: ["order", orderId],
    queryFn: () => api.order(orderId!),
    enabled: orderId !== null,
    staleTime: Infinity, // updates come from the stream and the "Check status" button
  });
  const order = currentOrder.data;

  const recentOrders = useQuery({
    queryKey: ["orders"],
    queryFn: api.recentOrders,
  });

  const createOrder = useMutation({
    mutationFn: (amount: number) => api.createOrder(amount),
    onSuccess: (created) => {
      queryClient.setQueryData(["order", created.id], created);
      setOrderId(created.id);
      setSafaricomAnswer(null);
      queryClient.invalidateQueries({ queryKey: ["orders"] });
    },
  });

  const makePayment = useMutation({
    mutationFn: ({
      orderId,
      phoneNum,
    }: {
      orderId: number;
      phoneNum: string;
    }) => api.pay(orderId, phoneNum),
    onSuccess: async (_, { orderId }) => {
      setSafaricomAnswer(null);
      // The fresh "waiting" status opens the stream (see useOrderEvents below).
      await queryClient.invalidateQueries({ queryKey: ["order", orderId] });
      await queryClient.invalidateQueries({ queryKey: ["orders"] });
    },
  });

  const checkPaymentStatus = useMutation({
    mutationFn: (orderId: number) => api.check(orderId),
    onSuccess: async ({ safaricom, ...checked }) => {
      await queryClient.setQueryData(["order", checked.id], checked);
      setSafaricomAnswer(safaricom);
      await queryClient.invalidateQueries({ queryKey: ["orders"] });
    },
  });

  // Live updates only while a payment is waiting; a retry (failed -> waiting) re-opens the stream.
  useOrderEvents(order?.payment?.status === "waiting" ? order.id : null);

  const canPay =
    order?.status === "unpaid" && order?.payment?.status !== "waiting";

  function onCreate(e: SubmitEvent) {
    e.preventDefault();
    createOrder.mutate(Number(amount));
  }

  function onPay(e: SubmitEvent) {
    e.preventDefault();
    if (order) makePayment.mutate({ orderId: order.id, phoneNum: phone });
  }

  return (
    <main className="mx-auto max-w-2xl space-y-6 p-8 font-sans text-gray-900">
      <header>
        <h1 className="text-2xl font-semibold">Malipo</h1>
        <p className="text-sm text-gray-500">
          Pay for an order with M-Pesa. The status updates by itself.
        </p>
      </header>

      {/* 1. New order */}
      <section className="rounded-lg border p-4">
        <h2 className="mb-3 font-medium">1. New order</h2>
        <form onSubmit={onCreate} className="flex items-end gap-3">
          <label className="flex flex-col text-sm">
            <span>Amount (KES)</span>
            <input
              type="number"
              min={1}
              max={250000}
              step={1}
              required
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              className="mt-1 w-32 rounded border px-2 py-1"
            />
          </label>
          <button
            type="submit"
            disabled={createOrder.isPending}
            className="rounded bg-gray-900 px-4 py-1.5 text-white disabled:opacity-50"
          >
            {createOrder.isPending ? "Creating…" : "Create order"}
          </button>
        </form>
        <ErrorText error={createOrder.error} />
        {order && (
          <p className="mt-3 text-sm">
            <span className="font-mono">{order.reference}</span> · KES{" "}
            {order.amount.toLocaleString()}
          </p>
        )}
      </section>

      {/* 2. Pay */}
      <section className={`rounded-lg border p-4 ${order ? "" : "opacity-50"}`}>
        <h2 className="mb-3 font-medium">2. Pay with M-Pesa</h2>
        <form onSubmit={onPay} className="flex items-end gap-3">
          <label className="flex flex-col text-sm">
            <span>Phone number</span>
            <input
              type="tel"
              placeholder="07XX XXX XXX"
              required
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="mt-1 w-44 rounded border px-2 py-1"
            />
          </label>
          <button
            type="submit"
            disabled={!canPay || makePayment.isPending}
            className="rounded bg-green-700 px-4 py-1.5 text-white disabled:opacity-50"
          >
            {makePayment.isPending ? "Sending…" : "Pay with M-Pesa"}
          </button>
        </form>
        <ErrorText error={makePayment.error} />
      </section>

      {/* 3. Status */}
      <section className={`rounded-lg border p-4 ${order ? "" : "opacity-50"}`}>
        <h2 className="mb-3 font-medium">3. Status</h2>
        <p className="text-sm" aria-live="polite">
          {order ? statusLine(order) : "No order yet"}
        </p>
        {safaricomAnswer && (
          <p className="mt-1 text-xs text-gray-500">
            {safaricomLine(safaricomAnswer)}
          </p>
        )}
        <button
          onClick={() => order && checkPaymentStatus.mutate(order.id)}
          disabled={!order?.payment || checkPaymentStatus.isPending}
          className="mt-3 rounded border px-3 py-1 text-sm disabled:opacity-50"
        >
          {checkPaymentStatus.isPending ? "Asking Safaricom…" : "Check status"}
        </button>
        <ErrorText error={checkPaymentStatus.error} />
      </section>

      {/* Recent orders */}
      <section>
        <h2 className="mb-2 font-medium">Recent orders</h2>
        <table className="w-full text-left text-sm">
          <thead className="text-gray-500">
            <tr>
              <th>Reference</th>
              <th>KES</th>
              <th>Status</th>
              <th>Receipt</th>
            </tr>
          </thead>
          <tbody>
            {recentOrders.data?.map((o) => (
              <tr
                key={o.id}
                onClick={() => setOrderId(o.id)}
                className="cursor-pointer border-t hover:bg-gray-50"
              >
                <td className="py-1 font-mono">{o.reference}</td>
                <td>{o.amount.toLocaleString()}</td>
                <td>
                  {o.status}
                  {o.payment ? ` / ${o.payment.status}` : ""}
                </td>
                <td className="font-mono">{o.payment?.receipt ?? ""}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </main>
  );
}

/** What the customer reads for an order: the order's and the payment's statuses, mapped. */
function statusLine(order: Order): string {
  const p = order.payment;
  if (p?.review) return `Being checked by our team: ${p.review}`;
  if (order.status === "paid")
    return `✓ Paid · receipt ${p?.receipt ?? "pending"}`;
  if (!p) return "Not paid yet";
  if (p.status === "waiting")
    return "Check your phone and enter your M-Pesa PIN…";
  if (p.status === "failed")
    return `✗ Not paid: ${p.description ?? "the payment did not go through"}. You can try again.`;
  return "Not paid yet";
}

function safaricomLine(answer: Exclude<SafaricomAnswer, null>): string {
  return {
    processing: "Safaricom says it is still processing. Wait a moment.",
    confirmed: "Safaricom confirms the payment; waiting for the receipt…",
    failed: "Safaricom says the payment did not go through.",
  }[answer];
}

function ErrorText({ error }: { error: Error | null }) {
  return error ? (
    <p className="mt-2 text-sm text-red-700">{error.message}</p>
  ) : null;
}
