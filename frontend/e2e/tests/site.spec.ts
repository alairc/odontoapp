import { expect, test } from '@playwright/test';
import { SITE_URL } from '../playwright.config';
import { EXPECTED_CSP, collectConsoleErrors, loadedPlexFaces } from './csp';

test.describe('ADR-0006: public site (site)', () => {
  test('ADR-0006: the site is static HTML, with the strict CSP and no JavaScript on the plans page', async ({ page }) => {
    const errors = collectConsoleErrors(page);

    const response = await page.goto(SITE_URL);

    expect(response?.headers()['content-security-policy']).toBe(EXPECTED_CSP);
    await expect(page).toHaveTitle('OdontoApp — sistema para clínicas odontológicas');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Sistema para clínicas odontológicas');
    await expect(page.locator('script')).toHaveCount(0);
    expect(await loadedPlexFaces(page)).toContain('400');
    expect(errors).toEqual([]);
  });

  test('ADR-0006: the site forwards only the public API to the backend', async ({ request }) => {
    const publicApi = await request.get(`${SITE_URL}/api/v1/public/nao-existe`, { headers: { Accept: 'application/json' } });
    const privateApi = await request.get(`${SITE_URL}/api/v1/nao-existe`, { headers: { Accept: 'application/json' } });

    expect(publicApi.headers()['content-type']).toBe('application/problem+json');
    expect(privateApi.status()).toBe(404);
    expect(privateApi.headers()['content-type']).not.toBe('application/problem+json');
  });
});
