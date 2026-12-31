import type { AgendaDay, AgendaPreferences, Appointment } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { appointmentOf, CARLOS_LATER, day, ELISA_CANCELLED, MARIA_AGENDA, MARIANA_NOW, NOW, RAFAEL_AGENDA, TODAY, week } from './agendaFixtures';
import { MARIANA_RECORD } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

/** Every agenda key of the titular. */
const AGENDA_KEYS = ['schedule.manage', 'schedule.configure'];

const NO_PREFERENCES: AgendaPreferences = { view: 'week', date: null, professional_id: null, side_by_side: [] };

function renderAgenda({ path = '/agenda', handlers = {}, keys = AGENDA_KEYS, user = MARIA, saved = NO_PREFERENCES, days = week() }: { path?: string; handlers?: Handlers; keys?: string[]; user?: typeof MARIA; saved?: AgendaPreferences; days?: AgendaDay[] } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_AGENDA, RAFAEL_AGENDA] }),
    'GET /agenda-preferences': () => Response.json({ data: saved }),
    'PUT /agenda-preferences': async (request) => Response.json({ data: await bodyOf(request) }),
    [`GET /agendas/${MARIA.id}/days`]: (request) => {
      const query = new URL(request.url).searchParams;
      const from = query.get('from') ?? '';
      const to = query.get('to') ?? '';

      return Response.json({ data: { today: TODAY, professional_id: MARIA.id, days: days.filter((item) => item.date >= from && item.date <= to) } });
    },
    [`GET /agendas/${RAFAEL_AGENDA.user_id}/days`]: () => Response.json({ data: { today: TODAY, professional_id: RAFAEL_AGENDA.user_id, days: [day('2026-12-07'), day('2026-12-08')] } }),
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

describe('RN-AGE-041: week and day of one agenda', () => {
  it('RN-AGE-041: opens on the week of today, from Monday, with only the days of attendance', async () => {
    const fake = renderAgenda();

    const grid = await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });
    expect(within(grid).getByText('Qua · hoje')).toBeInTheDocument();
    expect(within(grid).getByText('Sáb')).toBeInTheDocument();
    expect(within(grid).queryByText('Dom')).not.toBeInTheDocument();
    expect(screen.getByText('Dra. Maria Teles · semana de 07 a 13 de dezembro de 2026')).toBeInTheDocument();
    const query = new URL(requestsTo(fake.requests, 'GET', `/agendas/${MARIA.id}/days`)[0]!.url).searchParams;
    expect([query.get('from'), query.get('to')]).toEqual(['2026-12-07', '2026-12-13']);
    expect(within(screen.getByRole('navigation', { name: 'Menu principal' })).getByRole('link', { name: 'Agenda' })).toHaveAttribute('aria-current', 'page');
  });

  it('RN-AGE-044: shows the patient and the status, the commitment, the blocks with reason and the cancelled struck through', async () => {
    renderAgenda();

    const grid = await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });
    expect(within(grid).getByRole('button', { name: 'Mariana Lopes, Qua, 09 de dezembro, 10:00 a 11:00, Confirmado' })).toBeInTheDocument();
    expect(within(grid).getByRole('button', { name: 'Reunião da equipe, Ter, 08 de dezembro, 11:00 a 12:00, compromisso, Agendado' })).toBeInTheDocument();
    expect(within(grid).getByRole('note', { name: 'Qui, 10 de dezembro, bloqueio das 14:00 às 17:00: Curso de implante' })).toBeInTheDocument();
    expect(within(grid).getByRole('note', { name: 'Seg, 07 de dezembro, bloqueio semanal das 12:00 às 13:00' })).toBeInTheDocument();
    const cancelled = within(grid).getByRole('button', { name: 'Elisa Prado, Qua, 09 de dezembro, 08:00 a 09:00, Cancelado' });
    expect(within(cancelled).getByText('Elisa Prado').parentElement).toHaveClass('line-through');
  });

  it('RN-AGE-040: a holiday shows its name in the header of the day', async () => {
    const days = week();
    days[4] = day('2026-12-11', { closed: true, holidays: [{ name: 'Recesso da clínica', source: 'clinic', blocks_agenda: true }] });
    renderAgenda({ days });

    expect(await screen.findByText('Recesso da clínica · fechado')).toBeInTheDocument();
  });

  it('RN-AGE-041: the arrows move by week, the day view shows one day, and "Hoje" comes back', async () => {
    const fake = renderAgenda();
    await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });

    await userEvent.click(screen.getByRole('button', { name: 'Próxima semana' }));
    await userEvent.click(screen.getByRole('button', { name: 'Dia' }));
    expect(await screen.findByText('Dra. Maria Teles · Seg, 14 de dezembro')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Hoje' }));
    expect(await screen.findByText('Dra. Maria Teles · Qua, 09 de dezembro')).toBeInTheDocument();

    const ranges = requestsTo(fake.requests, 'GET', `/agendas/${MARIA.id}/days`).map((request) => {
      const query = new URL(request.url).searchParams;

      return `${query.get('from')}..${query.get('to')}`;
    });
    expect(ranges).toEqual(['2026-12-07..2026-12-13', '2026-12-14..2026-12-20', '2026-12-14..2026-12-14', '2026-12-09..2026-12-09']);
  });
});

describe('RN-AGE-042: the choices are kept on the server', () => {
  it('RN-AGE-042: opens on the saved view, day and professional', async () => {
    renderAgenda({ saved: { view: 'day', date: '2026-12-08', professional_id: RAFAEL_AGENDA.user_id, side_by_side: [] } });

    expect(await screen.findByText('Dr. Rafael Couto · Ter, 08 de dezembro')).toBeInTheDocument();
    expect(screen.getByRole('combobox', { name: 'Profissional' })).toHaveValue(RAFAEL_AGENDA.user_id);
  });

  it('RN-REL-001: a link opens the day of a professional over the saved choices, without saving it', async () => {
    const fake = renderAgenda({
      path: `/agenda?dia=hoje&profissional=${RAFAEL_AGENDA.user_id}`,
      saved: { view: 'side_by_side', date: '2026-12-01', professional_id: MARIA.id, side_by_side: [] },
    });

    expect(await screen.findByText('Dr. Rafael Couto · Qua, 09 de dezembro')).toBeInTheDocument();
    expect(requestsTo(fake.requests, 'PUT', '/agenda-preferences')).toHaveLength(0);
  });

  it('RN-REL-001: a link to today keeps the saved view and professional', async () => {
    renderAgenda({ path: '/agenda?dia=hoje', saved: { view: 'day', date: '2026-12-01', professional_id: RAFAEL_AGENDA.user_id, side_by_side: [] } });

    expect(await screen.findByText('Dr. Rafael Couto · Qua, 09 de dezembro')).toBeInTheDocument();
  });

  it('RN-AGE-042: each change sends the whole state, keeping the side-by-side choice', async () => {
    const fake = renderAgenda({ saved: { ...NO_PREFERENCES, side_by_side: [RAFAEL_AGENDA.user_id] } });
    await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Profissional' }), RAFAEL_AGENDA.user_id);
    await userEvent.click(screen.getByRole('button', { name: 'Dia' }));

    const saved = await Promise.all(requestsTo(fake.requests, 'PUT', '/agenda-preferences').map((request) => bodyOf(request)));
    expect(saved).toEqual([
      { view: 'week', date: TODAY, professional_id: RAFAEL_AGENDA.user_id, side_by_side: [RAFAEL_AGENDA.user_id] },
      { view: 'day', date: TODAY, professional_id: RAFAEL_AGENDA.user_id, side_by_side: [RAFAEL_AGENDA.user_id] },
    ]);
  });
});

describe('D-066: cards, now and next', () => {
  it('D-066: the cards count the treatments of the week and highlight one status on the grid', async () => {
    renderAgenda();

    const cards = await screen.findByRole('group', { name: 'Destacar na agenda por situação' });
    expect(within(cards).getByRole('button', { name: /^Todos os atendimentos: 4 ·/ })).toHaveAttribute('aria-pressed', 'true');
    expect(within(cards).getByRole('button', { name: /^A confirmar: 1 ·/ })).toBeInTheDocument();
    expect(within(cards).getByRole('button', { name: /^Faltas e cancelamentos: 1 ·/ })).toBeInTheDocument();

    await userEvent.click(within(cards).getByRole('button', { name: /^Confirmados: 1 ·/ }));
    expect(within(cards).getByRole('button', { name: /^Confirmados: 1 ·/ })).toHaveAttribute('aria-pressed', 'true');
    const dimmed = screen.getByRole('button', { name: /^Carlos Eduardo Nunes/ });
    expect(dimmed).toHaveStyle({ background: '#F7F9FA' });
  });

  it('D-066: shows who is being attended now and marks attended with the version seen', async () => {
    const fake = renderAgenda({
      handlers: {
        [`PUT /appointments/${MARIANA_NOW.id}/status`]: () => Response.json({ data: appointmentOf(MARIANA_NOW, TODAY, { status: 'attended', version: 2 }) }),
        [`GET /appointments/${MARIANA_NOW.id}`]: () => Response.json({ data: appointmentOf(MARIANA_NOW, TODAY) }),
      },
    });

    const banner = await screen.findByText('Em atendimento agora: Mariana Lopes, 10:00–11:00');
    expect(screen.getByText('Confirmado. Quando terminar, marque como atendido. Depois: Carlos Eduardo Nunes às 13:00.')).toBeInTheDocument();
    await userEvent.click(within(banner.closest('[role="status"]') as HTMLElement).getByRole('button', { name: 'Marcar atendido' }));

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'PUT', `/appointments/${MARIANA_NOW.id}/status`)).toHaveLength(1));
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${MARIANA_NOW.id}/status`)[0])).toEqual({ version: 1, status: 'attended' });
  });

  it('D-066: before the first patient it shows the next one and whether the reminder was done', async () => {
    vi.setSystemTime(new Date('2026-12-09T11:30:00Z'));
    renderAgenda();

    expect(await screen.findByText('Próximo: Mariana Lopes às 10:00')).toBeInTheDocument();
    expect(screen.getByText('Confirmado · lembrete feito')).toBeInTheDocument();
  });
});

describe('RN-AGE-030: the details of an appointment', () => {
  const details = (overrides: Partial<Appointment> = {}) => appointmentOf(CARLOS_LATER, TODAY, overrides);

  it('RN-AGE-034: shows the status, the history with names and the note', async () => {
    renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () =>
          Response.json({
            data: details({
              note: 'Paciente pediu para ser avisado se vagar horário mais cedo.',
              status_history: [{ from: 'scheduled', to: 'confirmed', changed_by: JULIANA.id, changed_at: '2026-12-08T13:20:00Z', reason: null }],
              status: 'confirmed',
              people: { [JULIANA.id]: 'Juliana Prado' },
            }),
          }),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));

    const panel = await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });
    expect(await within(panel).findByText('Confirmado por Juliana Prado em 08/12/2026 às 10:20')).toBeInTheDocument();
    expect(within(panel).getByRole('heading', { name: 'Carlos Eduardo Nunes' })).toBeInTheDocument();
    expect(within(panel).getByText('Quarta-feira, 09/12/2026 · 13:00–14:00')).toBeInTheDocument();
    expect(within(panel).getByRole('textbox', { name: 'Observação' })).toHaveValue('Paciente pediu para ser avisado se vagar horário mais cedo.');
    expect(within(panel).getByRole('link', { name: 'Abrir ficha' })).toHaveAttribute('href', `/pacientes/${CARLOS_LATER.patient_id}`);
  });

  it('RN-AGE-030: offers the changes of the table; falta and atendido wait for the start', async () => {
    const fake = renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: details() }),
        [`PUT /appointments/${CARLOS_LATER.id}/status`]: () => Response.json({ data: details({ status: 'confirmed', version: 2 }) }),
      },
    });
    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));
    const panel = await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });

    expect(await within(panel).findByRole('button', { name: 'Confirmar' })).toBeEnabled();
    expect(within(panel).getByRole('button', { name: 'Marcar falta' })).toBeDisabled();
    expect(within(panel).getByRole('button', { name: 'Marcar atendido' })).toBeDisabled();
    expect(within(panel).getByText('Marcar falta e Marcar atendido ficam disponíveis a partir das 13:00 de 09/12/2026.')).toBeInTheDocument();

    await userEvent.click(within(panel).getByRole('button', { name: 'Confirmar' }));

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/status`)).toHaveLength(1));
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/status`)[0])).toEqual({ version: 1, status: 'confirmed', reason: null });
  });

  it('RN-AGE-031: the reminder is a switch that does not change the status', async () => {
    const fake = renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: details() }),
        [`PUT /appointments/${CARLOS_LATER.id}/reminder`]: () => Response.json({ data: details({ version: 2 }) }),
      },
    });
    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));

    const reminder = await screen.findByRole('switch', { name: 'Lembrete feito' });
    expect(reminder).toHaveAttribute('aria-checked', 'false');
    await userEvent.click(reminder);

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/reminder`)).toHaveLength(1));
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/reminder`)[0])).toEqual({ version: 1, done: true });
  });

  describe('RN-AGE-031: the button "Lembrar pelo WhatsApp"', () => {
    const CARLOS_RECORD = { ...MARIANA_RECORD, patient_id: CARLOS_LATER.patient_id ?? '', name: 'Carlos Eduardo Nunes', mobile: '11987654321' as string | null };
    const patientPath = `/patients/${CARLOS_LATER.patient_id}`;
    const openPanel = async ({ item = CARLOS_LATER, appointment = details(), record = CARLOS_RECORD, keys = AGENDA_KEYS }: { item?: typeof CARLOS_LATER; appointment?: Appointment; record?: typeof CARLOS_RECORD; keys?: string[] } = {}) => {
      const fake = renderAgenda({
        keys,
        handlers: {
          [`GET /appointments/${item.id}`]: () => Response.json({ data: appointment }),
          [`GET /patients/${item.patient_id}`]: () => Response.json({ data: record }),
        },
      });
      const grid = await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });
      await userEvent.click(within(grid).getAllByRole('button', { name: new RegExp(`^${item.patient_name}, Qua`) })[0]!);
      await screen.findByRole('textbox', { name: 'Observação' });

      return fake;
    };
    const button = () => screen.queryByRole('link', { name: 'Lembrar pelo WhatsApp' });

    it.each(['scheduled', 'confirmed'] as const)('RN-AGE-031: opens the conversation with the text ready, without marking the reminder (%s)', async (status) => {
      const fake = await openPanel({ appointment: details({ status, note: 'Canal do dente 26' }) });

      const link = await screen.findByRole('link', { name: 'Lembrar pelo WhatsApp' });
      const url = new URL(link.getAttribute('href') ?? '');
      expect(url.origin + url.pathname).toBe('https://wa.me/5511987654321');
      expect(url.searchParams.get('text')).toBe('Olá, Carlos. Aqui é da equipe Clínica Sorriso Vivo. Lembramos da sua consulta em 09/12/2026, às 13:00, com Dra. Maria Teles. Podemos confirmar?');
      expect(link).toHaveAttribute('target', '_blank');
      await userEvent.click(link);
      expect(screen.getByRole('switch', { name: 'Lembrete feito' })).toHaveAttribute('aria-checked', 'false');
      expect(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/reminder`)).toHaveLength(0);
    });

    it('RN-AGE-031: a patient without a mobile has no button', async () => {
      const fake = await openPanel({ record: { ...CARLOS_RECORD, mobile: null } });

      await vi.waitFor(() => expect(requestsTo(fake.requests, 'GET', patientPath)).toHaveLength(1));
      await screen.findByRole('switch', { name: 'Lembrete feito' });
      expect(button()).not.toBeInTheDocument();
    });

    it('RN-AGE-031: an appointment already started has no button', async () => {
      const fake = await openPanel({ item: MARIANA_NOW, appointment: appointmentOf(MARIANA_NOW, TODAY) });

      expect(screen.getByRole('switch', { name: 'Lembrete feito' })).toBeInTheDocument();
      expect(button()).not.toBeInTheDocument();
      expect(requestsTo(fake.requests, 'GET', `/patients/${MARIANA_NOW.patient_id}`)).toHaveLength(0);
    });

    it('RN-AGE-031: a cancelled appointment has no button', async () => {
      const fake = await openPanel({ appointment: details({ status: 'cancelled' }) });

      expect(button()).not.toBeInTheDocument();
      expect(requestsTo(fake.requests, 'GET', patientPath)).toHaveLength(0);
    });

    it('RN-AGE-031: without schedule.manage there is no button', async () => {
      const fake = await openPanel({ keys: [] });

      expect(button()).not.toBeInTheDocument();
      expect(requestsTo(fake.requests, 'GET', patientPath)).toHaveLength(0);
    });
  });

  it('RN-AGE-015: the note is saved on request, empty clears it', async () => {
    const fake = renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: details({ note: 'Trazer exames' }) }),
        [`PUT /appointments/${CARLOS_LATER.id}/note`]: () => Response.json({ data: details({ version: 2 }) }),
      },
    });
    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));

    await userEvent.clear(await screen.findByRole('textbox', { name: 'Observação' }));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar observação' }));

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/note`)).toHaveLength(1));
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/note`)[0])).toEqual({ version: 1, note: null });
  });

  it('RN-AGE-030: a cancelled one only goes back to Agendado', async () => {
    renderAgenda({ handlers: { [`GET /appointments/${ELISA_CANCELLED.id}`]: () => Response.json({ data: appointmentOf(ELISA_CANCELLED, TODAY) }) } });
    await userEvent.click(await screen.findByRole('button', { name: /^Elisa Prado/ }));

    const panel = await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });
    expect(await within(panel).findByRole('button', { name: 'Voltar para Agendado' })).toBeEnabled();
    expect(within(panel).queryByRole('button', { name: 'Confirmar' })).not.toBeInTheDocument();
    expect(within(panel).getByText('Só volta para Agendado se o horário continuar livre.')).toBeInTheDocument();
    expect(within(panel).queryByRole('switch')).not.toBeInTheDocument();
  });

  it('ADR-0002: a change the server refuses shows its message', async () => {
    renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: details() }),
        [`PUT /appointments/${CARLOS_LATER.id}/status`]: () => problem(409, 'VERSION_CONFLICT', 'Outra pessoa alterou este agendamento. Recarregue e tente de novo.'),
      },
    });
    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));
    await userEvent.click(await screen.findByRole('button', { name: 'Confirmar' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Outra pessoa alterou este agendamento. Recarregue e tente de novo.');
  });

  it('RN-AGE-048: without schedule.manage the details are read only', async () => {
    renderAgenda({
      keys: [],
      user: JULIANA,
      handlers: { [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: details({ note: 'Trazer exames' }) }) },
    });
    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));

    const panel = await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });
    expect(await within(panel).findByRole('textbox', { name: 'Observação' })).toHaveAttribute('readonly');
    expect(within(panel).queryByRole('button', { name: 'Confirmar' })).not.toBeInTheDocument();
    expect(within(panel).getByRole('switch', { name: 'Lembrete feito' })).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Marcar atendido' })).not.toBeInTheDocument();
  });

  it('RN-PRO-011: the card of a patient with anamnesis alerts shows the mark, and the details list them (D-076)', async () => {
    renderAgenda({
      handlers: {
        [`GET /agendas/${MARIA.id}/days`]: () => Response.json({ data: { today: TODAY, professional_id: MARIA.id, days: week(), patient_alerts: { [MARIANA_NOW.patient_id ?? '']: ['Alergia: penicilina', 'Gravidez'] } } }),
        [`GET /appointments/${MARIANA_NOW.id}`]: () => Response.json({ data: appointmentOf(MARIANA_NOW, TODAY, { patient_alerts: ['Alergia: penicilina', 'Gravidez'] }) }),
      },
    });

    const grid = await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });
    const card = within(grid).getByRole('button', { name: 'Mariana Lopes, Qua, 09 de dezembro, 10:00 a 11:00, Confirmado, alertas: Alergia: penicilina, Gravidez' });
    expect(within(card).getByTestId('patient-alert')).toBeInTheDocument();
    expect(within(grid).queryAllByTestId('patient-alert')).toHaveLength(week().flatMap((item) => item.appointments).filter((item) => item.patient_id === MARIANA_NOW.patient_id).length);
    await userEvent.click(card);

    const list = await within(await screen.findByRole('complementary', { name: 'Detalhes do agendamento' })).findByRole('list', { name: 'Alertas da anamnese' });
    expect(within(list).getAllByRole('listitem').map((item) => item.textContent)).toEqual(['Alergia: penicilina', 'Gravidez']);
  });

  it('D-081: without clinical.view the agenda has no alerts', async () => {
    renderAgenda({ handlers: { [`GET /appointments/${MARIANA_NOW.id}`]: () => Response.json({ data: appointmentOf(MARIANA_NOW, TODAY, { patient_alerts: null }) }) } });

    const grid = await screen.findByRole('group', { name: 'Agenda de Dra. Maria Teles' });
    expect(within(grid).queryAllByTestId('patient-alert')).toHaveLength(0);
    await userEvent.click(within(grid).getByRole('button', { name: 'Mariana Lopes, Qua, 09 de dezembro, 10:00 a 11:00, Confirmado' }));
    await screen.findByRole('complementary', { name: 'Detalhes do agendamento' });
    expect(screen.queryByRole('list', { name: 'Alertas da anamnese' })).not.toBeInTheDocument();
  });
});
