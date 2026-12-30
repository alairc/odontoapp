import { expect, test, type Page, type Route } from '@playwright/test';
import { collectConsoleErrors } from './csp';

/*
 * Login and invitation (delivery 6, step 3). The first tests reach the real
 * backend through the proxy (XSRF cookie, problem+json); the flows that need a
 * user or an invitation in the database answer from page.route until a demo
 * seed exists (T-122).
 */

const MARIA = {
  id: '0193b4c2-0000-7000-8000-000000000001',
  name: 'Dra. Maria Teles',
  email: 'maria.teles@exemplo.com',
  kind: 'professional',
  titular: true,
  agenda_color: 'dark_green',
  cro: { number: '12345', state: 'SP' },
  clinic: { id: '0193b4c2-0000-7000-8000-0000000000c1', name: 'Clínica Sorriso Vivo' },
};

const json = (route: Route, status: number, body: unknown, contentType = 'application/json') =>
  route.fulfill({ status, contentType, body: JSON.stringify(body) });

const problem = (route: Route, status: number, code: string, title: string, violations: unknown[] = []) =>
  json(route, status, { type: 'about:blank', title, status, detail: title, code, violations, correlation_id: null }, 'application/problem+json');

async function fakeSession(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
}

/*
 * What the agenda, the start page (T-189), asks after the login. Without these,
 * the real backend answers 401 (there is no real session) and the app goes back
 * to the login, which made the tests depend on catching the screen before that
 * (T-135).
 */
async function fakeStartScreen(page: Page) {
  await page.route('**/api/v1/me/permissions', (route) => json(route, 200, { data: ['schedule.manage'] }));
  await page.route('**/api/v1/subscription/status', (route) =>
    json(route, 200, { data: { status: 'active', trial: null, overdue: null, sees_invoices: false, payment_instructions: null, support_email: null } }),
  );
  await page.route('**/api/v1/professionals', (route) => json(route, 200, { data: [{ user_id: MARIA.id, name: MARIA.name, agenda_color: MARIA.agenda_color }] }));
  await page.route('**/api/v1/agenda-preferences', (route) =>
    json(route, 200, { data: { view: 'week', date: null, professional_id: null, side_by_side: [] } }),
  );
  await page.route('**/api/v1/waitlist', (route) => json(route, 200, { data: [] }));
  await page.route('**/api/v1/removed-professional-appointments', (route) => json(route, 200, { data: [] }));
  await page.route('**/api/v1/agendas/*/days?*', (route) => {
    const query = new URL(route.request().url()).searchParams;
    const days = [];
    for (let date = new Date(`${query.get('from')}T00:00:00Z`); date <= new Date(`${query.get('to')}T00:00:00Z`); date.setUTCDate(date.getUTCDate() + 1)) {
      const weekday = date.getUTCDay() || 7;
      const working = weekday <= 5;
      days.push({
        date: date.toISOString().slice(0, 10),
        weekday,
        working,
        hours: working ? { start: '08:00', end: '18:00' } : null,
        slot_minutes: 30,
        closed: false,
        holidays: [],
        weekly_blocks: [],
        blocks: [],
        appointments: [],
        released: [],
      });
    }

    return json(route, 200, { data: { today: query.get('from'), professional_id: MARIA.id, days } });
  });
}

/** Signed in, the agenda shows the professional's week and stays: no 401 sent it back to the login. */
async function expectStartScreen(page: Page) {
  await expect(page.getByRole('heading', { level: 1, name: 'Agenda' })).toBeVisible();
  await expect(page.getByText(`${MARIA.name} · semana de`, { exact: false })).toBeVisible();
  await expect(page).toHaveURL(/\/agenda$/);
}

test.describe('RN-IAM-017: login (real backend)', () => {
  test('RN-IAM-017: wrong credentials reach the API with the XSRF cookie and come back as a clear message', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const cookie = page.waitForResponse((r) => r.url().endsWith('/sanctum/csrf-cookie'));
    const login = page.waitForResponse((r) => r.url().endsWith('/api/v1/auth/login'));

    await page.goto('/entrar');
    await page.getByLabel('E-mail').fill(`ninguem-${Date.now()}@exemplo.com`);
    await page.getByLabel('Senha', { exact: true }).fill('senha-ficticia');
    await page.getByRole('button', { name: 'Entrar' }).click();

    expect((await cookie).status()).toBe(204);
    const answer = await login;
    expect(answer.request().headers()['x-xsrf-token']).toBeTruthy();
    expect(answer.status()).toBe(422);
    await expect(page.getByRole('alert')).toHaveText('E-mail ou senha incorretos.');
    // The 422 itself is logged by the browser; nothing else (no CSP violation).
    expect(errors.filter((error) => !error.includes('422'))).toEqual([]);
  });

  test('RN-IAM-010: an invitation link that does not exist says the invitation no longer counts', async ({ page }) => {
    const inspect = page.waitForResponse((r) => r.url().endsWith('/api/v1/invitations/inspect'));

    await page.goto('/convite/token-ficticio-que-nao-existe');

    expect((await inspect).status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Este convite não vale mais' })).toBeVisible();
    await page.getByRole('link', { name: 'Já tenho acesso: entrar' }).click();
    await expect(page).toHaveURL(/\/entrar$/);
  });

  test('RN-IAM-035: a recovery link that does not exist offers a new one', async ({ page }) => {
    const inspect = page.waitForResponse((r) => r.url().endsWith('/api/v1/auth/password/inspect'));

    await page.goto('/redefinir-senha/token-ficticio-que-nao-existe');

    const answer = await inspect;
    expect(answer.status()).toBe(404);
    expect((await answer.json()) as { code: string }).toMatchObject({ code: 'PASSWORD_RESET_NOT_FOUND' });
    await expect(page.getByRole('heading', { level: 1, name: 'Este link não vale mais' })).toBeVisible();
    await page.getByRole('link', { name: 'Pedir novo link' }).click();
    await expect(page).toHaveURL(/\/recuperar-senha$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Recuperar senha' })).toBeVisible();
  });
});

test.describe('RN-IAM-017: login flows', () => {
  test('RN-IAM-017: signing in opens the agenda with the signed-in user (T-189)', async ({ page }) => {
    let signedIn = false;
    await fakeSession(page);
    await page.route('**/api/v1/auth/login', (route) => {
      signedIn = true;

      return route.fulfill({ status: 204 });
    });
    await fakeStartScreen(page);
    await page.route('**/api/v1/me', (route) =>
      signedIn ? json(route, 200, { data: MARIA, meta: { time_zone: 'America/Sao_Paulo' } }) : problem(route, 401, 'UNAUTHENTICATED', 'Não autenticado.'),
    );

    await page.goto('/entrar');
    await page.getByLabel('E-mail').fill(MARIA.email);
    await page.getByLabel('Senha', { exact: true }).fill('senha-ficticia');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expectStartScreen(page);
    await expect(page.getByText('Clínica Sorriso Vivo', { exact: true })).toBeVisible();
  });

  test('RN-IAM-017: when the API asks for the captcha, the browser solves the proof of work and signs in', async ({ page }) => {
    const bodies: { captcha?: { challenge: string; solution: string } }[] = [];
    await fakeSession(page);
    await page.route('**/api/v1/auth/captcha', (route) =>
      json(route, 200, { data: { challenge: 'desafio-ficticio-e2e', difficulty: 12, expires_at: '2099-01-01T00:00:00Z' } }),
    );
    await page.route('**/api/v1/auth/login', (route) => {
      const body = route.request().postDataJSON() as { captcha?: { challenge: string; solution: string } };
      bodies.push(body);

      return body.captcha
        ? route.fulfill({ status: 204 })
        : problem(route, 422, 'CAPTCHA_REQUIRED', 'Confirme que você não é um robô.', [
            { field: 'captcha', code: 'CAPTCHA_REQUIRED', message: 'Resolva o desafio de segurança.' },
          ]);
    });
    await page.route('**/api/v1/me', (route) => json(route, 200, { data: MARIA, meta: { time_zone: 'America/Sao_Paulo' } }));
    await fakeStartScreen(page);

    await page.goto('/entrar');
    expect(await page.evaluate(() => window.isSecureContext && typeof crypto.subtle?.digest === 'function')).toBe(true);
    await page.getByLabel('E-mail').fill(MARIA.email);
    await page.getByLabel('Senha', { exact: true }).fill('senha-ficticia');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Agenda' }).or(page.getByRole('alert'))).toBeVisible();
    expect(await page.getByRole('alert').allTextContents()).toEqual([]);
    await expectStartScreen(page);
    expect(bodies).toHaveLength(2);
    const solved = bodies[1]?.captcha;
    expect(solved?.challenge).toBe('desafio-ficticio-e2e');
    const zeroBits = await page.evaluate(async (text) => {
      const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)));
      let bits = 0;
      for (const byte of digest) {
        if (byte !== 0) return bits + Math.clz32(byte) - 24;
        bits += 8;
      }
      return bits;
    }, `${solved?.challenge}:${solved?.solution}`);
    expect(zeroBits).toBeGreaterThanOrEqual(12);
  });

  test('RN-IAM-017: a blocked login says how long to wait', async ({ page }) => {
    await fakeSession(page);
    await page.route('**/api/v1/auth/login', (route) =>
      route.fulfill({
        status: 429,
        headers: { 'Content-Type': 'application/problem+json', 'Retry-After': '45' },
        body: JSON.stringify({ type: 'about:blank', title: 'Muitas requisições', status: 429, detail: null, code: 'TOO_MANY_REQUESTS', violations: [], correlation_id: null }),
      }),
    );

    await page.goto('/entrar');
    await page.getByLabel('E-mail').fill(MARIA.email);
    await page.getByLabel('Senha', { exact: true }).fill('senha-ficticia');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expect(page.getByRole('alert')).toHaveText('Muitas tentativas seguidas. Aguarde 45 segundos e tente de novo.');
  });
});

test.describe('RN-IAM-010: invitation acceptance flow', () => {
  const invitation = {
    name: 'Juliana Prado',
    email: 'juliana.prado@exemplo.com',
    kind: 'collaborator',
    titular: false,
    clinic_name: 'Clínica Sorriso Vivo',
    expires_at: '2026-12-19T14:30:00Z',
  };

  test('RN-IAM-012: password violations show on their fields, then the access is created and leads to the login', async ({ page }) => {
    let tries = 0;
    await fakeSession(page);
    await page.route('**/api/v1/invitations/inspect', (route) => json(route, 200, { data: invitation }));
    await page.route('**/api/v1/invitations/accept', (route) => {
      tries++;

      return tries === 1
        ? problem(route, 422, 'VALIDATION_FAILED', 'Dados inválidos.', [
            { field: 'password', code: 'PASSWORD_TOO_SHORT', message: 'A senha precisa ter pelo menos 8 caracteres.' },
            { field: 'password_confirmation', code: 'PASSWORD_CONFIRMATION_MISMATCH', message: 'A confirmação não é igual à senha.' },
          ])
        : json(route, 201, { data: { user_id: '0193b4c2-0000-7000-8000-000000000003' } });
    });

    await page.goto('/convite/convite-ficticio-0193b4c2');
    await expect(page.getByRole('heading', { level: 1, name: 'Você foi convidado para a Clínica Sorriso Vivo' })).toBeVisible();
    await expect(page.getByText('Este link é de uso único e vale até 19/12/2026, 11:30.')).toBeVisible();

    await page.getByLabel('Senha', { exact: true }).fill('curta');
    await page.getByLabel('Confirme a senha').fill('outra');
    await page.getByRole('button', { name: 'Criar acesso' }).click();
    await expect(page.getByText('A senha precisa ter pelo menos 8 caracteres.')).toBeVisible();
    await expect(page.getByText('A confirmação não é igual à senha.')).toBeVisible();

    await page.getByLabel('Senha', { exact: true }).fill('senha-ficticia-longa');
    await page.getByLabel('Confirme a senha').fill('senha-ficticia-longa');
    await page.getByRole('button', { name: 'Criar acesso' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Acesso criado' })).toBeVisible();
    await page.getByRole('link', { name: 'Ir para o login' }).click();
    await expect(page).toHaveURL(/\/entrar$/);
  });
});
