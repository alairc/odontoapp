import type { AgendaDay, AgendaPreferences, FoundAppointment, WaitlistRequest } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { appointmentOf, CARLOS_LATER, day, MARIA_AGENDA, MARIANA_NOW, NOW, RAFAEL_AGENDA, TODAY, treatment, week } from './agendaFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const AGENDA_KEYS = ['schedule.manage', 'schedule.configure'];
const RAFAEL = RAFAEL_AGENDA.user_id;
const SIDE_BY_SIDE: AgendaPreferences = { view: 'side_by_side', date: null, professional_id: null, side_by_side: [] };
const WEEK: AgendaPreferences = { view: 'week', date: null, professional_id: null, side_by_side: [] };

/** Lucas cancelled 14:00–15:00 with Dr. Rafael: the time is free again, and two requests match it. */
const LUCAS_CANCELLED = treatment({ status: 'cancelled', start: '14:00', end: '15:00', patient_name: 'Lucas Ferreira', patient_id: '0193b4c2-0000-7000-8000-0000000000p5' });
const HELENA_MISSED = treatment({ status: 'missed', start: '08:30', end: '09:00', patient_name: 'Helena Duarte', patient_id: '0193b4c2-0000-7000-8000-0000000000p6' });

const rafaelToday = (): AgendaDay => day(TODAY, { appointments: [HELENA_MISSED, LUCAS_CANCELLED], released: [{ start: '14:00', end: '15:00', waitlist: 2 }] });
const mariaToday = (): AgendaDay => day(TODAY, { appointments: [MARIANA_NOW, CARLOS_LATER] });

function request(overrides: Partial<WaitlistRequest>): WaitlistRequest {
  return {
    id: '0193b4c2-0000-7000-8000-0000000000w1',
    patient_id: '0193b4c2-0000-7000-8000-0000000000p7',
    patient_name: 'Joana Ribeiro',
    patient_phone: '(11) 97321-0098',
    professional_id: null,
    weekdays: [],
    shift: 'afternoon',
    until: null,
    note: 'Quer adiantar a consulta de quinta.',
    status: 'open',
    appointment_id: null,
    created_at: '2026-12-02T09:10:00-03:00',
    closed_at: null,
    version: 1,
    ...overrides,
  };
}

const JOANA = request({});
const RUI = request({ id: '0193b4c2-0000-7000-8000-0000000000w2', patient_id: '0193b4c2-0000-7000-8000-0000000000p8', patient_name: 'Rui Takahashi', patient_phone: '(11) 99450-7788', professional_id: RAFAEL, weekdays: [3, 5], until: '2026-12-20', note: 'Trabalha de manhã.', created_at: '2026-12-05T10:00:00-03:00', version: 3 });
const CARLOS = request({ id: '0193b4c2-0000-7000-8000-0000000000w3', patient_id: '0193b4c2-0000-7000-8000-0000000000p2', patient_name: 'Carlos Eduardo Nunes', patient_phone: null, professional_id: MARIA.id, shift: 'morning', until: '2026-12-31', note: null, created_at: '2026-12-07T11:00:00-03:00' });

function renderAgenda({ handlers = {}, keys = AGENDA_KEYS, saved = SIDE_BY_SIDE, waitlist = [JOANA, RUI, CARLOS] }: { handlers?: Handlers; keys?: string[]; saved?: AgendaPreferences; waitlist?: WaitlistRequest[] } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_AGENDA, RAFAEL_AGENDA] }),
    'GET /agenda-preferences': () => Response.json({ data: saved }),
    'PUT /agenda-preferences': async (request) => Response.json({ data: await bodyOf(request) }),
    'GET /agendas': (request) => {
      const query = new URL(request.url).searchParams;
      const ids = query.getAll('professionals[]');
      const date = query.get('date') ?? TODAY;

      return Response.json({ data: { today: TODAY, date, columns: ids.map((id) => ({ professional_id: id, day: id === RAFAEL ? rafaelToday() : mariaToday() })) } });
    },
    [`GET /agendas/${MARIA.id}/days`]: (request) => {
      const query = new URL(request.url).searchParams;
      const from = query.get('from') ?? '';
      const to = query.get('to') ?? '';

      return Response.json({ data: { today: TODAY, professional_id: MARIA.id, days: week().filter((item) => item.date >= from && item.date <= to) } });
    },
    [`GET /agendas/${RAFAEL}/days`]: () => Response.json({ data: { today: TODAY, professional_id: RAFAEL, days: [rafaelToday()] } }),
    'GET /waitlist': () => Response.json({ data: waitlist }),
    [`GET /agendas/${RAFAEL}/waitlist-matches`]: () => Response.json({ data: [JOANA, RUI] }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/agenda'] })} api={fake.api} />);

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

describe('RN-AGE-046: professionals side by side', () => {
  it('RN-AGE-046: opens the day with a column per professional, each with its own appointments', async () => {
    const fake = renderAgenda();

    const grid = await screen.findByRole('group', { name: 'Agenda do dia por profissional' });
    expect(screen.getByText('Quarta-feira, 09/12/2026 · profissionais lado a lado')).toBeInTheDocument();
    expect(within(grid).getByText('Dra. Maria Teles')).toBeInTheDocument();
    expect(within(grid).getByText('2 atendimentos · 08:00–19:00')).toBeInTheDocument();
    expect(within(grid).getByRole('button', { name: 'Mariana Lopes, Dra. Maria Teles, 10:00 a 11:00, Confirmado' })).toBeInTheDocument();
    expect(within(grid).getByRole('button', { name: 'Helena Duarte, Dr. Rafael Couto, 08:30 a 09:00, Faltou' })).toBeInTheDocument();
    const query = new URL(requestsTo(fake.requests, 'GET', '/agendas')[0]!.url).searchParams;
    expect([query.get('date'), query.getAll('professionals[]')]).toEqual([TODAY, [MARIA.id, RAFAEL]]);
    expect(screen.getByRole('button', { name: 'Lado a lado' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.queryByRole('group', { name: 'Destacar na agenda por situação' })).not.toBeInTheDocument();
  });

  it('RN-AGE-046: the choice of professionals is kept for the user; the last one stays', async () => {
    const fake = renderAgenda();

    const chips = await screen.findByRole('group', { name: 'Profissionais na tela' });
    await userEvent.click(within(chips).getByRole('button', { name: /Dra\. Maria Teles/ }));

    expect(await bodyOf(requestsTo(fake.requests, 'PUT', '/agenda-preferences').at(-1))).toEqual({ view: 'side_by_side', date: TODAY, professional_id: MARIA.id, side_by_side: [RAFAEL] });
    expect(within(chips).getByRole('button', { name: /Dr\. Rafael Couto/ })).toBeDisabled();
    const grid = screen.getByRole('group', { name: 'Agenda do dia por profissional' });
    expect(await within(grid).findByRole('button', { name: /Helena Duarte/ })).toBeInTheDocument();
    expect(within(grid).queryByRole('button', { name: /Mariana Lopes/ })).not.toBeInTheDocument();
  });

  it('RN-AGE-046: a saved choice opens again; a professional without agenda is left out', async () => {
    const fake = renderAgenda({ saved: { ...SIDE_BY_SIDE, side_by_side: [RAFAEL, '0193b4c2-0000-7000-8000-0000000000x9'] } });

    await screen.findByRole('group', { name: 'Agenda do dia por profissional' });
    expect(new URL(requestsTo(fake.requests, 'GET', '/agendas')[0]!.url).searchParams.getAll('professionals[]')).toEqual([RAFAEL]);
  });

  it('RN-AGE-046: a click on a free time opens the new appointment with the professional of the column', async () => {
    renderAgenda();

    const column = await screen.findByTestId(`grid-column-${RAFAEL}`);
    fireEvent.click(column, { clientY: (16 * 60 - 8 * 60) * (34 / 30) + 1 });

    const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
    expect(dialog).toHaveTextContent('Dr. Rafael Couto · quarta-feira, 09/12/2026');
    expect(within(dialog).getByLabelText('Profissional')).toHaveDisplayValue('Dr. Rafael Couto');
  });

  it('RN-AGE-044: the details of an appointment name the professional of its column', async () => {
    renderAgenda({ handlers: { [`GET /appointments/${HELENA_MISSED.id}`]: () => Response.json({ data: appointmentOf(HELENA_MISSED, TODAY, { professional_id: RAFAEL }) }) } });

    await userEvent.click(await screen.findByRole('button', { name: /Helena Duarte, Dr\. Rafael Couto/ }));

    const panel = await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });
    expect(panel).toHaveTextContent('Dr. Rafael Couto');
  });
});

describe('RN-AGE-045: search by patient on the agenda', () => {
  const found = (item: typeof CARLOS_LATER, date: string): FoundAppointment => ({ ...item, date });

  it('RN-AGE-045: from 3 letters, lists the next and the past appointments; a result opens its day with the details', async () => {
    const fake = renderAgenda({
      saved: WEEK,
      handlers: {
        [`GET /agendas/${MARIA.id}/appointments`]: () => Response.json({ data: { upcoming: [found(CARLOS_LATER, TODAY)], past: [found({ ...CARLOS_LATER, id: '0193b4c2-0000-7000-8000-0000000000o1', status: 'attended' }, '2026-11-25')] } }),
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: appointmentOf(CARLOS_LATER, TODAY) }),
      },
    });

    const input = await screen.findByRole('searchbox', { name: 'Buscar paciente na agenda de Dra. Maria Teles' });
    await userEvent.type(input, 'ca');
    expect(screen.getByText('Digite pelo menos 3 letras do nome.')).toBeInTheDocument();
    await userEvent.type(input, 'rlos');

    const results = await screen.findByRole('region', { name: 'Resultado da busca na agenda' });
    const upcoming = await within(results).findByRole('region', { name: 'Próximos' });
    expect(within(results).getByRole('region', { name: 'Anteriores' })).toHaveTextContent('Quarta-feira, 25/11/2026, 13:00–14:00 · Atendido');
    expect(new URL(requestsTo(fake.requests, 'GET', `/agendas/${MARIA.id}/appointments`).at(-1)!.url).searchParams.get('q')).toBe('carlos');

    await userEvent.click(within(upcoming).getByRole('button', { name: /Carlos Eduardo Nunes/ }));

    expect(screen.getByRole('button', { name: 'Dia' })).toHaveAttribute('aria-pressed', 'true');
    expect(await screen.findByRole('complementary', { name: 'Detalhes do agendamento' })).toHaveTextContent('Carlos Eduardo Nunes');
    expect(screen.queryByRole('region', { name: 'Resultado da busca na agenda' })).not.toBeInTheDocument();
  });

  it('RN-AGE-045: says when nothing is found', async () => {
    renderAgenda({ saved: WEEK, handlers: { [`GET /agendas/${MARIA.id}/appointments`]: () => Response.json({ data: { upcoming: [], past: [] } }) } });

    await userEvent.type(await screen.findByRole('searchbox', { name: /Buscar paciente/ }), 'zzz');

    expect(await screen.findByText('Nenhum agendamento de paciente com esse nome nesta agenda.')).toBeInTheDocument();
  });
});

describe('RN-AGE-051: released time and the waitlist', () => {
  it('RN-AGE-051: a released time shows how many requests match; a click lists them first, the oldest first', async () => {
    const fake = renderAgenda();

    const released = await screen.findByRole('button', { name: 'Dr. Rafael Couto, horário liberado das 14:00 às 15:00, 2 pedidos da lista de espera combinam' });
    await userEvent.click(released);

    const panel = await screen.findByRole('complementary', { name: 'Lista de espera' });
    const matching = await within(panel).findByRole('list', { name: 'Pedidos que combinam' });
    expect(within(panel).getByText('Horário liberado: Qua, 09 de dezembro, 14:00–15:00')).toBeInTheDocument();
    expect(within(panel).getByText('Combinam com este horário (2)')).toBeInTheDocument();
    expect(within(matching).getAllByRole('listitem', { name: /./ }).map((item) => item.getAttribute('aria-label'))).toEqual(['Joana Ribeiro', 'Rui Takahashi']);
    expect(within(within(matching).getByRole('listitem', { name: 'Rui Takahashi' })).getByRole('list', { name: 'O que o paciente pediu' })).toHaveTextContent('Dr. Rafael CoutoQua, SexTardeaté 20/12/2026');
    expect(within(panel).getByRole('list', { name: 'Outros pedidos' })).toHaveTextContent('Carlos Eduardo Nunes');
    expect(within(panel).getByText('Ninguém é avisado automaticamente: ligue para o paciente antes de agendar.')).toBeInTheDocument();
    const query = new URL(requestsTo(fake.requests, 'GET', `/agendas/${RAFAEL}/waitlist-matches`)[0]!.url).searchParams;
    expect([query.get('date'), query.get('start'), query.get('end')]).toEqual([TODAY, '14:00', '15:00']);
  });

  it('RN-AGE-052: booking from a match fills the patient and the time and closes the request as fitted', async () => {
    const fake = renderAgenda({
      handlers: { [`POST /agendas/${RAFAEL}/appointments`]: async (request) => Response.json({ data: appointmentOf(CARLOS_LATER, TODAY, (await bodyOf(request)) as Record<string, unknown>) }, { status: 201 }) },
    });

    await userEvent.click(await screen.findByRole('button', { name: /horário liberado das 14:00/ }));
    const panel = await screen.findByRole('complementary', { name: 'Lista de espera' });
    const joana = await within(panel).findByRole('listitem', { name: 'Joana Ribeiro' });
    await userEvent.click(within(joana).getByRole('button', { name: 'Agendar às 14:00' }));

    const dialog = await screen.findByRole('dialog', { name: 'Agendar da lista de espera' });
    await within(dialog).findAllByRole('option', { name: '14:00' });
    expect(within(dialog).getByLabelText('Início')).toHaveDisplayValue('14:00');
    expect(within(dialog).getByLabelText('Fim')).toHaveDisplayValue('15:00');
    expect(within(dialog).getByText('Joana Ribeiro')).toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: 'Trocar paciente' })).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('radiogroup', { name: 'Tipo de registro' })).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('switch', { name: /Repetir/ })).not.toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await screen.findByText('Joana Ribeiro: atendimento agendado. O pedido saiu da lista de espera como Encaixado.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${RAFAEL}/appointments`)[0])).toEqual({
      kind: 'treatment',
      date: TODAY,
      start: '14:00',
      end: '15:00',
      patient_id: JOANA.patient_id,
      note: null,
      confirmations: [],
      waitlist_request_id: JOANA.id,
    });
  });

  it('RN-AGE-052: a request already out of the list is refused with its message', async () => {
    renderAgenda({
      handlers: {
        [`POST /agendas/${RAFAEL}/appointments`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [{ field: 'waitlist_request_id', code: 'WAITLIST_REQUEST_CLOSED', message: 'Este pedido já saiu da lista de espera.' }]),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: /horário liberado das 14:00/ }));
    const joana = await within(await screen.findByRole('complementary', { name: 'Lista de espera' })).findByRole('listitem', { name: 'Joana Ribeiro' });
    await userEvent.click(within(joana).getByRole('button', { name: 'Agendar às 14:00' }));
    const dialog = await screen.findByRole('dialog', { name: 'Agendar da lista de espera' });
    await within(dialog).findAllByRole('option', { name: '14:00' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await within(dialog).findByText('Este pedido já saiu da lista de espera.')).toBeInTheDocument();
  });

  it('RN-AGE-052: a request is closed by hand and stays in the history', async () => {
    const fake = renderAgenda({ saved: WEEK, handlers: { [`POST /waitlist/${RUI.id}/close`]: () => Response.json({ data: { ...RUI, status: 'closed' } }) } });

    await userEvent.click(await screen.findByRole('button', { name: /Lista de espera/ }));
    const panel = await screen.findByRole('complementary', { name: 'Lista de espera' });
    expect(within(panel).getByText('3 pedidos')).toBeInTheDocument();
    const rui = await within(panel).findByRole('listitem', { name: 'Rui Takahashi' });
    await userEvent.click(within(rui).getByRole('button', { name: 'Encerrar pedido' }));

    expect(await screen.findByText('Pedido de Rui Takahashi encerrado. Ele continua no histórico do paciente.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/waitlist/${RUI.id}/close`)[0])).toEqual({ version: 3 });
  });

  it('RN-AGE-048: without schedule.manage, the list and the released time are only seen', async () => {
    renderAgenda({ keys: [] });

    await userEvent.click(await screen.findByRole('button', { name: /horário liberado das 14:00/ }));
    const panel = await screen.findByRole('complementary', { name: 'Lista de espera' });
    await within(panel).findByRole('list', { name: 'Pedidos que combinam' });

    expect(within(panel).queryByRole('button', { name: /Agendar/ })).not.toBeInTheDocument();
    expect(within(panel).queryByRole('button', { name: /Novo pedido/ })).not.toBeInTheDocument();
    expect(within(panel).queryByRole('button', { name: 'Encerrar pedido' })).not.toBeInTheDocument();
  });
});

describe('RN-AGE-050: requests of the waitlist', () => {
  it('RN-AGE-050: a new request takes the patient, the professional or any, days, shift, limit and note', async () => {
    const fake = renderAgenda({
      saved: WEEK,
      waitlist: [],
      handlers: {
        'GET /patients/autocomplete': () => Response.json({ data: [{ patient_id: CARLOS.patient_id, name: 'Carlos Eduardo Nunes', masked_cpf: null, mobile: null, birth_date: null, age: null, registered_at: '2026-01-10T12:00:00Z' }] }),
        'POST /waitlist': async (request) => Response.json({ data: { ...CARLOS, ...((await bodyOf(request)) as object) } }, { status: 201 }),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: /Lista de espera/ }));
    const panel = await screen.findByRole('complementary', { name: 'Lista de espera' });
    expect(await within(panel).findByText('Nenhum pedido na lista.')).toBeInTheDocument();
    await userEvent.click(within(panel).getByRole('button', { name: '+ Novo pedido' }));

    const dialog = await screen.findByRole('dialog', { name: 'Novo pedido na lista de espera' });
    await userEvent.type(within(dialog).getByRole('combobox', { name: 'Paciente' }), 'carl');
    await userEvent.click(await within(dialog).findByRole('option', { name: /Carlos Eduardo Nunes/ }));
    await userEvent.selectOptions(within(dialog).getByLabelText('Profissional'), 'Dra. Maria Teles');
    const days = within(dialog).getByRole('group', { name: /Dias preferidos/ });
    await userEvent.click(within(days).getByRole('button', { name: 'Sex' }));
    await userEvent.click(within(days).getByRole('button', { name: 'Seg' }));
    await userEvent.click(within(within(dialog).getByRole('group', { name: 'Turno' })).getByRole('button', { name: 'Manhã (até 12:00)' }));
    fireEvent.change(within(dialog).getByLabelText(/Data limite/), { target: { value: '2026-12-31' } });
    await userEvent.type(within(dialog).getByLabelText(/Observação/), 'Prefere cedo.');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Adicionar à lista' }));

    expect(await screen.findByText('Carlos Eduardo Nunes entrou na lista de espera.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', '/waitlist')[0])).toEqual({
      patient_id: CARLOS.patient_id,
      professional_id: MARIA.id,
      weekdays: [1, 5],
      shift: 'morning',
      until: '2026-12-31',
      note: 'Prefere cedo.',
    });
  });

  it('RN-AGE-050: each violation shows in its field', async () => {
    renderAgenda({
      saved: WEEK,
      waitlist: [],
      handlers: {
        'POST /waitlist': () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [
            { field: 'patient_id', code: 'PATIENT_REQUIRED', message: 'Escolha o paciente.' },
            { field: 'until', code: 'WAITLIST_UNTIL_IN_PAST', message: 'A data limite é hoje ou uma data futura.' },
          ]),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: /Lista de espera/ }));
    await userEvent.click(await within(await screen.findByRole('complementary', { name: 'Lista de espera' })).findByRole('button', { name: '+ Novo pedido' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo pedido na lista de espera' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Adicionar à lista' }));

    expect(await within(dialog).findByText('Escolha o paciente.')).toBeInTheDocument();
    expect(within(dialog).getByText('A data limite é hoje ou uma data futura.')).toBeInTheDocument();
  });

  it('RN-AGE-050: editing keeps the patient and sends the version seen', async () => {
    const fake = renderAgenda({ saved: WEEK, handlers: { [`PUT /waitlist/${RUI.id}`]: async (request) => Response.json({ data: { ...RUI, ...((await bodyOf(request)) as object) } }) } });

    await userEvent.click(await screen.findByRole('button', { name: /Lista de espera/ }));
    const rui = await within(await screen.findByRole('complementary', { name: 'Lista de espera' })).findByRole('listitem', { name: 'Rui Takahashi' });
    await userEvent.click(within(rui).getByRole('button', { name: 'Editar' }));

    const dialog = await screen.findByRole('dialog', { name: 'Editar pedido da lista de espera' });
    expect(within(dialog).queryByRole('combobox', { name: 'Paciente' })).not.toBeInTheDocument();
    expect(within(within(dialog).getByRole('group', { name: /Dias preferidos/ })).getByRole('button', { name: 'Qua' })).toHaveAttribute('aria-pressed', 'true');
    await userEvent.selectOptions(within(dialog).getByLabelText('Profissional'), 'Qualquer profissional');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar pedido' }));

    expect(await screen.findByText('Pedido de Rui Takahashi atualizado.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/waitlist/${RUI.id}`)[0])).toEqual({
      professional_id: null,
      weekdays: [3, 5],
      shift: 'afternoon',
      until: '2026-12-20',
      note: 'Trabalha de manhã.',
      version: 3,
    });
  });

  it('RN-AGE-052: "Agendar" from a request opens the form with its patient, on the agenda it asked for', async () => {
    renderAgenda({ saved: WEEK });

    await userEvent.click(await screen.findByRole('button', { name: /Lista de espera/ }));
    const rui = await within(await screen.findByRole('complementary', { name: 'Lista de espera' })).findByRole('listitem', { name: 'Rui Takahashi' });
    await userEvent.click(within(rui).getByRole('button', { name: 'Agendar' }));

    const dialog = await screen.findByRole('dialog', { name: 'Agendar da lista de espera' });
    expect(within(dialog).getByLabelText('Profissional')).toHaveDisplayValue('Dr. Rafael Couto');
    expect(within(dialog).getByText('Rui Takahashi')).toBeInTheDocument();
  });
});
