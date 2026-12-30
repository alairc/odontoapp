import { readFile } from 'node:fs/promises';
import { expect, test, type Page, type Route } from '@playwright/test';
import { collectConsoleErrors } from './csp';

/*
 * Dashboard and reports (PRD-007), in the production build under the strict
 * CSP: what the unit tests cannot prove, as the files downloaded, the PDF in
 * another tab and the links between the screens. The API answers from
 * page.route until a demo seed exists (T-122). Fictitious data only.
 */

const JULIANA = {
  id: '0193b4c2-0000-7000-8000-000000000003',
  name: 'Juliana Prado',
  email: 'juliana.prado@exemplo.com',
  kind: 'collaborator',
  titular: false,
  agenda_color: null,
  cro: null,
  clinic: { id: '0193b4c2-0000-7000-8000-0000000000c1', name: 'Clínica Sorriso Vivo' },
};
const MARIA = { id: '0193b4c2-0000-7000-8000-000000000001', name: 'Dra. Maria Teles' };
const PARTICULAR = { id: '0193b4c2-0000-7000-8000-0000000000d0', name: 'Particular' };
const GENERATION = '0193b4c2-0000-7000-8000-0000000000e1';
const ALL_KEYS = ['reports.view', 'reports.financial', 'plans.view'];

const meta = (rows: number) => ({ page: 1, per_page: 50, pages: 1, rows, generation_id: GENERATION });

const OVERDUE = {
  data: [
    {
      patient: { id: '0193b4c2-0000-7000-8000-0000000000a1', name: 'Mariana Lopes', masked_cpf: '***.982.247-**', mobile: '11987654321', overdue_cents: 41152 },
      plan: { id: '0193b4c2-0000-7000-8000-0000000000b1', number: '2026-014' },
      responsible: MARIA,
      price_table: PARTICULAR,
      overdue_cents: 41152,
      days_overdue: 60,
      installments: [{ number: 3, due_date: '2026-10-10', days_overdue: 60, balance_cents: 41152, payment_method: 'pix' }],
    },
  ],
  totals: { cents: 41152, installments: 1, plans: 1, patients: 1 },
  responsible_id: null,
  meta: meta(1),
};

const TO_RETURN = {
  data: [{ patient: { id: '0193b4c2-0000-7000-8000-0000000000a2', name: 'Joana Ribeiro' }, mobile: '11973210098', professional: MARIA, last_attended_on: '2026-05-18' }],
  totals: { patients: 1 },
  meta: meta(1),
};

const DASHBOARD = {
  date: '2026-12-09',
  generated_at: '2026-12-09T13:15:00.000Z',
  professional_id: null,
  agenda: { appointments: 1, missed: 0, patients_to_return: 1, return_months: 6, by_professional: [{ professional: MARIA, appointments: 1, missed: 0 }] },
  financial: null,
};

const CSV = '\uFEFFPaciente;CPF;Vencido\r\nMariana Lopes;***.982.247-**;411,52\r\n';

const json = (route: Route, status: number, body: unknown) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

/** Signs a collaborator in, and records what the reports asked the API for. */
async function signedIn(page: Page, keys: string[] = ALL_KEYS) {
  const asked: { path: string; query: Record<string, string> }[] = [];
  const saved: Record<string, unknown>[] = [];

  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
  await page.route('**/api/v1/me', (route) => json(route, 200, { data: JULIANA, meta: { time_zone: 'America/Sao_Paulo' } }));
  await page.route('**/api/v1/me/permissions', (route) => json(route, 200, { data: keys }));
  await page.route('**/api/v1/subscription/status', (route) =>
    json(route, 200, { data: { status: 'active', trial: null, overdue: null, sees_invoices: false, payment_instructions: null, support_email: null } }),
  );
  await page.route('**/api/v1/professionals', (route) => json(route, 200, { data: [{ user_id: MARIA.id, name: MARIA.name, agenda_color: 'dark_green' }] }));
  await page.route('**/api/v1/price-tables', (route) => json(route, 200, { data: [{ ...PARTICULAR, active: true, particular: true, version: 1 }] }));
  await page.route('**/api/v1/recent-reports', (route) => json(route, 200, { data: [] }));
  await page.route('**/api/v1/saved-filters', (route) => {
    if (route.request().method() !== 'POST') return json(route, 200, { data: saved });
    const { report, name, orientation, period, ...filters } = route.request().postDataJSON() as Record<string, unknown>;
    const filter = { id: '0193b4c2-0000-7000-8000-0000000000f1', report, name, orientation, period: period ?? null, filters, dropped: [] };
    saved.push(filter);

    return json(route, 201, { data: filter });
  });
  await page.route('**/api/v1/dashboard?*', (route) => json(route, 200, { data: DASHBOARD }));
  await page.route('**/api/v1/reports/**', (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace('/api/v1/reports/', '');
    const query = Object.fromEntries(url.searchParams);
    asked.push({ path, query });

    if (path === 'overdue') return json(route, 200, OVERDUE);
    if (path === 'patients-to-return') return json(route, 200, TO_RETURN);
    if (path === 'overdue/export' && query.format === 'csv') {
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', headers: { 'Content-Disposition': 'attachment; filename=inadimplentes-2026-12-09.csv' }, body: CSV });
    }
    if (path === 'overdue/export') return route.fulfill({ status: 200, contentType: 'application/pdf', body: '%PDF-1.4\n%%EOF\n' });

    return route.fulfill({ status: 404 });
  });

  return { asked };
}

async function generateOverdue(page: Page) {
  await page.goto('/relatorios');
  await page.getByRole('navigation', { name: 'Menu de relatórios' }).getByRole('button', { name: /^Inadimplentes/ }).click();
  await page.getByRole('button', { name: 'Gerar relatório' }).click();
  await expect(page.getByRole('heading', { name: '1 paciente com parcela vencida' })).toBeVisible();
}

test.describe('RN-REL-010: dashboard and reports', () => {
  test('RN-REL-020 and RN-REL-025: from the centre to the complete report in one generation, under the strict CSP', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const { asked } = await signedIn(page);

    await page.goto('/relatorios');
    await expect(page.getByText('Nenhum relatório gerado ainda')).toBeVisible();
    expect(asked).toEqual([]);

    await generateOverdue(page);
    await page.getByRole('link', { name: 'Ver parcelas de cada paciente no relatório completo' }).click();

    await expect(page).toHaveURL(/\/relatorios\/inadimplentes\?/);
    await expect(page.getByRole('heading', { level: 1, name: 'Inadimplentes' })).toBeVisible();
    // RN-REL-011: the CPF comes masked.
    await expect(page.getByRole('cell', { name: '***.982.247-**' })).toBeVisible();
    await page.getByRole('button', { name: 'Ver parcelas do plano #2026-014 de Mariana Lopes' }).click();
    await expect(page.getByRole('table', { name: 'Parcelas vencidas do plano #2026-014' }).getByRole('cell', { name: '10/10/2026' })).toBeVisible();

    expect(asked).toEqual([
      { path: 'overdue', query: { responsible: 'all' } },
      { path: 'overdue', query: { responsible: 'all', generation: GENERATION } },
    ]);
    expect(errors).toEqual([]);
  });

  test('RN-REL-010 and RN-REL-012: the CSV is downloaded as the server made it, and printing opens the PDF in another tab', async ({ page, context }) => {
    const errors = collectConsoleErrors(page);
    const { asked } = await signedIn(page);
    await generateOverdue(page);

    const downloading = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Baixar CSV' }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toBe('inadimplentes-2026-12-09.csv');
    expect(await readFile(await download.path(), 'utf8')).toBe(CSV);

    await page.getByRole('button', { name: 'Imprimir' }).click();
    const dialog = page.getByRole('dialog', { name: 'Imprimir relatório' });
    await dialog.getByRole('button', { name: 'Paisagem' }).click();
    const opening = context.waitForEvent('page');
    await dialog.getByRole('button', { name: 'Imprimir' }).click();
    await opening;

    await expect(dialog).toBeHidden();
    expect(asked.slice(1)).toEqual([
      { path: 'overdue/export', query: { responsible: 'all', format: 'csv' } },
      { path: 'overdue/export', query: { responsible: 'all', format: 'print', orientation: 'landscape' } },
    ]);
    expect(errors).toEqual([]);
  });

  test('RN-REL-026: a filter saved on the screen generates again with one click after coming back', async ({ page }) => {
    const { asked } = await signedIn(page);
    await page.goto('/relatorios');
    await page.getByRole('navigation', { name: 'Menu de relatórios' }).getByRole('button', { name: /^Pacientes para retorno/ }).click();
    await page.getByRole('combobox', { name: 'Último atendimento há pelo menos' }).selectOption('9 meses');
    await page.getByRole('button', { name: 'Salvar filtros' }).click();
    const dialog = page.getByRole('dialog', { name: 'Salvar filtros' });
    await dialog.getByLabel('Nome do filtro').fill('Chamar de volta');
    await dialog.getByRole('button', { name: 'Salvar' }).click();
    await expect(dialog).toBeHidden();

    await page.reload();
    await page.getByRole('button', { name: /^Chamar de volta/ }).click();

    await expect(page.getByRole('heading', { name: '1 paciente para chamar de volta' })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Joana Ribeiro' })).toBeVisible();
    expect(asked).toEqual([{ path: 'patients-to-return', query: { months: '9' } }]);
  });

  test('RN-REL-001 and RN-REL-022: "Ver lista" of the dashboard opens the patients to return already generated', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const { asked } = await signedIn(page);

    await page.goto('/painel');
    await expect(page.getByRole('heading', { level: 1, name: 'Painel' })).toBeVisible();
    await page.getByRole('link', { name: 'Ver lista de pacientes para retorno' }).click();

    await expect(page.getByRole('heading', { name: '1 paciente para chamar de volta' })).toBeVisible();
    expect(asked).toEqual([{ path: 'patients-to-return', query: { months: '6' } }]);
    expect(errors).toEqual([]);
  });

  test('RN-REL-002: without the keys, a collaborator who types the address gets no report', async ({ page }) => {
    const { asked } = await signedIn(page, []);

    await page.goto('/relatorios');
    await expect(page.getByText('Seu usuário não tem permissão para ver relatórios.')).toBeVisible();
    await page.goto('/relatorios/inadimplentes?responsavel=all');
    await expect(page.getByText('Seu usuário não tem permissão para ver este relatório.')).toBeVisible();

    expect(asked).toEqual([]);
  });
});
