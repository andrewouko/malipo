import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// The dev server runs in the `web` container. Requests to /api go to the Laravel container over the compose network,
// so the browser only ever talks to one origin (localhost:5173) and there is no CORS to configure.
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    host: '0.0.0.0', // listen on every interface in the container, so the published port reaches it
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': { target: process.env.API_URL ?? 'http://api:8000', changeOrigin: true },
    },
  },
})
