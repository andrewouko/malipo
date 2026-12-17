import { useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { api, isFinal, type Order } from './api'

/**
 * Keeps ['order', orderId] up to date from the server's SSE stream while orderId is not null.
 * App passes the id only while the payment is waiting, so a retry (failed -> waiting) re-opens the stream.
 */
export function useOrderEvents(orderId: number | null): void {
  const queryClient = useQueryClient()

  useEffect(() => {
    if (orderId === null) return

    const stream = api.events(orderId)
    stream.addEventListener('status', (e) => {
      const order = JSON.parse((e as MessageEvent).data) as Order
      queryClient.setQueryData(['order', order.id], order)
      queryClient.invalidateQueries({ queryKey: ['orders'] })
      if (isFinal(order)) {
        stream.close()
      }
    })
    return () => stream.close()
  }, [orderId, queryClient])
}
