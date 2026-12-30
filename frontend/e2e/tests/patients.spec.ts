import { expect, test, type Page, type Route } from '@playwright/test';
import { collectConsoleErrors } from './csp';

/*
 * Patient screens (PRD-002): list, global search, registration and record.
 * The API answers from page.route until a demo seed exists (T-122).
 * Fictitious data only.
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

const MARIANA = {
  patient_id: '0193b4c2-0000-7000-8000-0000000000a1',
  name: 'Mariana Lopes',
  masked_cpf: '***.982.247-**',
  mobile: '11987654321',
  birth_date: '1988-03-14',
  age: 38,
  registered_at: '2026-12-01T13:00:00.000Z',
};

const LUCAS_ID = '0193b4c2-0000-7000-8000-0000000000a3';

const RECORD = (id: string, name: string) => ({
  patient_id: id,
  name,
  cpf: null,
  birth_date: null,
  age: null,
  gender: null,
  marital_status: null,
  rg: null,
  profession: null,
  email: null,
  mobile: null,
  phone: null,
  referral: null,
  address: { cep: null, street: null, number: null, complement: null, district: null, city: null, state: null },
  reference_dentist_id: null,
  price_table_id: null,
  insurance_card: null,
  guardian: null,
  guardian_missing: false,
  version: 1,
  registered_at: '2026-12-19T13:00:00.000Z',
  updated_at: '2026-12-19T13:00:00.000Z',
  removed_at: null,
});

const json = (route: Route, status: number, body: unknown, contentType = 'application/json') =>
  route.fulfill({ status, contentType, body: JSON.stringify(body) });

async function signedIn(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
  await page.route('**/api/v1/me', (route) => json(route, 200, { data: MARIA, meta: { time_zone: 'America/Sao_Paulo' } }));
  await page.route('**/api/v1/me/permissions', (route) => json(route, 200, { data: ['patients.manage', 'patients.delete'] }));
  await page.route('**/api/v1/subscription/status', (route) =>
    json(route, 200, { data: { status: 'active', trial: null, overdue: null, sees_invoices: false, payment_instructions: null, support_email: null } }),
  );
  await page.route('**/api/v1/price-tables', (route) =>
    json(route, 200, {
      data: [
        { id: '0193b4c2-0000-7000-8000-0000000000t0', name: 'Particular', active: true, particular: true, version: 1 },
        { id: '0193b4c2-0000-7000-8000-0000000000t1', name: 'Convênio Bem-Estar', active: true, particular: false, version: 1 },
      ],
    }),
  );
  await page.route('**/api/v1/professionals', (route) => json(route, 200, { data: [{ user_id: MARIA.id, name: MARIA.name, agenda_color: 'dark_green' }] }));
  await page.route(/\/api\/v1\/patients(\?.*)?$/, (route) => {
    if (route.request().method() === 'POST') {
      const body = route.request().postDataJSON() as { name: string; mobile: string | null };

      return body.mobile === '123'
        ? json(
            route,
            422,
            {
              type: 'about:blank',
              title: 'Há dados inválidos. Corrija os campos indicados.',
              status: 422,
              detail: 'Há dados inválidos. Corrija os campos indicados.',
              code: 'VALIDATION_FAILED',
              violations: [{ field: 'mobile', code: 'MOBILE_INVALID', message: 'Informe um celular com DDD e 9 dígitos.' }],
              correlation_id: null,
            },
            'application/problem+json',
          )
        : json(route, 201, { data: { patient_id: LUCAS_ID } });
    }

    return json(route, 200, { data: [MARIANA], meta: { next_cursor: null, per_page: 25 } });
  });
  await page.route(/\/api\/v1\/patients\/autocomplete\?/, (route) => json(route, 200, { data: [MARIANA] }));
  await page.route(`**/api/v1/patients/${MARIANA.patient_id}`, (route) => json(route, 200, { data: { ...RECORD(MARIANA.patient_id, MARIANA.name), age: 38, birth_date: '1988-03-14' } }));
  await page.route(`**/api/v1/patients/${LUCAS_ID}`, (route) => json(route, 200, { data: RECORD(LUCAS_ID, 'Lucas Andrade') }));
}

test.describe('RN-PAC-022: patient screens', () => {
  test('RN-PAC-022: the list shows the patients of the clinic under the strict CSP', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await signedIn(page);

    await page.goto('/pacientes');

    await expect(page.getByRole('heading', { level: 1, name: 'Pacientes' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Mariana Lopes', exact: true })).toBeVisible();
    await expect(page.getByText('***.982.247-**')).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('RN-PAC-026: Ctrl+K opens the search from any screen and Enter opens the record', async ({ page }) => {
    await signedIn(page);
    await page.goto('/pacientes');
    await expect(page.getByRole('heading', { level: 1, name: 'Pacientes' })).toBeVisible();

    await page.keyboard.press('Control+k');
    await page.getByRole('combobox').fill('mar');
    await expect(page.getByRole('option', { name: /Mariana Lopes/ })).toBeVisible();
    await page.keyboard.press('Enter');

    await expect(page.getByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/pacientes/${MARIANA.patient_id}$`));
  });

  test('RN-PAC-002: a violation shows on its field; with only the name the patient is registered', async ({ page }) => {
    await signedIn(page);
    await page.goto('/pacientes/novo');

    await page.getByLabel('Nome completo').fill('Lucas Andrade');
    await page.getByLabel('Celular').fill('123');
    await page.getByRole('button', { name: 'Salvar paciente' }).click();
    await expect(page.getByText('Informe um celular com DDD e 9 dígitos.').first()).toBeVisible();

    await page.getByLabel('Celular').fill('');
    await page.getByRole('button', { name: 'Salvar paciente' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Lucas Andrade' })).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/pacientes/${LUCAS_ID}$`));
  });
});
