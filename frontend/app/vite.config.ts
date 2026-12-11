import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

/*
 * Same origin, no CORS (ADR-0006 §2): in development Vite forwards the API to
 * the backend nginx, as Caddy/nginx does in production.
 */
const backend = process.env.VITE_BACKEND_URL ?? 'http://nginx';
const forward = { target: backend, changeOrigin: false, xfwd: true };

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      '/api/v1': forward,
      '/sanctum/csrf-cookie': forward,
    },
  },
  build: {
    sourcemap: false,
  },
  test: {
    name: 'app',
    environment: 'jsdom',
    setupFiles: ['../tooling/vitest.setup.ts'],
  },
});
