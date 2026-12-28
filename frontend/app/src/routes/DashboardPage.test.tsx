import type { Dashboard, DashboardFinancial } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { MARIA_PRO, RAFAEL } from './patientFixtures';

const FINANCIAL: DashboardFinancial = {
  responsible_id: null,
  received: { from: '2026-12-01', to: '2026-12-09', cents: 438000, refunded_cents: 15000, previous: { from: '2026-11-01', to: '2026-11-09', cents: 392000 } },
  due_today_cents: 32000,
  due_next_days: { from: '2026-12-10', to: '2026-12-16', cents: 128500 },
  overdue: { cents: 116152, installments: 4, patients: 3 },
};
const CLINIC: Dashboard = {
  date: '2026-12-09',
  generated_at: '2026-12-09T13:15:00.000Z',
  professional_id: null,
  agenda: {
    appointments: 6,
    missed: 1,
    patients_to_return: 38,
    return_months: 6,
    by_professional: [
      { professional: { id: MARIA_PRO.user_id, name: 'Dra. Maria Teles' }, appointments: 4, missed: 0 },
      { professional: { id: RAFAEL.user_id, name: 'Dr. Rafael Couto' }, appointments: 1, missed: 1 },
      { professional: { id: 'u-antigo', name: null }, appointments: 1, missed: 0 },
    ],
  },
  financial: FINANCIAL,
};

/** Answers as the server for whoever has the financial key: the numbers of the asked scope. */
function answer(request: Request): Dashboard {
  const asked = new URL(request.url).searchParams.get('professional');
  if (asked === 'all') return CLINIC;

  return {
    ...CLINIC,
    professional_id: asked,
    agenda: { appointments: 4, missed: 0, patients_to_return: 23, return_months: 6, by_professional: [] },
    financial: { ...FINANCIAL, responsible_id: asked },
  };
}

function renderDashboard({ user = JULIANA, keys = ['reports.financial', 'plans.view'], respond = (request) => Response.json({ data: answer(request) }) }: { user?: typeof MARIA; keys?: string[]; respond?: (request: Request) => Response | Promise<Response> } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /dashboard': respond,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/painel'] })} api={fake.api} />);
  const asked = () => fake.requests.filter((request) => new URL(request.url).pathname.endsWith('/dashboard')).map((request) => new URL(request.url).searchParams.get('professional'));

  return { ...fake, asked };
}

const only = (financial: DashboardFinancial | null, agenda: Partial<Dashboard['agenda']> = {}) => () => Response.json({ data: { ...CLINIC, agenda: { ...CLINIC.agenda, ...agenda }, financial } });
const group = async (name: string) => within(await screen.findByRole('group', { name }));
const picker = () => screen.getByRole('combobox', { name: 'Mostrar números de' });
const optionsOf = () => within(picker()).getAllByRole('option').map((option) => option.textContent);

describe('RN-REL-001: the dashboard', () => {
  it('RN-REL-001: shows the day of the agenda and the attendances by professional', async () => {
    const { asked } = renderDashboard();

    const today = await group('Atendimentos hoje');
    expect(today.getByText('6')).toBeInTheDocument();
    expect(today.getByRole('link', { name: 'Abrir agenda' })).toHaveAttribute('href', '/agenda?dia=hoje');
    expect(screen.getByText('Quarta-feira, 09/12/2026 · atualizado às 10:15')).toBeInTheDocument();
    expect((await group('Faltas hoje')).getByText('De 6 atendimentos do dia')).toBeInTheDocument();
    const back = await group('Pacientes para retorno');
    expect(back.getByText('38')).toBeInTheDocument();
    expect(back.getByText('Último atendimento há 6 meses ou mais e nada marcado')).toBeInTheDocument();
    expect(back.queryByRole('link')).not.toBeInTheDocument(); // only with reports.view (RN-REL-002)

    const rows = within(screen.getByRole('list', { name: 'Atendimentos de hoje por profissional' })).getAllByRole('listitem');
    expect(rows.map((row) => row.textContent)).toEqual([
      'Dra. Maria Teles4 atendimentosVer agenda',
      'Dr. Rafael Couto1 atendimento · 1 faltaVer agenda',
      'Profissional que não atende mais1 atendimento',
    ]);
    expect(within(rows[1]!).getByRole('link', { name: 'Ver a agenda de Dr. Rafael Couto' })).toHaveAttribute('href', `/agenda?dia=hoje&profissional=${RAFAEL.user_id}`);
    expect(asked()).toEqual(['all']);
  });

  it('RN-REL-002: with reports.view, "Ver lista" opens the patients to return of the same numbers', async () => {
    renderDashboard({ keys: ['reports.view'] });
    const link = async () => (await group('Pacientes para retorno')).findByRole('link', { name: 'Ver lista de pacientes para retorno' });
    expect(await link()).toHaveAttribute('href', '/relatorios?relatorio=retorno');

    await userEvent.selectOptions(picker(), RAFAEL.user_id);
    await waitFor(async () => expect(await link()).toHaveAttribute('href', `/relatorios?relatorio=retorno&profissional=${RAFAEL.user_id}`));
  });

  it('RN-REL-001: a day without appointments says so', async () => {
    renderDashboard({ respond: only(FINANCIAL, { appointments: 0, missed: 0, by_professional: [] }) });

    expect(await screen.findByText('Nenhum atendimento marcado para hoje.')).toBeInTheDocument();
    expect(screen.getByText('Nenhuma falta até agora')).toBeInTheDocument();
  });

  it('RN-REL-001: "Atualizar" asks the numbers again', async () => {
    let minute = 15;
    const { asked } = renderDashboard({ respond: () => Response.json({ data: { ...CLINIC, generated_at: `2026-12-09T13:${minute++}:00.000Z` } }) });
    await screen.findByText(/atualizado às 10:15/);

    await userEvent.click(screen.getByRole('button', { name: 'Atualizar' }));

    expect(await screen.findByText(/atualizado às 10:16/)).toBeInTheDocument();
    expect(asked()).toEqual(['all', 'all']);
  });

  it('RN-REL-001: a failure offers to try again', async () => {
    let fails = true;
    renderDashboard({ respond: (request) => (fails ? problem(422, 'UUID_INVALID', 'Profissional inválido.') : Response.json({ data: answer(request) })) });

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('Não foi possível carregar o painel.');
    expect(alert).toHaveTextContent('Profissional inválido.');
    expect(screen.queryByText('Carregando…')).not.toBeInTheDocument();
    fails = false;
    await userEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));

    expect(await screen.findByRole('group', { name: 'Atendimentos hoje' })).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });
});

describe('RN-REL-003: who sees which numbers', () => {
  it('RN-REL-003: a professional opens on their own numbers and switches to the clinic', async () => {
    const { asked } = renderDashboard({ user: MARIA });

    expect(await screen.findByText('Só os planos em que você é o responsável')).toBeInTheDocument();
    await waitFor(() => expect(optionsOf()).toEqual(['Só os meus', 'Clínica inteira', 'Dr. Rafael Couto']));
    expect(picker()).toHaveValue(MARIA.id);
    expect(screen.queryByText('Atendimentos de hoje por profissional')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ver inadimplentes' })).toHaveAttribute('href', `/planos?situacao=em-atraso&responsavel=${MARIA.id}`);
    expect(screen.getByRole('link', { name: 'Abrir agenda' })).toHaveAttribute('href', `/agenda?dia=hoje&profissional=${MARIA.id}`);

    await userEvent.selectOptions(picker(), 'Clínica inteira');

    expect(await screen.findByText('Atendimentos de hoje por profissional')).toBeInTheDocument();
    expect(asked()).toEqual([MARIA.id, 'all']);
  });

  it('RN-REL-003: a collaborator opens on the clinic and filters by professional', async () => {
    renderDashboard();
    await screen.findByRole('group', { name: 'Atendimentos hoje' });
    await waitFor(() => expect(optionsOf()).toEqual(['Clínica inteira', 'Dra. Maria Teles', 'Dr. Rafael Couto']));

    await userEvent.selectOptions(picker(), 'Dr. Rafael Couto');

    expect(await screen.findByText('Planos de Dr. Rafael Couto')).toBeInTheDocument();
  });

  it('RN-REL-003: a collaborator without the key sees the agenda and why the rest is missing', async () => {
    renderDashboard({ keys: ['plans.view'], respond: only(null) });

    expect(await screen.findByText(/seu usuário não tem essa permissão/)).toBeInTheDocument();
    expect(screen.getByRole('group', { name: 'Atendimentos hoje' })).toBeInTheDocument();
    expect(screen.queryByText('Financeiro')).not.toBeInTheDocument();
  });

  it('RN-REL-003: a professional without the key sees only their own financial numbers', async () => {
    renderDashboard({ user: MARIA, keys: [], respond: only(null) });

    expect(await screen.findByText('Você vê os números financeiros só dos planos em que é o responsável.')).toBeInTheDocument();
  });
});

describe('RN-REL-004, RN-REL-005: the financial numbers', () => {
  it('RN-REL-005: compares the received with the month before and shows what is due', async () => {
    renderDashboard();

    const received = within(await screen.findByRole('region', { name: 'Recebido em dezembro' }));
    expect(received.getByText('Recebido em dezembro, de 01/12 a 09/12')).toBeInTheDocument();
    expect(received.getAllByText('R$ 4.380,00')).toHaveLength(2);
    expect(received.getByText('R$ 460,00 a mais que no mesmo período de novembro')).toBeInTheDocument();
    expect(received.getByText('R$ 3.920,00')).toBeInTheDocument();
    expect((await group('A receber hoje')).getByText('R$ 320,00')).toBeInTheDocument();
    expect((await group('Vence nos próximos 7 dias')).getByText('De 10/12 a 16/12')).toBeInTheDocument();
    const overdue = await group('Total em atraso');
    expect(overdue.getByText('4 parcelas de 3 pacientes')).toBeInTheDocument();
    expect(overdue.getByText('R$ 1.161,52')).toBeInTheDocument();
    expect(await overdue.findByRole('link', { name: 'Ver inadimplentes' })).toHaveAttribute('href', '/planos?situacao=em-atraso');
  });

  it('RN-REL-004: refunds are apart, with the notice that the sum may pass the list of plans', async () => {
    renderDashboard();

    expect(await screen.findByText(/Devolvido a pacientes no período/)).toHaveTextContent('Devolvido a pacientes no período: R$ 150,00, não descontado do recebido.');
    expect(screen.getByText(/pode ser maior que o total da lista de planos/)).toBeInTheDocument();
  });

  it.each([
    [392000, 'Igual ao mesmo período de novembro'],
    [300000, 'R$ 920,00 a menos que no mesmo período de novembro'],
  ])('RN-REL-005: %i cents against the month before', async (cents, text) => {
    renderDashboard({ respond: only({ ...FINANCIAL, received: { ...FINANCIAL.received, cents } }) });

    expect(await screen.findByText(text)).toBeInTheDocument();
  });

  it('RN-REL-001: without overdue installments there is no list to open', async () => {
    renderDashboard({ respond: only({ ...FINANCIAL, overdue: { cents: 0, installments: 0, patients: 0 } }) });

    expect(await screen.findByText('Nenhuma parcela em atraso')).toBeInTheDocument();
    await screen.findByRole('link', { name: 'Planos' });
    expect(screen.queryByText('Ver inadimplentes')).not.toBeInTheDocument();
  });

  it('RN-FIN-023: "Ver inadimplentes" needs plans.view', async () => {
    renderDashboard({ keys: ['reports.financial'] });

    expect(await screen.findByText('4 parcelas de 3 pacientes')).toBeInTheDocument();
    expect(screen.queryByText('Ver inadimplentes')).not.toBeInTheDocument();
  });
});
