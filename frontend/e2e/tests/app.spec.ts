import { expect, test } from '@playwright/test';
import { EXPECTED_CSP, collectConsoleErrors, loadedPlexFaces } from './csp';

test.describe('ADR-0006: application (app)', () => {
  test('ADR-0006: the application is served with the strict CSP and loads without a violation', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const fontResponse = page.waitForResponse((r) => /\/assets\/ibm-plex-sans-latin-400-normal-[^/]+\.woff2$/.test(r.url()));

    // A public screen: it does not call the API, so the console must stay clean.
    const response = await page.goto('/entrar');

    expect(response?.headers()['content-security-policy']).toBe(EXPECTED_CSP);
    expect(response?.headers()['x-content-type-options']).toBe('nosniff');
    expect(response?.headers()['referrer-policy']).toBe('same-origin');
    await expect(page.getByRole('heading', { level: 1, name: 'Entrar' })).toBeVisible();
    await expect(page.locator('body')).toHaveCSS('font-family', /IBM Plex Sans/);
    expect((await fontResponse).status()).toBe(200);
    expect(await loadedPlexFaces(page)).toContain('400');
    expect(errors).toEqual([]);
  });

  test('RN-IAM-018: without a session, the application asks GET /me, gets 401 and goes to the login', async ({ page }) => {
    const me = page.waitForResponse((r) => r.url().endsWith('/api/v1/me'));

    await page.goto('/');

    expect((await me).status()).toBe(401);
    await expect(page).toHaveURL(/\/entrar$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Entrar' })).toBeVisible();
  });

  test('ADR-0006: any path of the SPA serves the application, which shows its own not found page', async ({ page }) => {
    const response = await page.goto('/caminho/que-nao-existe');

    expect(response?.status()).toBe(200);
    await expect(page.getByRole('heading', { level: 1, name: 'Página não encontrada' })).toBeVisible();
  });

  test('ADR-0006: the login and suspended account screens exist for 401 and 403', async ({ page }) => {
    await page.goto('/entrar');
    await expect(page.getByRole('heading', { level: 1, name: 'Entrar' })).toBeVisible();

    await page.goto('/conta-suspensa');
    await expect(page.getByRole('heading', { level: 1, name: 'Conta suspensa' })).toBeVisible();
  });

  test('RN-ASS-062: the delinquent account screen asks for the session', async ({ page }) => {
    await page.goto('/conta-bloqueada');

    await expect(page).toHaveURL(/\/entrar$/);
  });

  test('ADR-0006: /api/v1 reaches the backend on the same origin and answers problem+json', async ({ request }) => {
    const response = await request.get('/api/v1/nao-existe', { headers: { Accept: 'application/json' } });

    expect(response.status()).toBe(404);
    expect(response.headers()['content-type']).toBe('application/problem+json');
    expect(response.headers()['x-correlation-id']).toMatch(/^[0-9a-f-]{36}$/);
    expect(await response.json()).toMatchObject({ code: 'NOT_FOUND', status: 404 });
  });

  test('ADR-0006: built assets are cached for long, index.html never', async ({ page, request }) => {
    const index = await request.get('/');
    expect(index.headers()['cache-control']).toBe('no-cache');

    await page.goto('/');
    const script = await page.locator('script[type="module"]').getAttribute('src');
    expect(script).toMatch(/^\/assets\//);

    const asset = await request.get(script ?? '');
    expect(asset.headers()['cache-control']).toBe('public, max-age=31536000, immutable');
  });
});
