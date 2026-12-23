import type { ClinicalNote, NoteTemplateCategory } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { MARIA_PRO, MARIANA_RECORD } from './patientFixtures';

const PATIENT = MARIANA_RECORD.patient_id;
const NOTES = `/patients/${PATIENT}/clinical-notes`;
const CLINICAL = ['clinical.view', 'clinical.write'];

const note = (overrides: Partial<ClinicalNote> = {}): ClinicalNote => ({
  id: '0193b4c2-0000-7000-8000-0000000000e1',
  patient_id: PATIENT,
  kind: 'evolution',
  addendum_of: null,
  appointment: null,
  date: '2026-12-08',
  text: 'Profilaxia e aplicação de flúor.\nRetorno em 6 meses.',
  author_id: MARIA.id,
  author_name: 'Maria Teles',
  recorded_at: '2026-12-08T20:40:00+00:00',
  editable_until: '2099-12-09T20:40:00+00:00',
  corrected: false,
  versions: [],
  annulled: null,
  may_correct: true,
  may_annul: true,
  may_add_addendum: true,
  version: 1,
  addenda: [],
  ...overrides,
});

const CLOSED = note({
  id: '0193b4c2-0000-7000-8000-0000000000e2',
  date: '2026-11-25',
  text: 'Tratamento endodôntico no dente 36, sessão 1 de 2.',
  recorded_at: '2026-11-25T12:12:00+00:00',
  editable_until: '2026-11-26T12:12:00+00:00',
  corrected: true,
  versions: [{ number: 1, date: '2026-11-25', text: 'Endodontia no 36.', replaced_by: MARIA.id, replaced_by_name: 'Maria Teles', replaced_at: '2026-11-25T21:40:00+00:00', reason: 'Faltou a sessão' }],
  may_correct: false,
  addenda: [
    note({
      id: '0193b4c2-0000-7000-8000-0000000000e3',
      kind: 'addendum',
      addendum_of: '0193b4c2-0000-7000-8000-0000000000e2',
      date: null,
      text: 'Paciente ligou relatando leve sensibilidade.',
      author_name: 'Rafael Couto',
      recorded_at: '2026-11-26T17:05:00+00:00',
      editable_until: '2026-11-27T17:05:00+00:00',
      may_correct: false,
      may_annul: false,
      may_add_addendum: false,
      addenda: undefined,
    }),
  ],
});

const ANNULLED = note({
  id: '0193b4c2-0000-7000-8000-0000000000e4',
  date: '2026-11-10',
  text: 'Exodontia do dente 18.',
  editable_until: '2026-11-11T12:00:00+00:00',
  annulled: { by: MARIA.id, by_name: 'Maria Teles', at: '2026-11-10T15:00:00+00:00', reason: 'Registrada no paciente errado' },
  may_correct: false,
  may_annul: false,
  may_add_addendum: false,
});

const TEMPLATES: NoteTemplateCategory[] = [
  { id: 't1', name: 'Endodontia', phrases: ['Abertura coronária.', 'Selamento provisório.'], version: 1 },
  { id: 't2', name: 'Vazia', phrases: [], version: 1 },
];

function renderTab(keys: string[] = CLINICAL, user = MARIA, extra: Parameters<typeof fakeApi>[0] = {}, notes: ClinicalNote[] = [note(), CLOSED, ANNULLED]) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO] }),
    [`GET /patients/${PATIENT}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET ${NOTES}`]: () => Response.json({ data: notes }),
    [`GET ${NOTES}/appointments`]: () =>
      Response.json({ data: [{ id: 'ap1', starts_at: '2026-12-08T10:00:00-03:00', ends_at: '2026-12-08T11:00:00-03:00', status: 'confirmed', professional_id: MARIA.id, professional_name: 'Maria Teles' }] }),
    'GET /note-templates': () => Response.json({ data: TEMPLATES }),
    ...extra,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${PATIENT}`] })} api={fake.api} />);

  return fake;
}

const evolution = async (date: string) => screen.findByRole('listitem', { name: `Evolução de ${date}` });

describe('RN-PRO-001: tab Evoluções of the patient record', () => {
  it('RN-PRO-001: with clinical.view the record opens on Evoluções, newest first, with addenda, annulment and the data in their own tab', async () => {
    renderTab();

    expect(await screen.findByRole('tab', { name: 'Evoluções', selected: true })).toBeInTheDocument();
    const open = await evolution('08/12/2026');
    expect(within(open).getByText(/Profilaxia e aplicação de flúor\./)).toBeInTheDocument();
    expect(within(open).getByText(/^Corrigível até/)).toBeInTheDocument();

    const closed = await evolution('25/11/2026');
    expect(within(closed).getByText('Fechada para edição · corrigida 1 vez')).toBeInTheDocument();
    expect(within(within(closed).getByRole('list', { name: 'Adendos' })).getByText('Paciente ligou relatando leve sensibilidade.')).toBeInTheDocument();
    expect(within(closed).queryByRole('button', { name: 'Corrigir' })).not.toBeInTheDocument();

    const annulled = await evolution('10/11/2026');
    expect(within(annulled).getByText('Anulada')).toBeInTheDocument();
    expect(within(annulled).getByText(/motivo: Registrada no paciente errado/)).toBeInTheDocument();
    expect(within(annulled).queryByRole('button')).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('tab', { name: 'Dados' }));
    expect(screen.getByRole('region', { name: 'Dados' })).toBeInTheDocument();
  });

  it('RN-PRO-004: the versions of a corrected evolution show who, when and why', async () => {
    renderTab();

    await userEvent.click(within(await evolution('25/11/2026')).getByRole('button', { name: 'Ver versões' }));

    const versions = screen.getByRole('region', { name: 'Versões' });
    expect(within(versions).getByText('Versão 2 (atual)')).toBeInTheDocument();
    expect(within(versions).getByText('Endodontia no 36.')).toBeInTheDocument();
    expect(within(versions).getByText(/por Maria Teles · motivo: Faltou a sessão/)).toBeInTheDocument();
  });

  it('RN-PRO-001: a Professional records an evolution with template phrases and the appointment of the day (RN-PRO-003, RN-PRO-006)', async () => {
    const fake = renderTab(CLINICAL, MARIA, { [`POST ${NOTES}`]: () => Response.json({ data: note() }, { status: 201 }) }, []);

    expect(await screen.findByText('Nenhuma evolução registrada ainda.')).toBeInTheDocument();
    const form = screen.getByRole('form', { name: 'Nova evolução' });
    await userEvent.clear(within(form).getByLabelText('Data do atendimento'));
    await userEvent.type(within(form).getByLabelText('Data do atendimento'), '2026-12-08');
    await userEvent.selectOptions(await within(form).findByLabelText(/Agendamento/), await within(form).findByRole('option', { name: '10:00–11:00 · Maria Teles' }));
    expect(within(form).queryByRole('button', { name: 'Vazia' })).not.toBeInTheDocument();
    await userEvent.click(within(form).getByRole('button', { name: 'Endodontia' }));
    await userEvent.click(within(form).getByRole('button', { name: '+ Abertura coronária.' }));
    await userEvent.click(within(form).getByRole('button', { name: '+ Selamento provisório.' }));
    await userEvent.type(within(form).getByLabelText('Texto da evolução'), '{Enter}Sem queixas.');
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar evolução' }));

    expect(await within(form).findByRole('status')).toHaveTextContent('Evolução salva.');
    const post = fake.requests.find((request) => request.method === 'POST');
    expect(await bodyOf(post)).toEqual({ date: '2026-12-08', text: 'Abertura coronária.\nSelamento provisório.\nSem queixas.', appointment_id: 'ap1' });
    expect(within(form).getByLabelText('Texto da evolução')).toHaveValue('');
  });

  it('RN-PRO-001: every broken field shows its message', async () => {
    renderTab(CLINICAL, MARIA, {
      [`POST ${NOTES}`]: () =>
        problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
          { field: 'date', code: 'CLINICAL_NOTE_DATE_IN_FUTURE', message: 'A data do atendimento não pode ser futura.' },
          { field: 'text', code: 'CLINICAL_TEXT_REQUIRED', message: 'Escreva o texto da evolução.' },
        ]),
    });

    const form = await screen.findByRole('form', { name: 'Nova evolução' });
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar evolução' }));

    expect(await within(form).findByText('A data do atendimento não pode ser futura.')).toBeInTheDocument();
    expect(within(form).getByText('Escreva o texto da evolução.')).toBeInTheDocument();
  });

  it('D-073: a collaborator with clinical.write reads the evolutions but has no form', async () => {
    renderTab(CLINICAL, JULIANA);

    await evolution('08/12/2026');
    expect(screen.queryByRole('form', { name: 'Nova evolução' })).not.toBeInTheDocument();
  });

  it('RN-GER-009: without clinical.view there is no tab and the evolutions are not asked for', async () => {
    const fake = renderTab([], MARIA);

    expect(await screen.findByRole('region', { name: 'Dados' })).toBeInTheDocument();
    expect(screen.queryByRole('tab', { name: 'Evoluções' })).not.toBeInTheDocument();
    expect(fake.requests.some((request) => request.url.includes('/clinical-notes'))).toBe(false);
  });

  it('RN-PRO-004: the author corrects with a reason; the version seen goes along', async () => {
    const fake = renderTab(CLINICAL, MARIA, { [`PUT /clinical-notes/${note().id}`]: () => Response.json({ data: note({ version: 2 }) }) });

    const open = await evolution('08/12/2026');
    await userEvent.click(within(open).getByRole('button', { name: 'Corrigir' }));
    const form = within(open).getByRole('form', { name: 'Corrigir evolução' });
    await userEvent.clear(within(form).getByLabelText('Texto'));
    await userEvent.type(within(form).getByLabelText('Texto'), 'Profilaxia.');
    await userEvent.type(within(form).getByLabelText('Motivo da correção'), 'Texto incompleto');
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar correção' }));

    await screen.findByRole('listitem', { name: 'Evolução de 08/12/2026' });
    const put = fake.requests.find((request) => request.method === 'PUT');
    expect(await bodyOf(put)).toEqual({ version: 1, date: '2026-12-08', text: 'Profilaxia.', reason: 'Texto incompleto' });
  });

  it('RN-PRO-005: annulling asks the reason and keeps the evolution', async () => {
    const fake = renderTab(CLINICAL, MARIA, { [`POST /clinical-notes/${note().id}/annul`]: () => Response.json({ data: note() }) });

    await userEvent.click(within(await evolution('08/12/2026')).getByRole('button', { name: 'Anular' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Anular esta evolução?' });
    await userEvent.type(within(dialog).getByLabelText('Motivo'), 'Paciente errado');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular evolução' }));

    const annul = fake.requests.find((request) => request.url.endsWith('/annul'));
    expect(await bodyOf(annul)).toEqual({ version: 1, reason: 'Paciente errado' });
  });

  it('RN-PRO-007: an addendum goes under the evolution', async () => {
    const fake = renderTab(CLINICAL, MARIA, { [`POST /clinical-notes/${note().id}/addenda`]: () => Response.json({ data: note() }, { status: 201 }) });

    const open = await evolution('08/12/2026');
    await userEvent.click(within(open).getByRole('button', { name: '+ Adicionar adendo' }));
    const form = within(open).getByRole('form', { name: 'Novo adendo' });
    await userEvent.type(within(form).getByLabelText('Texto do adendo'), 'Retorno remarcado.');
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar adendo' }));

    const add = fake.requests.find((request) => request.url.endsWith('/addenda'));
    expect(await bodyOf(add)).toEqual({ text: 'Retorno remarcado.' });
  });
});
