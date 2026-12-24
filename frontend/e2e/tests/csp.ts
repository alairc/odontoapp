import type { Page } from '@playwright/test';

/** ADR-0006 §6: the fixed, strict CSP served with every page. */
export const EXPECTED_CSP = "default-src 'self'; script-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'";

/**
 * D-026: IBM Plex Sans really loaded from the build, not only declared in the CSS
 * (a blocked or missing file would fall back to system-ui and keep the declaration).
 */
export async function loadedPlexFaces(page: Page): Promise<string[]> {
  return page.evaluate(async () => {
    await document.fonts.ready;

    return [...document.fonts]
      .filter((face) => face.family.replaceAll(/["']/g, '') === 'IBM Plex Sans' && face.status === 'loaded')
      .map((face) => face.weight);
  });
}

/** Console errors of the page (a CSP violation shows up here). */
export function collectConsoleErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('console', (message) => {
    if (message.type() === 'error') {
      errors.push(message.text());
    }
  });
  page.on('pageerror', (error) => errors.push(error.message));

  return errors;
}
