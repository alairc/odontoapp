import { defineConfig, devices } from '@playwright/test';

/*
 * E2E (ADR-0003 §6) against the production image of the front (`web`): static
 * files, CSP and same-origin proxy to the backend, as in production. Runs in the
 * `e2e` service (`make e2e`). The hosts are Docker network aliases of `web`.
 */
export const APP_URL = process.env.E2E_APP_URL ?? 'http://app.odonto.test';
export const SITE_URL = process.env.E2E_SITE_URL ?? 'http://www.odonto.test';

export default defineConfig({
  testDir: './tests',
  forbidOnly: true,
  retries: 0,
  workers: 2,
  reporter: [['list']],
  use: {
    baseURL: APP_URL,
    trace: 'retain-on-failure',
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
  },
  projects: [
    { name: 'chromium', testIgnore: /(auth|signup)\.spec\.ts$/, use: { ...devices['Desktop Chrome'] } },
    {
      // Web Crypto (the captcha of the login and of the sign-up, D-032) needs a secure context: production is HTTPS,
      // the E2E hosts are plain HTTP inside the Docker network. The headless shell ignores
      // this flag, so these tests use the full Chromium.
      name: 'chromium-secure',
      testMatch: /(auth|signup)\.spec\.ts$/,
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chromium',
        launchOptions: { args: [`--unsafely-treat-insecure-origin-as-secure=${APP_URL},${SITE_URL}`] },
      },
    },
  ],
});
