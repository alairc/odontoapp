import type { AgendaDay, PatientSummary, SeriesPreview } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { appointmentOf, CARLOS_LATER, MARIA_AGENDA, NOW, RAFAEL_AGENDA, TODAY, week } from './agendaFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const MANAGE_ONLY = ['schedule.manage'];
const AGENDA_KEYS = ['schedule.manage', 'schedule.configure'];
const THURSDAY = '2026-12-10';

const MARIANA: PatientSummary = {
  patient_id: '0193b4c2-0000-7000-8000-0000000000p1',
  name: 'Mariana Lopes',
  masked_cpf: null,
  mobile: null,
  birth_date: '1988-03-14',
  age: 38,
  registered_at: '2026-01-10T12:00:00Z',
};

function renderAgenda({ handlers = {}, keys = AGENDA_KEYS, days = week() }: { handlers?: Handlers; keys?: string[]; days?: AgendaDay[] } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_AGENDA, RAFAEL_AGENDA] }),
    'GET /agenda-preferences': () => Response.json({ data: { view: 'week', date: null, professional_id: null, side_by_side: [] } }),
    'PUT /agenda-preferences': async (request) => Response.json({ data: await bodyOf(request) }),
    'GET /patients/autocomplete': () => Response.json({ data: [MARIANA] }),
    [`GET /agendas/${MARIA.id}/days`]: (request) => {
      const query = new URL(request.url).searchParams;
      const from = query.get('from') ?? '';
      const to = query.get('to') ?? '';

      return Response.json({ data: { today: TODAY, professional_id: MARIA.id, days: days.filter((item) => item.date >= from && item.date <= to) } });
    },
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/agenda'] })} api={fake.api} />);

  return fake;
}

const requestsTo = (requests: Request[], method: string, path: string) => requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

/** A click on the grid at a time: the grid starts at 08:00 and 30 minutes are 34 px. */
async function clickGridAt(date: string, time: string) {
  const column = await screen.findByTestId(`grid-column-${date}`);
  const [hours = 0, minutes = 0] = time.split(':').map(Number);
  fireEvent.click(column, { clientY: (hours * 60 + minutes - 8 * 60) * (34 / 30) + 1 });

  const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
  await within(dialog).findAllByRole('option', { name: time });

  return dialog;
}

async function choosePatient(dialog: HTMLElement) {
  await userEvent.type(within(dialog).getByRole('combobox', { name: 'Paciente' }), 'mari');
  await userEvent.click(await within(dialog).findByRole('option', { name: /Mariana Lopes/ }));
}

const created = (body: Record<string, unknown>) => Response.json({ data: appointmentOf(CARLOS_LATER, THURSDAY, body) }, { status: 201 });

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-AGE-010: new treatment', () => {
  it('RN-AGE-010: a click on a free time opens the form there; the treatment is booked with the patient chosen', async () => {
    const fake = renderAgenda({ handlers: { [`POST /agendas/${MARIA.id}/appointments`]: async (request) => created((await bodyOf(request)) as Record<string, unknown>) } });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    expect(dialog).toHaveTextContent('Dra. Maria Teles · quinta-feira, 10/12/2026');
    expect(within(dialog).getByLabelText('Início')).toHaveDisplayValue('09:30');
    expect(within(dialog).getByLabelText('Fim')).toHaveDisplayValue('10:00');
    expect(within(dialog).getByRole('list', { name: 'Ocupado' })).toHaveTextContent('14:00–17:00Curso de implante (bloqueio)');
    expect(within(dialog).getByRole('list', { name: 'Livre' })).toHaveTextContent('08:00–12:00');

    await choosePatient(dialog);
    expect(within(dialog).getByText('nasc. 14/03/1988')).toBeInTheDocument();
    await userEvent.selectOptions(within(dialog).getByLabelText('Fim'), '11:00');
    await userEvent.type(within(dialog).getByLabelText(/Observação/), 'Trazer exames');
    expect(within(dialog).getByText('Mariana Lopes · qui 10/12 · 09:30–11:00')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await screen.findByText('Atendimento agendado.')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointments`)[0])).toEqual({
      kind: 'treatment',
      date: THURSDAY,
      start: '09:30',
      end: '11:00',
      patient_id: MARIANA.patient_id,
      note: 'Trazer exames',
      confirmations: [],
    });
  });

  it('RN-AGE-003: taken and blocked times are not offered; a click on them opens nothing', async () => {
    renderAgenda();

    fireEvent.click(await screen.findByTestId(`grid-column-${THURSDAY}`), { clientY: (14 * 60 + 30 - 8 * 60) * (34 / 30) + 1 });
    fireEvent.click(screen.getByTestId(`grid-column-${THURSDAY}`), { clientY: (12 * 60 - 8 * 60) * (34 / 30) + 1 });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Novo agendamento' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
    await within(dialog).findAllByRole('option', { name: '08:00' });
    expect(within(dialog).getByLabelText('Data')).toHaveValue(TODAY);
    const starts = within(within(dialog).getByLabelText('Início')).getAllByRole('option').map((option) => option.textContent);
    expect(starts).toContain('08:00');
    expect(starts).not.toContain('10:00');
    expect(starts).not.toContain('12:00');
    expect(starts).not.toContain('13:30');
  });

  it('RN-AGE-016: a warning is shown and confirmed by its code before booking (T-164)', async () => {
    let calls = 0;
    const fake = renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/appointments`]: async (request) => {
          calls += 1;
          const body = (await bodyOf(request)) as { confirmations: string[] };

          return body.confirmations.includes('PATIENT_DOUBLE_BOOKED')
            ? created(body)
            : Response.json(
                {
                  type: 'about:blank',
                  title: 'Confirme os avisos para continuar.',
                  status: 422,
                  detail: 'Confirme os avisos para continuar.',
                  code: 'CONFIRMATION_REQUIRED',
                  violations: [],
                  reasons: [
                    {
                      code: 'PATIENT_DOUBLE_BOOKED',
                      message: 'O paciente já tem atendimento neste horário em outra agenda.',
                      appointment_id: '0193b4c2-0000-7000-8000-0000000a9999',
                      professional_id: RAFAEL_AGENDA.user_id,
                      date: THURSDAY,
                      start: '09:30',
                      end: '10:00',
                    },
                  ],
                  correlation_id: null,
                },
                { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
              );
        },
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await choosePatient(dialog);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await within(dialog).findByText('Mariana Lopes já tem atendimento nesse horário')).toBeInTheDocument();
    expect(within(dialog).getByText('Com Dr. Rafael Couto, 10/12/2026, 09:30–10:00. Se for um atendimento conjunto, confirme.')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar mesmo assim' }));

    expect(await screen.findByText('Atendimento agendado.')).toBeInTheDocument();
    expect(calls).toBe(2);
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointments`)[1])).toMatchObject({ confirmations: ['PATIENT_DOUBLE_BOOKED'] });
  });

  it('RN-AGE-010: a refused time shows every reason with its day and times', async () => {
    renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/appointments`]: () =>
          Response.json(
            {
              type: 'about:blank',
              title: 'Já existe um agendamento neste horário.',
              status: 422,
              detail: 'Já existe um agendamento neste horário.',
              code: 'APPOINTMENT_CONFLICT',
              violations: [],
              reasons: [{ code: 'APPOINTMENT_CONFLICT', message: 'Já existe um agendamento neste horário.', appointment_id: 'x', professional_id: MARIA.id, date: THURSDAY, start: '09:30', end: '10:00' }],
              correlation_id: null,
            },
            { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
          ),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await choosePatient(dialog);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    const alert = await within(dialog).findByRole('alert');
    expect(alert).toHaveTextContent('Já existe um agendamento neste horário. (10/12/2026, 09:30–10:00, com Dra. Maria Teles)');
    expect(within(dialog).getByRole('button', { name: 'Agendar' })).toBeEnabled();
  });

  it('ADR-0002: a missing patient comes back as the error of the field', async () => {
    renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/appointments`]: () => problem(422, 'VALIDATION_FAILED', 'Confira os campos.', [{ field: 'patient_id', code: 'PATIENT_REQUIRED', message: 'Escolha o paciente.' }]),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await within(dialog).findByText('Escolha o paciente.')).toBeInTheDocument();
    expect(within(dialog).getByRole('combobox', { name: 'Paciente' })).toHaveAttribute('aria-invalid', 'true');
  });
});

describe('RN-PAC-002: quick registration of a patient while booking (T-194)', () => {
  const JULIANA_ID = '0193b4c2-0000-7000-8000-0000000000p9';
  const QUICK_KEYS = [...AGENDA_KEYS, 'patients.manage'];

  async function openQuickForm(dialog: HTMLElement, typed: string, name: string) {
    await userEvent.type(within(dialog).getByRole('combobox', { name: 'Paciente' }), typed);
    expect(await within(dialog).findByText('Nenhum paciente encontrado.')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: `Cadastrar “${name}” como novo paciente` }));

    return within(dialog).getByRole('region', { name: 'Cadastro rápido de paciente' });
  }

  it('RN-PAC-002: a name not found opens the quick form with it; the patient registered is chosen for the treatment', async () => {
    const fake = renderAgenda({
      keys: QUICK_KEYS,
      handlers: {
        'GET /patients/autocomplete': () => Response.json({ data: [] }),
        'POST /patients': () => Response.json({ data: { patient_id: JULIANA_ID } }, { status: 201 }),
        [`POST /agendas/${MARIA.id}/appointments`]: async (request) => created((await bodyOf(request)) as Record<string, unknown>),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    const form = await openQuickForm(dialog, '  Juliana   Prado ', 'Juliana Prado');
    expect(within(form).getByLabelText(/Nome completo/)).toHaveValue('Juliana Prado');
    await userEvent.type(within(form).getByLabelText('Celular'), '(11) 91234-5678');
    await userEvent.type(within(form).getByLabelText('Data de nascimento'), '22/08/1979');
    await userEvent.click(within(form).getByRole('button', { name: 'Cadastrar e usar no agendamento' }));

    expect(await within(dialog).findByText('Paciente cadastrado. O resto da ficha pode ser completado depois.')).toBeInTheDocument();
    expect(within(dialog).getByText('nasc. 22/08/1979')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', '/patients')[0])).toEqual({ name: 'Juliana Prado', mobile: '(11) 91234-5678', birth_date: '1979-08-22', cpf: null });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar' }));

    expect(await screen.findByText('Atendimento agendado.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointments`)[0])).toMatchObject({ patient_id: JULIANA_ID });
  });

  it('RN-PAC-003: a CPF already registered shows every broken field and offers the patient who has it', async () => {
    const fake = renderAgenda({
      keys: QUICK_KEYS,
      handlers: {
        'GET /patients/autocomplete': (request) => Response.json({ data: new URL(request.url).searchParams.get('q') === '52998224725' ? [MARIANA] : [] }),
        'POST /patients': () =>
          problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
            { field: 'name', code: 'NAME_TOO_SHORT', message: 'O nome precisa ter pelo menos 5 caracteres.' },
            { field: 'cpf', code: 'PATIENT_CPF_DUPLICATED', message: 'Este CPF já é do paciente Mariana Lopes.' },
          ]),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    const form = await openQuickForm(dialog, 'Bia', 'Bia');
    await userEvent.type(within(form).getByLabelText('CPF'), '529.982.247-25');
    await userEvent.click(within(form).getByRole('button', { name: 'Cadastrar e usar no agendamento' }));

    expect(await within(form).findByText('Não foi possível cadastrar. Corrija 2 campos.')).toBeInTheDocument();
    expect(within(form).getByText('O nome precisa ter pelo menos 5 caracteres.')).toBeInTheDocument();
    expect(within(form).getByText('Este CPF já é do paciente Mariana Lopes.')).toBeInTheDocument();
    await userEvent.click(await within(form).findByRole('button', { name: 'Agendar para Mariana Lopes' }));

    expect(within(dialog).getByText('Mariana Lopes · qui 10/12 · 09:30–10:00')).toBeInTheDocument();
    expect(within(dialog).queryByText(/Paciente cadastrado/)).not.toBeInTheDocument();
    expect(requestsTo(fake.requests, 'POST', '/patients')).toHaveLength(1);
  });

  it('RN-PAC-002: going back from the quick form keeps the search and registers nothing', async () => {
    const fake = renderAgenda({ keys: QUICK_KEYS, handlers: { 'GET /patients/autocomplete': () => Response.json({ data: [] }) } });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    const form = await openQuickForm(dialog, 'Juliana Prado', 'Juliana Prado');
    await userEvent.click(within(form).getByRole('button', { name: 'Voltar à busca' }));

    expect(within(dialog).getByRole('combobox', { name: 'Paciente' })).toHaveValue('Juliana Prado');
    expect(requestsTo(fake.requests, 'POST', '/patients')).toHaveLength(0);
  });

  it('RN-IAM-020: without patients.manage there is no quick registration', async () => {
    renderAgenda({ handlers: { 'GET /patients/autocomplete': () => Response.json({ data: [] }) } });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await userEvent.type(within(dialog).getByRole('combobox', { name: 'Paciente' }), 'Juliana Prado');
    expect(await within(dialog).findByText('Nenhum paciente encontrado.')).toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: /Cadastrar/ })).not.toBeInTheDocument();
  });

  it('RN-PAC-002: a CPF or phone typed is not offered as a name', async () => {
    renderAgenda({ keys: QUICK_KEYS, handlers: { 'GET /patients/autocomplete': () => Response.json({ data: [] }) } });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await userEvent.type(within(dialog).getByRole('combobox', { name: 'Paciente' }), '11 98765-4321');
    expect(await within(dialog).findByText('Nenhum paciente encontrado.')).toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: /Cadastrar/ })).not.toBeInTheDocument();
  });
});

describe('RN-AGE-017: repeated treatment with a preview', () => {
  it('RN-AGE-017: the preview shows each date; a date unchecked is left out of the series', async () => {
    const preview: SeriesPreview = {
      to_book: 3,
      bookable: true,
      dates: [
        { position: 1, date: THURSDAY, month: '2026-12', status: 'free', reasons: [], warnings: [], holidays: [] },
        { position: 2, date: '2027-01-07', month: '2027-01', status: 'free', reasons: [], warnings: [], holidays: [] },
        { position: 3, date: '2027-02-04', month: '2027-02', status: 'skipped', reasons: [{ code: 'APPOINTMENT_CONFLICT', message: 'Já existe um agendamento neste horário.' }], warnings: [], holidays: [] },
        { position: 4, date: '2027-03-04', month: '2027-03', status: 'free', reasons: [], warnings: [], holidays: [] },
      ],
    };
    const fake = renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/appointment-series/preview`]: () => Response.json({ data: preview }),
        [`POST /agendas/${MARIA.id}/appointment-series`]: () => Response.json({ data: [appointmentOf(CARLOS_LATER, THURSDAY), appointmentOf(CARLOS_LATER, '2027-03-04')], skipped: [] }, { status: 201 }),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:30');
    await choosePatient(dialog);
    await userEvent.click(within(dialog).getByRole('switch', { name: /Repetir este atendimento/ }));
    await userEvent.selectOptions(within(dialog).getByLabelText('Frequência'), 'A cada 4 semanas');
    await userEvent.selectOptions(within(dialog).getByLabelText('Quantas vezes, contando esta'), '4');

    const dates = await within(dialog).findByRole('list', { name: 'Datas da repetição' });
    expect(within(dialog).getByText('3 de 4 serão agendadas')).toBeInTheDocument();
    expect(within(dates).getByRole('checkbox', { name: /Qui 04\/02\/2027.*Já existe um agendamento/ })).toBeDisabled();
    await userEvent.click(within(dates).getByRole('checkbox', { name: /Qui 07\/01\/2027/ }));
    expect(within(dialog).getByText('2 de 4 serão agendadas')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Agendar 2 datas' }));

    expect(await screen.findByText('2 atendimentos agendados.')).toBeInTheDocument();
    const previews = requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointment-series/preview`);
    expect(await bodyOf(previews[previews.length - 1])).toMatchObject({ kind: 'treatment', patient_id: MARIANA.patient_id, repeat: { every: '4_weeks', times: 4 } });
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointment-series`)[0])).toMatchObject({
      date: THURSDAY,
      start: '09:30',
      end: '10:00',
      repeat: { every: '4_weeks', times: 4, except: ['2027-01-07'] },
    });
  });
});

describe('RN-AGE-011: commitments and blocks', () => {
  it('RN-AGE-012: a commitment repeats every day up to a date, all or nothing', async () => {
    const fake = renderAgenda({
      handlers: { [`POST /agendas/${MARIA.id}/appointment-series`]: () => Response.json({ data: [appointmentOf(CARLOS_LATER, THURSDAY), appointmentOf(CARLOS_LATER, '2026-12-11')], skipped: [] }, { status: 201 }) },
    });

    const dialog = await clickGridAt(THURSDAY, '09:00');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Compromisso/ }));
    await userEvent.type(within(dialog).getByLabelText('Descrição'), 'Reunião com laboratório de prótese');
    await userEvent.click(within(dialog).getByRole('switch', { name: 'Repetir todos os dias, no mesmo horário' }));
    expect(within(dialog).getByText('2 dias')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Criar compromisso' }));

    expect(await screen.findByText('2 compromissos criados.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/appointment-series`)[0])).toEqual({
      kind: 'commitment',
      date: THURSDAY,
      start: '09:00',
      end: '09:30',
      description: 'Reunião com laboratório de prótese',
      note: null,
      confirmations: [],
      repeat: { until: '2026-12-11' },
    });
  });

  it('RN-AGE-023: a block is created over appointments and lists them to reschedule', async () => {
    const fake = renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/blocks`]: () =>
          Response.json(
            {
              data: { id: 'b2', professional_id: MARIA.id, from: TODAY, to: TODAY, start: '13:00', end: '14:00', reason: 'Congresso de ortodontia' },
              affected: [{ id: CARLOS_LATER.id, professional_id: MARIA.id, kind: 'treatment', patient_id: CARLOS_LATER.patient_id, patient_name: 'Carlos Eduardo Nunes', description: null, date: TODAY, start: '13:00', end: '14:00', status: 'scheduled', problems: ['SLOT_BLOCKED'] }],
            },
            { status: 201 },
          ),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Novo agendamento' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
    await userEvent.click(within(dialog).getByRole('radio', { name: /Bloquear horário/ }));
    await userEvent.type(within(dialog).getByLabelText('Motivo (opcional)'), 'Congresso de ortodontia');
    await within(dialog).findAllByRole('option', { name: '13:00' });
    await userEvent.selectOptions(within(dialog).getByLabelText('Início'), '13:00');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Bloquear horário' }));

    const notice = (await screen.findByText('Horário bloqueado.')).closest('[role="status"]') as HTMLElement;
    expect(notice).toHaveTextContent('Horário bloqueado.');
    expect(notice).toHaveTextContent('Um agendamento ficou sob o bloqueio. Remarque ou cancele:');
    expect(notice).toHaveTextContent('Qua 09/12/2026 · 13:00–14:00Carlos Eduardo Nunes (Agendado)');
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/blocks`)[0])).toEqual({ from: TODAY, to: null, start: '13:00', end: '13:30', reason: 'Congresso de ortodontia' });
  });

  it('RN-AGE-022: a whole-day block goes without start and end, over several days', async () => {
    const fake = renderAgenda({
      handlers: {
        [`POST /agendas/${MARIA.id}/blocks`]: () =>
          Response.json({ data: { id: 'b3', professional_id: MARIA.id, from: THURSDAY, to: '2026-12-11', start: null, end: null, reason: 'Férias' }, affected: [] }, { status: 201 }),
      },
    });

    const dialog = await clickGridAt(THURSDAY, '09:00');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Bloquear horário/ }));
    await userEvent.type(within(dialog).getByLabelText('Motivo (opcional)'), 'Férias');
    await userEvent.click(within(dialog).getByRole('switch', { name: /Dia inteiro/ }));
    expect(within(dialog).queryByLabelText('Início')).not.toBeInTheDocument();
    expect(within(dialog).queryByLabelText('Fim')).not.toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('switch', { name: 'Bloquear vários dias seguidos' }));
    expect(within(dialog).getByText('Bloqueio: Férias · 10/12 a 11/12 · dia inteiro')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Bloquear horário' }));

    expect(await screen.findByText('Dias bloqueados.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/agendas/${MARIA.id}/blocks`)[0])).toEqual({ from: THURSDAY, to: '2026-12-11', start: null, end: null, reason: 'Férias' });
  });

  it('RN-AGE-022: turning the whole day off brings back start and end', async () => {
    renderAgenda();

    const dialog = await clickGridAt(THURSDAY, '09:00');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Bloquear horário/ }));
    const wholeDay = within(dialog).getByRole('switch', { name: /Dia inteiro/ });
    await userEvent.click(wholeDay);
    await userEvent.click(wholeDay);
    expect(within(dialog).getByLabelText('Início')).toHaveDisplayValue('09:00');
    expect(within(dialog).getByText(/· 09:00–09:30$/)).toBeInTheDocument();
  });

  it('RN-AGE-048: blocking asks schedule.configure; without schedule.manage there is no new entry at all', async () => {
    renderAgenda({ keys: MANAGE_ONLY });

    await userEvent.click(await screen.findByRole('button', { name: 'Novo agendamento' }));
    const dialog = await screen.findByRole('dialog', { name: 'Novo registro na agenda' });
    expect(within(dialog).getAllByRole('radio').map((radio) => radio.textContent)).toEqual(['AtendimentoCom paciente', 'CompromissoSem paciente, com descrição']);
  });

  it('RN-AGE-048: a member without the agenda keys only looks', async () => {
    renderAgenda({ keys: [] });

    fireEvent.click(await screen.findByTestId(`grid-column-${THURSDAY}`), { clientY: 102 });
    expect(screen.queryByRole('button', { name: 'Novo agendamento' })).not.toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });
});

describe('RN-AGE-013: rescheduling', () => {
  it('RN-AGE-013: moves the appointment on the same agenda, with the version seen', async () => {
    const fake = renderAgenda({
      handlers: {
        [`GET /appointments/${CARLOS_LATER.id}`]: () => Response.json({ data: appointmentOf(CARLOS_LATER, TODAY, { version: 3 }) }),
        [`PUT /appointments/${CARLOS_LATER.id}/time`]: async (request) => Response.json({ data: appointmentOf(CARLOS_LATER, THURSDAY, (await bodyOf(request)) as Record<string, unknown>) }),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: /^Carlos Eduardo Nunes/ }));
    await userEvent.click(await screen.findByRole('button', { name: 'Remarcar' }));
    const dialog = await screen.findByRole('dialog', { name: 'Remarcar Carlos Eduardo Nunes' });
    expect(dialog).toHaveTextContent('Dra. Maria Teles · hoje marcado para 09/12/2026, 13:00–14:00');
    await within(dialog).findAllByRole('option', { name: '13:00' });
    expect(within(dialog).getByRole('button', { name: 'Remarcar' })).toBeDisabled();

    fireEvent.change(within(dialog).getByLabelText('Data'), { target: { value: THURSDAY } });
    await within(dialog).findAllByRole('option', { name: '10:00' });
    await userEvent.selectOptions(within(dialog).getByLabelText('Início'), '10:00');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remarcar' }));

    expect(await screen.findByText('Remarcado para 10/12/2026, 10:00–10:30.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'PUT', `/appointments/${CARLOS_LATER.id}/time`)[0])).toEqual({ version: 3, date: THURSDAY, start: '10:00', end: '10:30', confirmations: [] });
  });
});
