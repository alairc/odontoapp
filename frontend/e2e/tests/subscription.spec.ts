import { expect, test, type Page, type Route } from '@playwright/test';
import { collectConsoleErrors } from './csp';

/* The subscription on the application (RN-ASS-042, RN-ASS-060 to RN-ASS-065), with the API simulated and fictitious data. */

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
const JULIANA = { ...MARIA, id: '0193b4c2-0000-7000-8000-000000000003', name: 'Juliana Prado', email: 'juliana.prado@exemplo.com', kind: 'collaborator', titular: false, agenda_color: null, cro: null };
const ACTIVE = { status: 'active', trial: null, overdue: null, sees_invoices: true, payment_instructions: null, support_email: 'suporte@odontoapp.example' };
const GRACE = { ...ACTIVE, overdue: { due_on: '2027-05-06', days_overdue: 1, regularize_by: '2027-05-16' }, payment_instructions: 'Pix: financeiro@odontoapp.example' };
const DELINQUENT = { ...GRACE, status: 'delinquent', overdue: { ...GRACE.overdue, days_overdue: 11 } };
const INVOICE = {
  invoice_id: '0193b4c2-0000-7000-8000-0000000000f1',
  number: 42,
  plan_name: 'Essencial',
  period_starts_on: '2027-05-01',
  period_ends_on: '2027-05-31',
  amount_cents: 19990,
  issued_on: '2027-05-01',
  due_on: '2027-05-06',
  state: 'delinquent',
  days_overdue: 11,
  paid_on: null,
  fiscal_note: null,
};

const json = (route: Route, status: number, body: unknown, contentType = 'application/json') => route.fulfill({ status, contentType, body: JSON.stringify(body) });

/** The API of one account; `current` changes its situation in the middle of the test, as the server would. */
async function account(page: Page, user: typeof MARIA | typeof JULIANA, current: { status: object }) {
  await page.route('**/api/v1/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v1', '');
    const open: Record<string, unknown> = {
      '/me': user,
      '/me/permissions': ['patients.manage'],
      '/subscription/status': current.status,
      '/subscription/invoices': [INVOICE],
    };
    if (path in open) return json(route, 200, { data: open[path], meta: { time_zone: 'America/Sao_Paulo' } });
    if ('status' in current.status && current.status.status === 'delinquent') {
      return json(route, 402, { type: 'about:blank', title: 'Acesso bloqueado.', status: 402, code: 'ACCOUNT_DELINQUENT', correlation_id: null }, 'application/problem+json');
    }

    return json(route, 200, { data: [], meta: { page: 1, per_page: 25, total: 0 } });
  });
}

test.describe('RN-ASS-060: the subscription on the application', () => {
  test('RN-ASS-060: in the grace, every screen warns until when to pay and the clinic still works', async ({ page }) => {
    await account(page, MARIA, { status: GRACE });

    await page.goto('/pacientes');

    await expect(page.getByRole('note', { name: 'Fatura vencida' })).toContainText('Fatura vencida em 06/05/2027; regularize até 16/05/2027 para evitar o bloqueio.');
    await expect(page.getByRole('heading', { level: 1, name: 'Pacientes' })).toBeVisible();
  });

  test('RN-ASS-062 and RN-ASS-065: blocked, any address shows the invoices and how to pay; paid, coming back to the tab opens the application', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    const current = { status: DELINQUENT as object };
    await account(page, MARIA, current);

    await page.goto('/minha-conta');
    await expect(page).toHaveURL(/\/conta-bloqueada$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Acesso bloqueado por pendência financeira' })).toBeVisible();
    await expect(page.getByRole('list', { name: 'Faturas em aberto' })).toContainText('Fatura nº 42');
    await expect(page.getByText('Pix: financeiro@odontoapp.example')).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Menu principal' })).toHaveCount(0);
    // A 402 of the simulated API may be logged by the browser; the CSP and the scripts may not fail.
    expect(errors.filter((text) => !text.includes('402'))).toEqual([]);

    current.status = ACTIVE;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange', { bubbles: true })));
    await expect(page.getByRole('navigation', { name: 'Menu principal' })).toBeVisible();
    await expect(page).not.toHaveURL(/conta-bloqueada/);
  });

  test('RN-ASS-063: whoever does not see the invoices is told to look for the titular', async ({ page }) => {
    await account(page, JULIANA, { status: { ...DELINQUENT, overdue: null, sees_invoices: false, payment_instructions: null } });

    await page.goto('/agenda');

    await expect(page.getByRole('heading', { name: 'Fale com o titular da conta' })).toBeVisible();
    await expect(page.getByText('Fatura nº 42')).toHaveCount(0);
    await expect(page.getByText('financeiro@odontoapp.example')).toHaveCount(0);
  });
});
