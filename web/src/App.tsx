import { useEffect, useState } from 'react'

/** Placeholder: proves the page loads and reaches the API through the proxy. Replaced by the payment screen. */
export default function App() {
  const [api, setApi] = useState('checking…')

  useEffect(() => {
    fetch('/api/health')
      .then((r) => setApi(r.ok ? 'reachable' : `answered ${r.status}`))
      .catch(() => setApi('unreachable'))
  }, [])

  return (
    <main className="mx-auto max-w-xl p-8 font-sans">
      <h1 className="text-2xl font-semibold">Malipo</h1>
      <p className="mt-2 text-gray-600">API: {api}</p>
    </main>
  )
}
