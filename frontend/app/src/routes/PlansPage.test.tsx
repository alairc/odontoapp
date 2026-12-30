import type { PlanAccountPage, PlanAccountSummary } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { MARIA_PRO, MARIANA, RAFAEL } from './patientFixtures';
import { ANTIGA, BEM_ESTAR, PARTICULAR } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const LATE: PlanAccountSummary = {
  plan_id: 'pl-014',
  number: '2026-014',
  patient: { id: MARIANA.patient_id, name: 'Mariana Lopes' },
  responsible: { id: MARIA.id, name: 'Dra. Maria Teles' },
  price_table: { id: PARTICULAR.id, name: 'Particular' },
  approved_on: '2026-11-01',
  total_cents: 123456,
  paid_cents: 41152,
  open_cents: 82304,
  overdue_cents: 41152,
  overdue_installments: 1,
  due_cents: null,
  received_cents: null,
  settled: false,
  settled_on: null,
  overdue: true,
  next_due_date: '2026-12-01',
  installments_count: 3,
  paid_installments: 1,
};
const ON_TIME: PlanAccountSummary = {
  ...LATE,
  plan_id: 'pl-019',
  number: '2026-019',
  patient: { id: 'pa-rui', name: 'Rui Takahashi' },
  responsible: { id: 'u-antigo', name: null },
  total_cents: 90000,
  paid_cents: 30000,
  open_cents: 60000,
  overdue_cents: 0,
  overdue_installments: 0,
  overdue: false,
  next_due_date: '2026-12-20',
};
const SETTLED: PlanAccountSummary = {
  ...ON_TIME,
  plan_id: 'pl-003',
  number: '2026-003',
  patient: { id: 'pa-joao', name: 'João Pedro Almeida' },
  total_cents: 35000,
  paid_cents: 35000,
  open_cents: 0,
  settled: true,
  settled_on: '2026-08-12',
  next_due_date: null,
  installments_count: 1,
  paid_installments: 1,
};
const ALL = [LATE, ON_TIME, SETTLED];

/** Answers as the server: the counts ignore the situation, the totals follow it (T-288). */
function answer(request: Request, pages?: number): PlanAccountPage {
  const query = new URL(request.url).searchParams;
  const status = query.get('status');
  const paid = query.get('period') === 'paid';
  const due = query.get('period') === 'due';
  const passes = ALL.filter((account) => status === null || (status === 'open' ? !account.settled : status === 'overdue' ? account.overdue : account.settled));
  const sum = (field: 'total_cents' | 'paid_cents' | 'open_cents' | 'overdue_cents') => passes.reduce((total, account) => total + account[field], 0);

  return {
    data: passes.map((account) => ({ ...account, due_cents: due ? 20000 : null, received_cents: paid ? 15000 : null })),
    counts: { all: 3, open: 2, settled: 1, overdue: 1 },
    totals: { count: passes.length, total_cents: sum('total_cents'), paid_cents: sum('paid_cents'), open_cents: sum('open_cents'), overdue_cents: sum('overdue_cents'), due_cents: due ? 20000 * passes.length : null, received_cents: paid ? 15000 * passes.length : null },
    meta: { page: Number(query.get('page') ?? '1'), per_page: 25, pages: pages ?? 1 },
  };
}

function renderPlans({ path = '/planos', keys = ['plans.view', 'payments.manage'], user = MARIA, handlers = {} }: { path?: string; keys?: string[]; user?: typeof MARIA; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR, ANTIGA] }),
    'GET /patients/autocomplete': () => Response.json({ data: [MARIANA] }),
    'GET /plan-accounts': (request) => Response.json(answer(request)),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [path] })} api={fake.api} />);
  const queries = () => fake.requests.filter((request) => new URL(request.url).pathname.endsWith('/plan-accounts')).map((request) => Object.fromEntries(new URL(request.url).searchParams));

  return { ...fake, queries };
}

const row = async (number: string) => within(await screen.findByRole('listitem', { name: new RegExp(`^Plano #${number}`) }));
const card = (name: string) => within(screen.getByRole('group', { name: 'Situação' })).getByRole('button', { name: new RegExp(`^${name}`) });

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(new Date('2026-12-09T15:00:00Z'));
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-FIN-023: list of plans and accounts to receive', () => {
  it('RN-FIN-023: opens on the open plans, with the cards, each plan and the total', async () => {
    const { queries } = renderPlans();

    const late = await row('2026-014');
    expect(screen.getByRole('heading', { level: 1, name: 'Planos e contas a receber' })).toBeInTheDocument();
    expect(late.getByText('Mariana Lopes')).toBeInTheDocument();
    expect(late.getByText('Pago R$ 411,52 de R$ 1.234,56')).toBeInTheDocument();
    expect(late.getByText('R$ 823,04')).toBeInTheDocument();
    expect(late.getByText('1 em atraso')).toBeInTheDocument();
    expect(late.getByText('Atrasada desde 01/12/2026')).toBeInTheDocument();
    const onTime = await row('2026-019');
    expect(onTime.getByText('Próx. vencimento 20/12/2026')).toBeInTheDocument();
    expect(onTime.getByText(/Profissional que não atende mais/)).toBeInTheDocument();
    expect(screen.queryByRole('listitem', { name: /2026-003/ })).not.toBeInTheDocument();

    await waitFor(() => expect(card('Em aberto')).toHaveTextContent('R$ 1.423,042 planos com parcelas a receber'));
    expect(card('Em aberto')).toHaveAttribute('aria-pressed', 'true');
    expect(card('Em atraso')).toHaveTextContent('R$ 411,521 plano com parcela vencida');
    expect(card('Quitados')).toHaveTextContent('1 plano');
    expect(card('Todos')).toHaveTextContent('3 planos');
    expect(screen.getByText('2 planos · falta pagar')).toBeInTheDocument();
    expect(queries()).toEqual(expect.arrayContaining([{}, { status: 'open' }]));
    expect(screen.queryByText('Novo plano')).not.toBeInTheDocument();
  });

  it('RN-REL-001: the link of the dashboard opens on the overdue plans of the responsible', async () => {
    const { queries } = renderPlans({ path: `/planos?situacao=em-atraso&responsavel=${RAFAEL.user_id}` });

    expect(await screen.findByText('1 plano · vencido')).toBeInTheDocument();
    expect(card('Em atraso')).toHaveAttribute('aria-pressed', 'true');
    expect(await screen.findByText('Dentista: Dr. Rafael Couto')).toBeInTheDocument();
    expect(queries()).toEqual(expect.arrayContaining([{ status: 'overdue', responsible_id: RAFAEL.user_id }]));

    await userEvent.click(card('Em aberto'));
    expect(await screen.findByText('2 planos · falta pagar')).toBeInTheDocument();
  });

  it('RN-FIN-023: an unknown value in the address opens the list as always', async () => {
    const { queries } = renderPlans({ path: '/planos?situacao=qualquer&responsavel=' });

    await row('2026-014');
    expect(card('Em aberto')).toHaveAttribute('aria-pressed', 'true');
    expect(queries()).toEqual(expect.arrayContaining([{}, { status: 'open' }]));
  });

  it('RN-FIN-020: the cards filter by situation and change the value and the total', async () => {
    renderPlans();
    await row('2026-014');

    await userEvent.click(card('Em atraso'));
    expect(await screen.findByText('1 plano · vencido')).toBeInTheDocument();
    expect((await row('2026-014')).getByText('Vencido')).toBeInTheDocument();

    await userEvent.click(card('Quitados'));
    expect(await screen.findByText('1 plano · recebido')).toBeInTheDocument();
    const settled = await row('2026-003');
    expect(settled.getByText('Quitado em 12/08/2026')).toBeInTheDocument();
    expect(settled.getByRole('link', { name: 'Abrir plano #2026-003' })).toBeInTheDocument();

    await userEvent.click(card('Todos'));
    expect(await screen.findByText('3 planos · valor total')).toBeInTheDocument();
  });

  it('RN-FIN-010: "Receber" opens the plan, and without payments.manage it is "Abrir"', async () => {
    renderPlans();
    await waitFor(async () => expect((await row('2026-014')).getByRole('link', { name: 'Receber plano #2026-014' })).toHaveAttribute('href', `/pacientes/${MARIANA.patient_id}/planos/pl-014`));
  });

  it('RN-FIN-010: without payments.manage the action is "Abrir"', async () => {
    renderPlans({ user: JULIANA, keys: ['plans.view'] });
    expect((await row('2026-014')).getByRole('link', { name: 'Abrir plano #2026-014' })).toBeInTheDocument();
  });

  it('RN-FIN-023: every filter goes together, shows as a tag, and comes off alone or all at once', async () => {
    const { queries } = renderPlans();
    await row('2026-014');

    await userEvent.type(screen.getByRole('searchbox', { name: 'Buscar paciente ou procedimento' }), 'resina');
    await userEvent.type(screen.getByRole('combobox', { name: 'Paciente' }), 'mari');
    await userEvent.click(await screen.findByRole('option', { name: /Mariana Lopes/ }));
    await userEvent.type(screen.getByRole('textbox', { name: 'Nº do plano' }), '#2026-014');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Dentista responsável' }), 'Dra. Maria Teles');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Tabela' }), 'Particular');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Período' }), 'Novembro de 2026');

    await waitFor(() =>
      expect(queries()).toContainEqual({
        status: 'open',
        q: 'resina',
        patient_id: MARIANA.patient_id,
        number: '2026-014',
        responsible_id: MARIA.id,
        price_table_id: PARTICULAR.id,
        period: 'due',
        from: '2026-11-01',
        to: '2026-11-30',
      }),
    );
    const tags = within(screen.getByRole('list', { name: 'Filtros aplicados' }));
    expect(tags.getAllByRole('listitem').map((tag) => tag.textContent)).toEqual([
      'Busca: resina',
      'Paciente: Mariana Lopes',
      'Plano: #2026-014',
      'Dentista: Dra. Maria Teles',
      'Tabela: Particular',
      'Vencimento: Novembro de 2026',
    ]);

    await userEvent.click(tags.getByRole('button', { name: 'Remover filtro Paciente: Mariana Lopes' }));
    expect(screen.getByRole('combobox', { name: 'Paciente' })).toHaveValue('');
    await userEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(screen.queryByRole('list', { name: 'Filtros aplicados' })).not.toBeInTheDocument();
    expect(screen.getByRole('searchbox', { name: 'Buscar paciente ou procedimento' })).toHaveValue('');
  });

  it('D-052: with a period of payments, the value and the total are what was received in it', async () => {
    renderPlans();
    await row('2026-014');

    await userEvent.click(screen.getByRole('button', { name: 'Pagamento' }));
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Período' }), 'Novembro de 2026');

    expect(await screen.findByText('2 planos · recebido · Novembro de 2026')).toBeInTheDocument();
    expect(screen.getByText('R$ 300,00')).toBeInTheDocument();
    expect((await row('2026-014')).getByText('Recebido no período')).toBeInTheDocument();
  });

  it('RN-FIN-023: with a period of due dates, the value and the total are what is still to pay in it', async () => {
    renderPlans();
    await row('2026-014');

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Período' }), 'Novembro de 2026');

    expect(await screen.findByText('2 planos · vence · Novembro de 2026')).toBeInTheDocument();
    expect(screen.getByText('R$ 400,00')).toBeInTheDocument();
    const late = await row('2026-014');
    expect(late.getByText('Vence no período')).toBeInTheDocument();
    expect(late.getByText('R$ 200,00')).toBeInTheDocument();

    await userEvent.click(card('Em atraso'));
    expect(await screen.findByText('1 plano · vence · Novembro de 2026')).toBeInTheDocument();
  });

  it('RN-FIN-021: a settled plan without payments has no day to show', async () => {
    renderPlans({ handlers: { 'GET /plan-accounts': (request) => Response.json({ ...answer(request), data: [{ ...SETTLED, settled_on: null }] }) } });

    expect((await row('2026-003')).getByText('Tudo pago')).toBeInTheDocument();
  });

  it('RN-FIN-023: a custom period refused by the server shows the message on its field', async () => {
    const { queries } = renderPlans({
      handlers: {
        'GET /plan-accounts': (request) => {
          const query = new URL(request.url).searchParams;

          return (query.get('from') ?? '') > (query.get('to') ?? '9')
            ? problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'to', code: 'PERIOD_INVALID', message: 'O início do período vem antes do fim.' }])
            : Response.json(answer(request));
        },
      },
    });
    await row('2026-014');

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Período' }), 'Personalizado');
    await userEvent.type(screen.getByLabelText('De'), '2026-11-30');
    await waitFor(() => expect(queries()).toContainEqual({ status: 'open', period: 'due', from: '2026-11-30' }));
    await userEvent.type(screen.getByLabelText('Até'), '2026-11-01');

    await waitFor(() => expect(screen.getByLabelText('Até')).toHaveAccessibleDescription('O início do período vem antes do fim.'));
    expect(screen.getByRole('alert')).toBeInTheDocument();
  });

  it('RN-GER-007: 25 a page; changing a filter goes back to the first', async () => {
    const { queries } = renderPlans({ handlers: { 'GET /plan-accounts': (request) => Response.json(answer(request, 3)) } });

    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Anterior' })).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: 'Próxima' }));
    expect(await screen.findByText('Página 2 de 3')).toBeInTheDocument();
    expect(queries()).toContainEqual({ status: 'open', page: '2' });

    await userEvent.click(card('Todos'));
    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument();
  });

  it('RN-FIN-023: says when nothing passes the filters', async () => {
    const empty: PlanAccountPage = { data: [], counts: { all: 0, open: 0, settled: 0, overdue: 0 }, totals: { count: 0, total_cents: 0, paid_cents: 0, open_cents: 0, overdue_cents: 0, due_cents: null, received_cents: null }, meta: { page: 1, per_page: 25, pages: 0 } };
    renderPlans({ handlers: { 'GET /plan-accounts': () => Response.json(empty) } });

    expect(await screen.findByText('Nenhum plano nesta situação')).toBeInTheDocument();
    await userEvent.type(screen.getByRole('searchbox', { name: 'Buscar paciente ou procedimento' }), 'xyz');
    expect(await screen.findByText('Nenhum plano com esses filtros')).toBeInTheDocument();
  });

  it('RN-PLA-005: without plans.view the server refuses and the screen says so', async () => {
    renderPlans({ keys: [], handlers: { 'GET /plan-accounts': () => problem(403, 'FORBIDDEN', 'Você não tem permissão para ver planos.') } });

    expect(await screen.findByRole('alert')).toHaveTextContent('Você não tem permissão para ver planos.');
    expect(within(screen.getByRole('navigation', { name: 'Menu principal' })).queryByRole('link', { name: 'Planos' })).not.toBeInTheDocument();
  });
});
