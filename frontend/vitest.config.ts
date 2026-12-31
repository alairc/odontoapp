import { defineConfig } from 'vitest/config';

/** Every package with tests is a Vitest project (ADR-0003 §6). E2E is Playwright, apart. */
export default defineConfig({
  test: {
    projects: [
      'packages/*',
      'app',
      'site',
      {
        test: {
          name: 'tooling',
          include: ['tooling/**/*.test.ts'],
          environment: 'node',
          // The first lintText loads the whole ESLint config.
          testTimeout: 30_000,
        },
      },
    ],
  },
});
