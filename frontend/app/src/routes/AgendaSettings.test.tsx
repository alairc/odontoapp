import type { AffectedAppointment, FoundAppointment, HolidayDay, WorkingHoursGrid } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { appointmentOf, CARLOS_LATER, MARIA_AGENDA, NOW, RAFAEL_AGENDA, TODAY, week } from './agendaFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const AGENDA_KEYS = ['schedule.manage', 'schedule.configure'];
const RAFAEL = RAFAEL_AGENDA.user_id;
const WEEKDAYS = [1, 2, 3, 4, 5];

/** Monday to Friday 08:00–19:00 in slots of 30 minutes, lunch 12:00–13:00 closed every week. */
const GRID: WorkingHoursGrid = {
  effective_from: '2026-11-02',
  slot_minutes: 30,
  days: WEEKDAYS.map((weekday) => ({ weekday, start: '08:00', end: '19:00' })),
  weekly_blocks: WEEKDAYS.flatMap((weekday) => [
    { weekday, start: '12:00' },
    { weekday, start: '12:30' },
  ]),
};

const affected = (overrides: Partial<AffectedAppointment> = {}): AffectedAppointment => ({
  id: CARLOS_LATER.id,
  professional_id: MARIA.id,
  kind: 'treatment',
  patient_id: CARLOS_LATER.patient_id,
  patient_name: 'Carlos Eduardo Nunes',
  description: null,
  date: '2026-12-18',
  start: '15:00',
  end: '16:00',
  status: 'scheduled',
  problems: ['OUTSIDE_WORKING_HOURS'],
  ...overrides,
});

function renderAt(path: string, { handlers = {}, keys = AGENDA_KEYS }: { handlers?: Handlers; keys?: string[] } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_AGENDA, RAFAEL_AGENDA] }),
    [`GET /agendas/${MARIA.id}/working-hours`]: () => Response.json({ data: { current: GRID, scheduled: [] } }),
    'GET /agenda-preferences': () => Response.json({ data: { view: 'week', date: null, professional_id: null, side_by_side: [] } }),
    'PUT /agenda-preferences': async (request) => Response.json({ data: await bodyOf(request) }),
    [`GET /agendas/${MARIA.id}/days`]: (request) => {
      const query = new URL(request.url).searchParams;

      return Response.json({ data: { today: TODAY, professional_id: MARIA.id, days: week().filter((item) => item.date >= (query.get('from') ?? '') && item.date <= (query.get('to') ?? '')) } });
    },
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [path] })} api={fake.api} />);

  return fake;
}

const requestsTo = (requests: Request[], method: string, path: string) => requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-AGE-006: hours of the agenda', () => {
  it('RN-AGE-006: shows the grid of the professional; a new day and a weekly block are saved from today', async () => {
    const fake = renderAt('/configuracoes/horarios', { handlers: { [`PUT /agendas/${MARIA.id}/working-hours`]: () => Response.json({ data: { affected: [] } }) } });

    expect(await screen.findByRole('heading', { level: 1, name: 'Horários da agenda' })).toBeInTheDocument();
    expect(await screen.findByRole('tab', { name: /Dra\. Maria Teles/ })).toHaveAttribute('aria-selected', 'true');
    expect(await screen.findByText('5 dias de atendimento')).toBeInTheDocument();
    expect(screen.getByLabelText('Início de Segunda')).toHaveDisplayValue('08:00');
    expect(screen.getByText('5 horas bloqueadas por semana')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Seg 12:00, bloqueado' })).toHaveAttribute('aria-pressed', 'true');

    await userEvent.click(screen.getByRole('switch', { name: 'Atende no sábado' }));
    await userEvent.selectOptions(screen.getByLabelText('Fim de Sábado'), '12:00');
    await userEvent.click(screen.getByRole('button', { name: 'Seg 12:30, bloqueado' }));
    expect(screen.getByText('4,5 horas bloqueadas por semana')).toBeInTheDocument();
    expect(screen.getByText('A grade vale para Dra. Maria Teles a partir de 09/12/2026.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar horários' }));

    expect(await screen.findByText('Horários salvos. Valem a partir de 09/12/2026.')).toBeInTheDocument();
    const body = (await bodyOf(requestsTo(fake.requests, 'PUT', `/agendas/${MARIA.id}/working-hours`)[0])) as Record<string, unknown>;
    expect(body).toMatchObject({ effective_from: TODAY, slot_minutes: 30 });
    expect(body.days).toEqual([...WEEKDAYS.map((weekday) => ({ weekday, start: '08:00', end: '19:00' })), { weekday: 6, start: '08:00', end: '12:00' }]);
    expect(body.weekly_blocks).toEqual(GRID.weekly_blocks.filter((block) => !(block.weekday === 1 && block.start === '12:30')));
  });

  it('RN-AGE-007: a change from a future day lists the appointments the new grid no longer takes; they stay booked', async () => {
    renderAt('/configuracoes/horarios', { handlers: { [`PUT /agendas/${MARIA.id}/working-hours`]: () => Response.json({ data: { affected: [affected()] } }) } });

    fireEvent.change(await screen.findByLabelText('Vale a partir de'), { target: { value: '2026-12-14' } });
    await userEvent.selectOptions(screen.getByLabelText('Fim de Sexta'), '12:00');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar horários' }));

    expect(await screen.findByText('1 agendamento ficou fora da grade nova.')).toBeInTheDocument();
    expect(screen.getByRole('list', { name: 'Agendamentos afetados' })).toHaveTextContent('Sex 18/12/2026 · 15:00–16:00Carlos Eduardo Nunes (Agendado)');
  });

  it('RN-AGE-007: a scheduled change is shown, and editing from its day starts from it', async () => {
    const scheduled: WorkingHoursGrid = { ...GRID, effective_from: '2027-01-04', slot_minutes: 60, weekly_blocks: [] };
    renderAt('/configuracoes/horarios', { handlers: { [`GET /agendas/${MARIA.id}/working-hours`]: () => Response.json({ data: { current: GRID, scheduled: [scheduled] } }) } });

    expect(await screen.findByText('Mudança agendada: uma grade nova vale a partir de 04/01/2027.')).toBeInTheDocument();
    expect(screen.getByRole('radio', { name: '30 min' })).toHaveAttribute('aria-checked', 'true');
    fireEvent.change(screen.getByLabelText('Vale a partir de'), { target: { value: '2027-01-11' } });

    expect(screen.getByRole('radio', { name: '60 min' })).toHaveAttribute('aria-checked', 'true');
    expect(screen.getByText('Nenhum bloqueio')).toBeInTheDocument();
  });

  it('RN-AGE-021: every broken field comes back at once', async () => {
    renderAt('/configuracoes/horarios', {
      handlers: {
        [`PUT /agendas/${MARIA.id}/working-hours`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [
            { field: 'days.0.end', code: 'DAY_END_BEFORE_START', message: 'O fim do expediente vem depois do início.' },
            { field: 'effective_from', code: 'EFFECTIVE_FROM_IN_PAST', message: 'A mudança vale a partir de hoje ou de um dia futuro.' },
          ]),
      },
    });

    await userEvent.click(await screen.findByRole('radio', { name: '15 min' }));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar horários' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('O fim do expediente vem depois do início.');
    expect(screen.getByText('A mudança vale a partir de hoje ou de um dia futuro.')).toBeInTheDocument();
  });

  it('RN-AGE-048: without schedule.configure the grid is only seen', async () => {
    renderAt('/configuracoes/horarios', { keys: ['schedule.manage'] });

    expect(await screen.findByText('Só quem tem a permissão de configurar a agenda muda os horários.')).toBeInTheDocument();
    expect(screen.getByRole('switch', { name: 'Atende no sábado' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Seg 12:00, bloqueado' })).toBeDisabled();
  });

  it('RN-AGE-001: each professional has a grid of their own', async () => {
    const fake = renderAt('/configuracoes/horarios', { handlers: { [`GET /agendas/${RAFAEL}/working-hours`]: () => Response.json({ data: { current: { ...GRID, days: [{ weekday: 2, start: '13:00', end: '20:00' }], weekly_blocks: [] }, scheduled: [] } }) } });

    await userEvent.click(await screen.findByRole('tab', { name: /Dr\. Rafael Couto/ }));

    expect(await screen.findByText('1 dia de atendimento')).toBeInTheDocument();
    expect(screen.getByLabelText('Início de Terça')).toHaveDisplayValue('13:00');
    expect(requestsTo(fake.requests, 'GET', `/agendas/${RAFAEL}/working-hours`)).toHaveLength(1);
  });
});

describe('RN-AGE-040: holidays', () => {
  const holiday = (date: string, name: string, overrides: Partial<HolidayDay> = {}): HolidayDay => ({ date, name, source: 'national', blocks_agenda: false, holiday_id: null, ...overrides });
  const RECESS = '0193b4c2-0000-7000-8000-0000000000h1';
  const days2026 = [
    holiday('2026-11-20', 'Dia Nacional de Zumbi e da Consciência Negra'),
    ...['2026-12-24', '2026-12-25', '2026-12-26'].map((date) => holiday(date, 'Recesso de fim de ano', { source: 'clinic', blocks_agenda: true, holiday_id: RECESS })),
    holiday('2026-12-25', 'Natal'),
  ];
  const holidays = (request: Request) => Response.json({ data: new URL(request.url).searchParams.get('from') === '2026-01-01' ? days2026 : [holiday('2027-01-01', 'Confraternização Universal')] });

  it('RN-AGE-040: lists the national and the clinic holidays of the year, the next first; the past ones on request', async () => {
    const fake = renderAt('/configuracoes/feriados', { handlers: { 'GET /holidays': holidays } });

    const list = await screen.findByRole('region', { name: 'Feriados de 2026' });
    expect(await within(list).findByRole('listitem', { name: 'Recesso de fim de ano' })).toHaveTextContent('24/12/2026 a 26/12/2026');
    expect(within(list).getByRole('listitem', { name: 'Recesso de fim de ano' })).toHaveTextContent('Bloqueia a agenda');
    expect(within(list).getByRole('listitem', { name: 'Natal' })).toHaveTextContent('Só aviso');
    expect(within(list).queryByRole('listitem', { name: /Zumbi/ })).not.toBeInTheDocument();
    expect(screen.getByText('Próximo: Recesso de fim de ano, 24/12/2026 a 26/12/2026')).toBeInTheDocument();
    expect(within(list).getByText('1 de 2 próximos bloqueiam a agenda')).toBeInTheDocument();

    await userEvent.click(within(list).getByRole('button', { name: 'Mostrar os 1 que já passaram' }));
    expect(within(list).getByRole('listitem', { name: /Zumbi/ })).toHaveTextContent('já passou');

    await userEvent.click(screen.getByRole('tab', { name: '2027' }));
    expect(await screen.findByRole('listitem', { name: 'Confraternização Universal' })).toBeInTheDocument();
    expect(new URL(requestsTo(fake.requests, 'GET', '/holidays').at(-1)!.url).searchParams.get('to')).toBe('2027-12-31');
  });

  it('RN-AGE-040: a new holiday that closes the agenda lists the appointments of every agenda on those days', async () => {
    const fake = renderAt('/configuracoes/feriados', {
      handlers: {
        'GET /holidays': holidays,
        'POST /clinic-holidays': async (request) =>
          Response.json(
            {
              data: { id: '0193b4c2-0000-7000-8000-0000000000h2', from: '2027-02-08', to: '2027-02-09', name: 'Emenda de Carnaval', blocks_agenda: true },
              affected: [affected({ date: '2027-02-08', start: '09:00', end: '10:00', problems: ['HOLIDAY_BLOCKED'] }), affected({ id: 'x2', professional_id: RAFAEL, date: '2027-02-09', patient_name: 'Mariana Lopes', problems: ['HOLIDAY_BLOCKED'] })],
              echo: await bodyOf(request),
            },
            { status: 201 },
          ),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo feriado da clínica' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo feriado da clínica' });
    await userEvent.type(within(dialog).getByLabelText(/Nome/), 'Emenda de Carnaval');
    fireEvent.change(within(dialog).getByLabelText(/^De/), { target: { value: '2027-02-08' } });
    fireEvent.change(within(dialog).getByLabelText(/Até/), { target: { value: '2027-02-09' } });
    expect(within(dialog).getByRole('switch', { name: /Bloquear a agenda nesses dias/ })).toHaveAttribute('aria-checked', 'true');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar feriado' }));

    expect(await screen.findByText('Emenda de Carnaval criado.')).toBeInTheDocument();
    expect(screen.getByText('2 agendamentos caem nesses dias. Eles continuam marcados: remarque ou cancele na agenda.')).toBeInTheDocument();
    const list = screen.getByRole('list', { name: 'Agendamentos afetados' });
    expect(list).toHaveTextContent('Carlos Eduardo Nunes (Agendado)Dra. Maria Teles');
    expect(list).toHaveTextContent('Mariana Lopes (Agendado)Dr. Rafael Couto');
    expect(await bodyOf(requestsTo(fake.requests, 'POST', '/clinic-holidays')[0])).toEqual({ name: 'Emenda de Carnaval', from: '2027-02-08', to: '2027-02-09', blocks_agenda: true });
  });

  it('RN-AGE-040: each broken field of a new holiday shows in its field', async () => {
    renderAt('/configuracoes/feriados', {
      handlers: {
        'GET /holidays': holidays,
        'POST /clinic-holidays': () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [
            { field: 'name', code: 'TEXT_REQUIRED', message: 'Informe o nome.' },
            { field: 'from', code: 'DATE_INVALID', message: 'Informe uma data válida.' },
          ]),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo feriado da clínica' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo feriado da clínica' });
    await userEvent.click(within(dialog).getByRole('switch', { name: /Bloquear a agenda/ }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar feriado' }));

    expect(await within(dialog).findByText('Informe o nome.')).toBeInTheDocument();
    expect(within(dialog).getByText('Informe uma data válida.')).toBeInTheDocument();
  });

  it('RN-AGE-040: a holiday of the clinic is removed after confirming', async () => {
    const fake = renderAt('/configuracoes/feriados', { handlers: { 'GET /holidays': holidays, [`DELETE /clinic-holidays/${RECESS}`]: () => new Response(null, { status: 204 }) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir Recesso de fim de ano' }));
    const dialog = await screen.findByRole('alertdialog', { name: 'Excluir Recesso de fim de ano?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir feriado' }));

    expect(await screen.findByText('Recesso de fim de ano excluído.')).toBeInTheDocument();
    expect(requestsTo(fake.requests, 'DELETE', `/clinic-holidays/${RECESS}`)).toHaveLength(1);
    expect(screen.queryByRole('button', { name: 'Excluir Natal' })).not.toBeInTheDocument();
  });

  it('RN-AGE-048: without schedule.configure the holidays are only seen', async () => {
    renderAt('/configuracoes/feriados', { keys: ['schedule.manage'], handlers: { 'GET /holidays': holidays } });

    expect(await screen.findByRole('listitem', { name: 'Recesso de fim de ano' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Novo feriado/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Excluir/ })).not.toBeInTheDocument();
  });
});

describe('RN-AGE-047: appointments of a removed professional', () => {
  const PEDRO = '0193b4c2-0000-7000-8000-0000000000r9';
  const found: FoundAppointment = { ...CARLOS_LATER, date: '2026-12-10', start: '09:00', end: '10:00' };
  const removed = () => Response.json({ data: [{ professional_id: PEDRO, professional_name: 'Dr. Pedro Alves', appointments: [found] }] });

  it('RN-AGE-047: the agenda warns at the top; an appointment is cancelled after confirming and leaves the list', async () => {
    let cancelled = false;
    const fake = renderAt('/agenda', {
      handlers: {
        'GET /removed-professional-appointments': () => (cancelled ? Response.json({ data: [] }) : removed()),
        [`PUT /appointments/${found.id}/status`]: () => {
          cancelled = true;

          return Response.json({ data: appointmentOf(found, found.date, { status: 'cancelled' }) });
        },
      },
    });

    const alert = await screen.findByRole('region', { name: 'Agendamentos de profissional removido' });
    expect(alert).toHaveTextContent('1 agendamento de profissional que saiu da clínica');
    expect(within(alert).getByRole('list', { name: 'Agendamentos de Dr. Pedro Alves' })).toHaveTextContent('Quinta-feira, 10/12/2026, 09:00–10:00Carlos Eduardo Nunes (Agendado)');

    await userEvent.click(within(alert).getByRole('button', { name: 'Cancelar o agendamento de Carlos Eduardo Nunes' }));
    await userEvent.click(within(await screen.findByRole('alertdialog', { name: 'Cancelar este agendamento?' })).getByRole('button', { name: 'Cancelar agendamento' }));

    expect(await screen.findByText('Agendamento de Carlos Eduardo Nunes em Quinta-feira, 10/12/2026, 09:00, cancelado.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${found.id}/status`)[0])).toEqual({ version: 1, status: 'cancelled' });
    expect(screen.queryByRole('region', { name: 'Agendamentos de profissional removido' })).not.toBeInTheDocument();
  });

  it('RN-AGE-047: "Agendar com outro profissional" opens the form with the patient and the same time', async () => {
    renderAt('/agenda', { handlers: { 'GET /removed-professional-appointments': removed } });

    const alert = await screen.findByRole('region', { name: 'Agendamentos de profissional removido' });
    await userEvent.click(within(alert).getByRole('button', { name: 'Agendar Carlos Eduardo Nunes com outro profissional' }));

    const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
    expect(dialog).toHaveTextContent('Dra. Maria Teles · quinta-feira, 10/12/2026');
    expect(within(dialog).getByText('Carlos Eduardo Nunes')).toBeInTheDocument();
    await within(dialog).findAllByRole('option', { name: '09:00' });
    expect(within(dialog).getByLabelText('Início')).toHaveDisplayValue('09:00');
    expect(within(dialog).getByLabelText('Fim')).toHaveDisplayValue('10:00');
  });

  it('RN-AGE-048: without schedule.manage the warning is only seen', async () => {
    renderAt('/agenda', { keys: [], handlers: { 'GET /removed-professional-appointments': removed } });

    const alert = await screen.findByRole('region', { name: 'Agendamentos de profissional removido' });
    expect(within(alert).queryByRole('button')).not.toBeInTheDocument();
  });
});
