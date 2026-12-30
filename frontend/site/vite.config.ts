import { resolve } from 'node:path';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import type { Plugin } from 'vite';
import { defineConfig } from 'vitest/config';

/*
 * Public site (ADR-0006 §1): HTML pages generated at build time (multi-page).
 * JavaScript only where the page needs the API: the plans of the home, the
 * sign-up and the link of the e-mail (PRD-009 §3). Each page is one input.
 * In development only the public API is forwarded (ADR-0006 §2).
 */
const backend = process.env.VITE_BACKEND_URL ?? 'http://nginx';
const page = (file: string) => resolve(import.meta.dirname, file);

/** "Entrar" is /entrar, which nginx sends to the application's host; here, to its Vite server. */
const loginRedirect: Plugin = {
  name: 'site-login-redirect',
  configureServer(server) {
    server.middlewares.use('/entrar', (_request, response) => {
      response.writeHead(302, { Location: 'http://localhost:5173/entrar' }).end();
    });
  },
};

export default defineConfig({
  appType: 'mpa',
  plugins: [react(), tailwindcss(), loginRedirect],
  server: {
    port: 5174,
    strictPort: true,
    proxy: {
      '/api/v1/public': { target: backend, changeOrigin: false, xfwd: true },
    },
  },
  build: {
    rolldownOptions: {
      input: {
        index: page('index.html'),
        cadastro: page('cadastro.html'),
        confirmar: page('cadastro/confirmar.html'),
        termos: page('termos.html'),
        privacidade: page('privacidade.html'),
      },
    },
  },
  test: {
    name: 'site',
    environment: 'jsdom',
    setupFiles: ['../tooling/vitest.setup.ts'],
  },
});
