import { expect, test } from '@playwright/test';
import { APP_URL, SITE_URL } from '../playwright.config';
import { EXPECTED_CSP, collectConsoleErrors, loadedPlexFaces } from './csp';

test.describe('ADR-0006: public site (site)', () => {
  test('ADR-0006: the home is static HTML, with the strict CSP, and asks the API only for the plans', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const calls: string[] = [];
    page.on('request', (request) => {
      if (request.url().includes('/api/')) {
        calls.push(new URL(request.url()).pathname);
      }
    });

    const response = await page.goto(SITE_URL);

    expect(response?.headers()['content-security-policy']).toBe(EXPECTED_CSP);
    expect(await response?.text()).toContain('A clínica inteira em uma tela só');
    await expect(page).toHaveTitle('OdontoApp — sistema para clínicas odontológicas');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('A clínica inteira em uma tela só');
    await expect(page.getByText('Carregando os planos…')).toHaveCount(0);
    expect(calls).toEqual(['/api/v1/public/plans']);
    expect(await loadedPlexFaces(page)).toContain('400');
    expect(errors).toEqual([]);
  });

  test('RN-ASS-020: the pages of the sign-up and of the legal texts open at their addresses', async ({ page }) => {
    const errors = collectConsoleErrors(page);

    for (const [path, title] of [
      ['/cadastro', 'Escolha o plano'],
      ['/cadastro/confirmar', 'Este link não vale mais'],
      ['/termos', 'Termos de Uso'],
      ['/privacidade', 'Política de Privacidade'],
    ] as const) {
      const response = await page.goto(`${SITE_URL}${path}`);

      expect(response?.headers()['content-security-policy']).toBe(EXPECTED_CSP);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(title);
    }

    expect(errors).toEqual([]);
  });

  test('ADR-0006: "Entrar" leads to the login of the application', async ({ request }) => {
    const response = await request.get(`${SITE_URL}/entrar`, { maxRedirects: 0 });

    expect(response.status()).toBe(302);
    expect(response.headers().location).toBe(`${APP_URL}/entrar`);
  });

  test('ADR-0006: the site forwards only the public API to the backend', async ({ request }) => {
    const publicApi = await request.get(`${SITE_URL}/api/v1/public/nao-existe`, { headers: { Accept: 'application/json' } });
    const privateApi = await request.get(`${SITE_URL}/api/v1/nao-existe`, { headers: { Accept: 'application/json' } });

    expect(publicApi.headers()['content-type']).toBe('application/problem+json');
    expect(privateApi.status()).toBe(404);
    expect(privateApi.headers()['content-type']).not.toBe('application/problem+json');
  });
});
