import { resolve } from 'node:path';
import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

/*
 * Public site (ADR-0006 §1): HTML pages generated at build time (multi-page),
 * JavaScript only in the sign-up form (PRD-009, later). Each page is one input.
 * In development only the public API is forwarded (ADR-0006 §2).
 */
const backend = process.env.VITE_BACKEND_URL ?? 'http://nginx';

export default defineConfig({
  plugins: [tailwindcss()],
  server: {
    port: 5174,
    strictPort: true,
    proxy: {
      '/api/v1/public': { target: backend, changeOrigin: false, xfwd: true },
    },
  },
  build: {
    rollupOptions: {
      input: {
        index: resolve(import.meta.dirname, 'index.html'),
      },
    },
  },
});
