import type { OverdueLine, OverdueReport, RecentReport, ReportFilters, SavedFilter } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { MARIA_PRO, RAFAEL } from './patientFixtures';

const TABLES = [
  { id: 't-part', name: 'Particular', active: true, particular: true, version: 1 },
  { id: 't-bem', name: 'Convênio Bem-Estar', active: true, particular: false, version: 1 },
];
const line = (id: string, patient: string, cents: number, patientCents = cents): OverdueLine => ({
  patient: { id: `p-${patient}`, name: patient, masked_cpf: '***.456.789-**', mobile: '11987654321', overdue_cents: patientCents },
  plan: { id, number: `2026-0${id}` },
  responsible: { id: MARIA_PRO.user_id, name: 'Dra. Maria Teles' },
  price_table: { id: 't-part', name: 'Particular' },
  overdue_cents: cents,
  days_overdue: 60,
  installments: [{ number: 3, due_date: '2026-10-10', days_overdue: 60, balance_cents: cents, payment_method: 'pix' }],
});
const meta = (page = 1, pages = 1, rows = 3) => ({ page, per_page: 50, pages, rows, generation_id: 'g-1' });
const OVERDUE: OverdueReport = {
  data: [line('09', 'Carlos Eduardo Nunes', 60000, 75000), line('10', 'Carlos Eduardo Nunes', 15000, 75000), line('14', 'Mariana Lopes', 41152)],
  totals: { cents: 116152, installments: 4, plans: 3, patients: 2 },
  responsible_id: null,
  meta: meta(),
};
const RETURN = { data: [{ patient: { id: 'p1', name: 'Joana Ribeiro' }, mobile: '11973210098', professional: { id: 'u9', name: null }, last_attended_on: '2026-05-18' }], totals: { patients: 1 }, meta: meta(1, 1, 1) };
const SAVED: SavedFilter = { id: 's1', report: 'payments', name: 'Pix do mês', orientation: 'landscape', period: 'current_month', filters: { responsible: 'all', payment_method: 'pix', from: '2026-12-01', to: '2026-12-31' }, dropped: [] };
const RECENT: RecentReport = { report: 'overdue', format: 'csv', rows: 3, generated_at: '2026-12-09T13:50:00.000Z', filters: { from: '2026-11-01', to: '2026-11-30' }, dropped: ['responsible'] };
const PAYMENTS = {
  data: [
    { id: 'y1', paid_on: '2026-12-05', patient: { id: 'p1', name: 'Mariana Lopes', removed: false }, plan: { id: '14', number: '2026-014' }, installment_number: 1, payment_method: 'pix', responsible: { id: 'u1', name: 'Dra. Maria Teles' }, amount_cents: 41152 },
    { id: 'y2', paid_on: '2026-12-06', patient: { id: 'p2', name: null, removed: true }, plan: { id: '15', number: '2026-015' }, installment_number: 2, payment_method: 'cash', responsible: { id: 'u1', name: 'Dra. Maria Teles' }, amount_cents: 1000 },
  ],
  totals: { payments: 2, cents: 42152, refunded_cents: 500 },
  by_method: [{ payment_method: 'pix', payments: 1, cents: 41152 }],
  by_responsible: [{ responsible: { id: 'u1', name: 'Dra. Maria Teles' }, payments: 2, cents: 42152 }],
  responsible_id: null,
  meta: meta(1, 1, 2),
};

type Handlers = Parameters<typeof fakeApi>[0];
const ALL = ['reports.view', 'reports.financial', 'plans.view'];

function renderReports({ user = JULIANA, keys = ALL, at = '/relatorios', saved = [SAVED], recent = [RECENT], ...handlers }: { user?: typeof MARIA; keys?: string[]; at?: string; saved?: SavedFilter[]; recent?: RecentReport[] } & { handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: TABLES }),
    'GET /saved-filters': () => Response.json({ data: saved }),
    'GET /recent-reports': () => Response.json({ data: recent }),
    'GET /reports/overdue': () => Response.json(OVERDUE),
    'GET /reports/payments': () => Response.json(PAYMENTS),
    'GET /reports/patients-to-return': () => Response.json(RETURN),
    'GET /reports/attended-patients': () => Response.json({ data: [], totals: { lines: 0, patients: 0, appointments: 0 }, meta: meta(1, 0, 0) }),
    ...handlers.handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [at] })} api={fake.api} />);
  const asked = (path: string): ReportFilters[] => fake.requests.filter((request) => new URL(request.url).pathname.endsWith(path)).map((request) => Object.fromEntries(new URL(request.url).searchParams));

  return { ...fake, asked };
}

const menu = async () => within(await screen.findByRole('navigation', { name: 'Menu de relatórios' }));
const choose = async (name: RegExp) => userEvent.click((await menu()).getByRole('button', { name }));
const generate = () => userEvent.click(screen.getByRole('button', { name: 'Gerar relatório' }));
const optionsOf = (name: string) => within(screen.getByRole('combobox', { name })).getAllByRole('option').map((option) => option.textContent);

afterEach(() => vi.restoreAllMocks());

describe('the centre of reports', () => {
  it('RN-REL-010: nothing is generated until asked; then the result, its filters and its numbers', async () => {
    const { asked } = renderReports();
    await choose(/^Inadimplentes/);
    expect(screen.getByText('Nenhum relatório gerado ainda')).toBeInTheDocument();
    expect(asked('/reports/overdue')).toEqual([]);

    await generate();

    expect(await screen.findByRole('heading', { name: '2 pacientes com parcela vencida' })).toBeInTheDocument();
    expect(asked('/reports/overdue')).toEqual([{ responsible: 'all' }]);
    expect(within(screen.getByRole('list', { name: 'Filtros usados' })).getAllByRole('listitem').map((item) => item.textContent)).toEqual(['Vencimento: Qualquer data', 'Responsável: Clínica inteira', 'Tabela: Todas']);
    expect(screen.getByText('R$ 1.161,52')).toBeInTheDocument();
    const rows = within(screen.getByRole('table', { name: 'Inadimplentes' })).getAllByRole('row');
    expect(within(rows[1]!).getAllByRole('cell').map((cell) => cell.textContent)).toEqual(['Carlos Eduardo Nunes', '(11) 98765-4321', 'Particular', 'Dra. Maria Teles', '#2026-009', 'R$ 600,00']);
    expect(screen.getByRole('link', { name: 'Ver parcelas de cada paciente no relatório completo' })).toHaveAttribute('href', '/relatorios/inadimplentes?responsavel=all&geracao=g-1');
  });

  it('RN-REL-024: payments bring the sums, and a removed patient without the name', async () => {
    renderReports();
    await choose(/^Recebimentos/);
    await generate();

    expect(await screen.findByRole('heading', { name: '2 pagamentos no período' })).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Por forma' })).getByText('R$ 411,52 (1 pagamento)')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Por responsável' })).getByText('R$ 421,52 (2 pagamentos)')).toBeInTheDocument();
    expect(screen.getByText('Paciente removido')).toBeInTheDocument();
    expect(screen.getByText('R$ 5,00')).toBeInTheDocument();
    expect(screen.getByText(/O devolvido não é descontado/)).toBeInTheDocument();
  });

  it('RN-REL-025: turning pages sends the generation back; generating again does not', async () => {
    const { asked } = renderReports({
      handlers: { 'GET /reports/overdue': (request) => Response.json({ ...OVERDUE, meta: meta(Number(new URL(request.url).searchParams.get('page') ?? 1), 2, 60) }) },
    });
    await choose(/^Inadimplentes/);
    await generate();
    expect(await screen.findByText('Página 1 de 2')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Próxima' }));
    expect(await screen.findByText('Página 2 de 2')).toBeInTheDocument();
    await generate();
    expect(await screen.findByText('Página 1 de 2')).toBeInTheDocument();

    expect(asked('/reports/overdue')).toEqual([{ responsible: 'all' }, { responsible: 'all', page: '2', generation: 'g-1' }, { responsible: 'all' }]);
  });

  it('RN-REL-003: a professional without the key has only their own financial numbers', async () => {
    const { asked } = renderReports({ user: MARIA, keys: [] });
    const items = (await menu()).getAllByRole('button').map((button) => button.textContent);
    expect(items).toHaveLength(2);
    expect(screen.getByRole('link', { name: 'Relatórios' })).toBeInTheDocument();
    expect(optionsOf('Responsável')).toEqual(['Só os meus']);
    expect(screen.getByRole('combobox', { name: 'Responsável' })).toBeDisabled();

    await generate();
    await screen.findByRole('heading', { name: '2 pacientes com parcela vencida' });
    expect(asked('/reports/overdue')).toEqual([{ responsible: MARIA.id }]);
  });

  it('RN-REL-003: with the key a professional starts on their own and may see the clinic', async () => {
    renderReports({ user: MARIA });
    await choose(/^Inadimplentes/);

    expect(screen.getByRole('combobox', { name: 'Responsável' })).toHaveValue(MARIA.id);
    expect(optionsOf('Responsável').slice(0, 2)).toEqual(['Só os meus', 'Clínica inteira']);
    expect(screen.getByRole('combobox', { name: 'Responsável' })).toBeEnabled();
  });

  it('RN-REL-002: without any key a collaborator has no reports, nor the item of the menu', async () => {
    renderReports({ keys: [] });

    expect(await screen.findByText(/não tem permissão para ver relatórios/)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Relatórios' })).not.toBeInTheDocument();
  });

  it('RN-REL-002: the saved and recent reports without permission are not offered', async () => {
    renderReports({ keys: ['reports.view'] });

    expect(await screen.findByText(/Nenhum ainda/)).toBeInTheDocument();
    expect(await screen.findByText('Nenhum nos últimos 30 dias.')).toBeInTheDocument();
  });

  it('RN-REL-021: birthdays look ahead by month, and Particular is no table', async () => {
    renderReports();
    await choose(/^Aniversariantes/);

    expect(optionsOf('Aniversário')).toHaveLength(3 + 11 + 1);
    expect(optionsOf('Convênio')).toEqual(['Particular e convênios', 'Particular', 'Convênio Bem-Estar']);
  });

  it('RN-REL-023: a refused period shows in its fields', async () => {
    renderReports({
      handlers: { 'GET /reports/attended-patients': () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'to', code: 'PERIOD_TOO_LONG', message: 'O período pode ter no máximo 12 meses.' }]) },
    });
    await menu();
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Atendimento' }), 'Escolher datas');
    await generate();

    await waitFor(() => expect(screen.getByLabelText('Até')).toHaveAccessibleDescription('O período pode ter no máximo 12 meses.'));
  });

  it('RN-REL-010: an empty result says so, and "Limpar" starts over', async () => {
    renderReports();
    await menu();
    await generate();
    expect(await screen.findByText('Nenhum paciente atendido com esses filtros.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Limpar' }));
    expect(screen.getByText('Nenhum relatório gerado ainda')).toBeInTheDocument();
  });

  it('RN-REL-010: downloads the CSV and the PDF, and prints in the chosen orientation', async () => {
    const file = () => new Response('x', { headers: { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename=inadimplentes-2026-12-09.csv' } });
    const tab = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window);
    URL.createObjectURL = vi.fn(() => 'blob:arquivo');
    URL.revokeObjectURL = vi.fn();
    const names: string[] = [];
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      names.push(this.download);
    });
    const { asked } = renderReports({ handlers: { 'GET /reports/overdue/export': file } });
    await choose(/^Inadimplentes/);
    await generate();

    await userEvent.click(await screen.findByRole('button', { name: 'Baixar CSV' }));
    await waitFor(() => expect(names).toEqual(['inadimplentes-2026-12-09.csv']));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Imprimir' })).toBeEnabled());
    await userEvent.click(screen.getByRole('button', { name: 'Imprimir' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Imprimir relatório' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Paisagem' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Imprimir' }));

    await waitFor(() => expect(tab.location.href).toBe('blob:arquivo'));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    await userEvent.click(screen.getByRole('button', { name: 'Baixar PDF' }));
    await waitFor(() => expect(names).toHaveLength(2));
    expect(asked('/reports/overdue/export')).toEqual([
      { responsible: 'all', format: 'csv' },
      { responsible: 'all', format: 'print', orientation: 'landscape' },
      { responsible: 'all', format: 'pdf', orientation: 'landscape' },
    ]);
  });

  it('RN-REL-010: a report too large for the file says what to do', async () => {
    renderReports({ handlers: { 'GET /reports/overdue/export': () => problem(422, 'REPORT_TOO_LARGE', 'O relatório tem 1.200 linhas, e o PDF vai até 1.000. Filtre mais ou baixe em CSV.') } });
    await choose(/^Inadimplentes/);
    await generate();
    await userEvent.click(await screen.findByRole('button', { name: 'Baixar PDF' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Filtre mais ou baixe em CSV.');
  });

  it('RN-REL-026: one click opens a saved filter and generates it', async () => {
    const { asked } = renderReports();
    await userEvent.click(await screen.findByRole('button', { name: /^Pix do mês/ }));

    expect(await screen.findByRole('heading', { name: '2 pagamentos no período' })).toBeInTheDocument();
    expect(screen.getByRole('combobox', { name: 'Pagamento' })).toHaveValue('current_month');
    expect(screen.getByRole('combobox', { name: 'Forma de pagamento' })).toHaveValue('pix');
    expect(asked('/reports/payments')[0]).toMatchObject({ responsible: 'all', payment_method: 'pix' });
  });

  it('RN-REL-026: a recent report opens without the criterion that is gone, and says so', async () => {
    const { asked } = renderReports();
    await userEvent.click(await screen.findByRole('button', { name: /^Inadimplentes · Novembro de 2026/ }));

    expect(await screen.findByText(/o profissional não atende mais/)).toBeInTheDocument();
    expect(asked('/reports/overdue')).toEqual([{ responsible: 'all', from: '2026-11-01', to: '2026-11-30' }]);
  });

  it('RN-REL-026: saves the filters on the screen, and shows what the server refuses', async () => {
    let taken = true;
    const { requests } = renderReports({
      handlers: {
        'POST /saved-filters': () => (taken ? problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'name', code: 'SAVED_FILTER_DUPLICATED', message: 'Você já tem um filtro com este nome neste relatório.' }]) : Response.json({ data: SAVED }, { status: 201 })),
      },
    });
    await choose(/^Pacientes para retorno/);
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Último atendimento há pelo menos' }), '9 meses');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar filtros' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Salvar filtros' }));
    await userEvent.type(dialog.getByLabelText('Nome do filtro'), 'Chamar de volta');
    await userEvent.click(dialog.getByRole('button', { name: 'Salvar' }));
    expect(await dialog.findByText('Você já tem um filtro com este nome neste relatório.')).toBeInTheDocument();

    taken = false;
    await userEvent.click(dialog.getByRole('button', { name: 'Salvar' }));
    expect(await screen.findByText(/^Filtros salvos\./)).toBeInTheDocument();
    const posts = requests.filter((request) => request.method === 'POST');
    expect(await bodyOf(posts[1])).toEqual({ report: 'patients_to_return', name: 'Chamar de volta', orientation: 'portrait', months: 9 });
  });

  it('RN-REL-026: renaming keeps the filters, and they may take the ones of the screen', async () => {
    const { requests } = renderReports({ handlers: { 'PUT /saved-filters/s1': () => Response.json({ data: SAVED }) } });
    await choose(/^Recebimentos/);
    const edit = async (replace: boolean) => {
      await userEvent.click(await screen.findByRole('button', { name: 'Alterar filtro Pix do mês' }));
      const dialog = within(screen.getByRole('dialog', { name: 'Alterar filtro salvo' }));
      await userEvent.clear(dialog.getByLabelText('Nome do filtro'));
      await userEvent.type(dialog.getByLabelText('Nome do filtro'), 'PIX');
      if (replace) await userEvent.click(dialog.getByRole('checkbox'));
      await userEvent.click(dialog.getByRole('button', { name: 'Salvar' }));
      await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    };
    await edit(false);
    await edit(true);

    const puts = requests.filter((request) => request.method === 'PUT');
    const kept = { report: 'payments', name: 'PIX', orientation: 'landscape', responsible: 'all', period: 'current_month' };
    expect(await bodyOf(puts[0])).toEqual({ ...kept, payment_method: 'pix' });
    expect(await bodyOf(puts[1])).toEqual(kept);
  });

  it('RN-REL-026: removes a saved filter after confirming', async () => {
    const { requests } = renderReports({ handlers: { 'DELETE /saved-filters/s1': () => new Response(null, { status: 204 }) } });
    await userEvent.click(await screen.findByRole('button', { name: 'Alterar filtro Pix do mês' }));
    await userEvent.click(screen.getByRole('button', { name: 'Excluir este filtro' }));
    expect(requests.some((request) => request.method === 'DELETE')).toBe(false);

    await userEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Excluir' }));
    expect(await screen.findByText('Filtro excluído.')).toBeInTheDocument();
  });

  it('RN-REL-022: the link of the dashboard opens the list to return at once', async () => {
    const { asked } = renderReports({ at: `/relatorios?relatorio=retorno&profissional=${RAFAEL.user_id}` });

    expect(await screen.findByRole('heading', { name: '1 paciente para chamar de volta' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'Profissional que não atende mais' })).toBeInTheDocument();
    expect(asked('/reports/patients-to-return')).toEqual([{ professional_id: RAFAEL.user_id, months: '6' }]);
  });
});

describe('the complete report of who owes', () => {
  it('RN-REL-020 and RN-REL-011: the masked CPF, the installments, the subtotal and the total', async () => {
    const { asked } = renderReports({ at: '/relatorios/inadimplentes?responsavel=all&de=2026-09-01&geracao=g-1' });
    const table = within(await screen.findByRole('table', { name: 'Inadimplentes' }));

    expect(asked('/reports/overdue')).toEqual([{ responsible: 'all', from: '2026-09-01', generation: 'g-1' }]);
    expect(table.getAllByText('***.456.789-**')).toHaveLength(3);
    const text = table.getAllByRole('row').map((row) => row.textContent);
    expect(text.filter((row) => row?.startsWith('Total'))).toEqual(['Total de Carlos Eduardo Nunes, somando todos os planosR$ 750,00', 'Total do relatórioR$ 1.161,52']);

    await userEvent.click(table.getByRole('button', { name: 'Ver parcelas do plano #2026-014 de Mariana Lopes' }));
    const detail = within(screen.getByRole('table', { name: 'Parcelas vencidas do plano #2026-014' }));
    expect(detail.getAllByRole('cell').map((cell) => cell.textContent)).toEqual(['3', '10/10/2026', '60', 'PIX', 'R$ 411,52']);
    await userEvent.click(table.getByRole('button', { name: 'Ocultar parcelas do plano #2026-014 de Mariana Lopes' }));
    expect(screen.queryByRole('table', { name: /^Parcelas vencidas/ })).not.toBeInTheDocument();
  });

  it('RN-REL-025: opened without filters, it waits to be asked', async () => {
    const { asked } = renderReports({ at: '/relatorios/inadimplentes' });
    expect(await screen.findByText('Nenhum relatório gerado ainda')).toBeInTheDocument();
    expect(asked('/reports/overdue')).toEqual([]);

    await generate();
    expect(await screen.findByRole('table', { name: 'Inadimplentes' })).toBeInTheDocument();
  });

  it('RN-REL-003: a collaborator without the key does not open it', async () => {
    renderReports({ keys: ['reports.view'], at: '/relatorios/inadimplentes' });

    expect(await screen.findByText(/não tem permissão para ver este relatório/)).toBeInTheDocument();
  });
});
