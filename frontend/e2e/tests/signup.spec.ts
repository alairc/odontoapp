import { expect, test, type Route } from '@playwright/test';
import { SITE_URL } from '../playwright.config';
import { collectConsoleErrors } from './csp';

/* The sign-up of the site (RN-ASS-020 to RN-ASS-024) in a real browser, with the API simulated and fictitious data. */

const PLAN = '01936c00-0000-7000-8000-000000000001';
const SIGNUP = '01936c00-0000-7000-8000-0000000000aa';
const EMAIL = 'maria.teles@sorrisovivo.example';
const json = (route: Route, status: number, body: unknown) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

test.beforeEach(async ({ page }) => {
  await page.route('**/api/v1/public/plans', (route) =>
    json(route, 200, {
      data: [{ plan_id: PLAN, name: 'Essencial', description: 'Para começar.', price_cents: 19990, billing_period: 'monthly', max_professionals: 2, max_users: 5, max_exam_storage_gb: 20 }],
      meta: { terms_version: 'v1', privacy_version: 'v1', support_email: 'suporte@odontoapp.example' },
    }),
  );
});

test('RN-ASS-020 and RN-ASS-023: from the plan of the home to the request sent, with no password and the captcha solved by the browser', async ({ page }) => {
  const errors = collectConsoleErrors(page);
  let sent: Record<string, unknown> = {};
  await page.route('**/api/v1/public/captcha', (route) => json(route, 200, { data: { challenge: 'desafio-ficticio-e2e', difficulty: 12, expires_at: '2099-01-01T00:00:00Z' } }));
  await page.route('**/api/v1/public/signups', (route) => {
    sent = route.request().postDataJSON() as Record<string, unknown>;

    return json(route, 201, { data: { signup_id: SIGNUP, email: EMAIL, emailed: true } });
  });

  await page.goto(`${SITE_URL}/cadastro?plano=${PLAN}`);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Quem vai contratar?');
  await page.getByRole('button', { name: 'Continuar' }).click();

  for (const [label, value] of [
    ['Razão social', 'Sorriso Vivo Odontologia Ltda.'],
    ['CNPJ', '11.222.333/0001-81'],
    ['Inscrição municipal', '1.234.567-8'],
    ['Nome fantasia', 'Clínica Sorriso Vivo'],
    ['Telefone comercial', '(11) 3456-7890'],
    ['CEP', '01310-100'],
    ['Logradouro', 'Rua das Acácias'],
    ['Número', '100'],
    ['Bairro', 'Centro'],
    ['Cidade', 'São Paulo'],
  ] as const) {
    await page.getByLabel(label, { exact: true }).fill(value);
  }
  await page.getByLabel('UF', { exact: true }).selectOption('SP');
  await page.getByRole('button', { name: 'Continuar' }).click();

  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Seu acesso');
  await expect(page.locator('input[type="password"]')).toHaveCount(0);
  await page.getByLabel('Seu nome').fill('Dra. Maria Teles');
  await page.getByLabel('E-mail', { exact: true }).fill(EMAIL);
  await page.getByLabel('Celular').fill('(11) 98765-4321');
  await page.getByRole('checkbox').check();
  await page.getByRole('button', { name: 'Concluir cadastro' }).click();

  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Confirme seu e-mail');
  await expect(page.getByText(EMAIL)).toBeVisible();
  expect(sent).toMatchObject({ plan_id: PLAN, trade_name: 'Clínica Sorriso Vivo', terms_version: 'v1', titular: { email: EMAIL }, captcha: { challenge: 'desafio-ficticio-e2e' } });
  expect(errors).toEqual([]);
});

test('RN-ASS-021: the link of the e-mail confirms only by the button', async ({ page }) => {
  const bodies: unknown[] = [];
  await page.route('**/api/v1/public/signups/confirmation', (route) => {
    bodies.push(route.request().postDataJSON());

    return route.fulfill({ status: 204 });
  });

  await page.goto(`${SITE_URL}/cadastro/confirmar#${SIGNUP}.segredo-ficticio`);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Confirme seu e-mail');
  expect(bodies).toEqual([]);

  await page.getByRole('button', { name: 'Confirmar meu e-mail' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Cadastro recebido, em análise');
  expect(bodies).toEqual([{ signup_id: SIGNUP, token: 'segredo-ficticio' }]);
});
