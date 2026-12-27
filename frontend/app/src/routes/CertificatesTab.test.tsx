import type { Certificate, Patient } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const DOCUMENTS = [...ALL_KEYS, 'clinical.view', 'clinical.write', 'clinical.documents'];
const NOW = new Date('2026-12-24T12:00:00Z');
const TEXT = 'Atesto, para fins trabalhistas, que Mariana Lopes esteve em meu consultório em 23/12/2026, para tratamento odontológico.';

const base: Certificate = {
  id: 'cert-draft',
  patient_id: ID,
  status: 'draft',
  professional_id: MARIA.id,
  professional_name: 'Dra. Maria Teles',
  date: '2026-12-23',
  start_time: null,
  end_time: null,
  leave_days: 0,
  purpose: 'work',
  other_purpose: null,
  cid: null,
  cid_consent: null,
  text: TEXT,
  created_by: MARIA.id,
  created_by_name: 'Dra. Maria Teles',
  created_at: '2026-12-23T10:00:00-03:00',
  updated_at: '2026-12-23T10:00:00-03:00',
  issued: null,
  annulled: null,
  may_edit: true,
  may_issue: true,
  may_annul: false,
  version: 1,
};

const DRAFT: Certificate = base;
const ISSUED: Certificate = {
  ...base,
  id: 'cert-issued',
  status: 'issued',
  date: '2026-11-25',
  cid: 'K08.1',
  cid_consent: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-11-25T14:00:00-03:00' },
  issued: {
    at: '2026-11-25T14:05:00-03:00',
    patient_name: 'Mariana Lopes',
    professional_name: 'Dra. Maria Teles',
    license_number: '12345',
    license_state: 'SP',
    clinic_name: 'Clínica Sorriso Vivo',
    clinic_address: 'Rua Exemplo, 100',
    clinic_city: 'São Paulo',
    clinic_state: 'SP',
    clinic_phone: '(11) 3000-0000',
    document_date: '2026-11-25',
  },
  may_edit: false,
  may_issue: false,
  may_annul: true,
  version: 2,
};
const ANNULLED: Certificate = {
  ...ISSUED,
  id: 'cert-annulled',
  status: 'annulled',
  date: '2026-11-10',
  annulled: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-11-11T09:00:00-03:00', reason: 'Data errada' },
  may_annul: false,
  version: 3,
};

function renderTab({ certificates = [DRAFT, ISSUED, ANNULLED], keys = DOCUMENTS, user = MARIA, record = MARIANA_RECORD, handlers = {} }: { certificates?: Certificate[]; keys?: string[]; user?: typeof MARIA; record?: Patient; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: record }),
    [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { current: null, versions: [], link: null } }),
    [`GET /patients/${ID}/certificates`]: () => Response.json({ data: certificates }),
    [`GET /patients/${ID}/prescriptions`]: () => Response.json({ data: [] }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}`] })} api={fake.api} />);

  return fake;
}

async function openTab() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Receitas e atestados' }));
}

const card = async (name: string) => within(await screen.findByRole('listitem', { name: new RegExp(`^${name}`) }));
const last = async (fake: ReturnType<typeof fakeApi>, method: string, path: string) =>
  bodyOf(fake.requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`).at(-1));

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('RN-PRO-043: certificates in the record', () => {
  it('RN-PRO-046: lists each certificate with its situation, text and what may be done with it', async () => {
    renderTab();
    await openTab();

    const draft = await card('Atestado de 23/12/2026');
    expect(draft.getByText('Rascunho')).toBeInTheDocument();
    expect(draft.getByText(TEXT)).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Editar' })).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Emitir' })).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Excluir' })).toBeInTheDocument();
    expect(draft.queryByRole('button', { name: 'Imprimir (PDF)' })).not.toBeInTheDocument();

    const issued = await card('Atestado de 25/11/2026');
    expect(issued.getByText('Emitido')).toBeInTheDocument();
    expect(issued.getByText('Dra. Maria Teles · emitido em 25/11/2026 às 14:05')).toBeInTheDocument();
    expect(issued.getByText('CID com autorização do paciente, marcada por Dra. Maria Teles em 25/11/2026 às 14:00.')).toBeInTheDocument();
    expect(issued.getByRole('button', { name: 'Imprimir (PDF)' })).toBeInTheDocument();
    expect(issued.getByRole('button', { name: 'Anular' })).toBeInTheDocument();
    expect(issued.queryByRole('button', { name: 'Editar' })).not.toBeInTheDocument();

    const annulled = await card('Atestado de 10/11/2026');
    expect(annulled.getByText('Anulado')).toBeInTheDocument();
    expect(annulled.getByText('Anulado em 11/11/2026 às 09:00 por Dra. Maria Teles. Motivo: Data errada')).toBeInTheDocument();
    expect(annulled.queryByRole('button')).not.toBeInTheDocument();
    expect(screen.getByText(/Documento emitido não se edita/)).toBeInTheDocument();
  });

  it('RN-PRO-043: a new certificate starts today with the professional using it, and sends every field', async () => {
    const fake = renderTab({ certificates: [], handlers: { [`POST /patients/${ID}/certificates`]: () => Response.json({ data: DRAFT }, { status: 201 }) } });
    await openTab();

    expect(await screen.findByText('Nenhum atestado ainda.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: '+ Novo atestado' }));
    const form = screen.getByRole('form', { name: 'Novo atestado' });
    expect(within(form).getByLabelText('Profissional')).toHaveValue(MARIA.id);
    expect(within(form).getByLabelText('Data do atendimento')).toHaveValue('2026-12-24');
    expect(within(form).getByRole('radio', { name: 'Trabalho' })).toBeChecked();

    await userEvent.type(within(form).getByLabelText('Início (opcional)'), '08:30');
    await userEvent.type(within(form).getByLabelText('Fim (opcional)'), '10:00');
    const days = within(form).getByLabelText('Dias de afastamento');
    await userEvent.clear(days);
    await userEvent.type(days, '2');
    await userEvent.click(within(form).getByRole('radio', { name: 'Outra' }));
    await userEvent.type(within(form).getByLabelText('Qual finalidade'), 'Atividade esportiva');
    expect(within(form).queryByRole('checkbox')).not.toBeInTheDocument();
    await userEvent.type(within(form).getByLabelText('CID (opcional)'), 'k08');
    await userEvent.click(within(form).getByRole('checkbox', { name: /O paciente autorizou a inclusão do CID/ }));
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar rascunho' }));

    expect(await last(fake, 'POST', `/patients/${ID}/certificates`)).toEqual({
      professional_id: MARIA.id,
      date: '2026-12-24',
      start_time: '08:30',
      end_time: '10:00',
      leave_days: 2,
      purpose: 'other',
      other_purpose: 'Atividade esportiva',
      cid: 'k08',
      cid_consent: true,
    });
    expect(screen.queryByRole('form', { name: 'Novo atestado' })).not.toBeInTheDocument();
  });

  it('RN-PRO-043: every broken field shows its message at once, and a collaborator has to choose the professional', async () => {
    const fake = renderTab({
      certificates: [],
      user: JULIANA,
      handlers: {
        [`POST /patients/${ID}/certificates`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
            { field: 'professional_id', code: 'CERTIFICATE_PROFESSIONAL_REQUIRED', message: 'Escolha o profissional do atestado.' },
            { field: 'leave_days', code: 'CERTIFICATE_LEAVE_DAYS_INVALID', message: 'Os dias de afastamento vão de 0 a 90.' },
            { field: 'cid_consent', code: 'CERTIFICATE_CID_CONSENT_REQUIRED', message: 'Marque que o paciente autorizou a inclusão do CID.' },
          ]),
      },
    });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo atestado' }));
    const form = screen.getByRole('form', { name: 'Novo atestado' });
    expect(within(form).getByLabelText('Profissional')).toHaveValue('');
    await userEvent.type(within(form).getByLabelText('CID (opcional)'), 'K08');
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar rascunho' }));

    expect(await within(form).findByText('Escolha o profissional do atestado.')).toBeInTheDocument();
    expect(within(form).getByText('Os dias de afastamento vão de 0 a 90.')).toBeInTheDocument();
    expect(within(form).getByText('Marque que o paciente autorizou a inclusão do CID.')).toBeInTheDocument();
    expect(await last(fake, 'POST', `/patients/${ID}/certificates`)).toMatchObject({ professional_id: null, purpose: 'work', other_purpose: null, cid: 'K08', cid_consent: false, start_time: null });
  });

  it('RN-PRO-046: editing a draft sends the version seen, and a refusal without violations shows in the form', async () => {
    const fake = renderTab({ handlers: { 'PUT /certificates/cert-draft': () => problem(409, 'VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.') } });
    await openTab();

    await userEvent.click((await card('Atestado de 23/12/2026')).getByRole('button', { name: 'Editar' }));
    const form = screen.getByRole('form', { name: 'Editar atestado' });
    expect(within(form).getByLabelText('Data do atendimento')).toHaveValue('2026-12-23');
    await userEvent.click(within(form).getByRole('radio', { name: 'Escola' }));
    await userEvent.click(within(form).getByRole('button', { name: 'Salvar rascunho' }));

    expect(await within(form).findByText('Este registro foi alterado por outra pessoa. Recarregue e tente de novo.')).toBeInTheDocument();
    expect(await last(fake, 'PUT', '/certificates/cert-draft')).toEqual({
      professional_id: MARIA.id,
      date: '2026-12-23',
      start_time: null,
      end_time: null,
      leave_days: 0,
      purpose: 'school',
      other_purpose: null,
      cid: null,
      cid_consent: null,
      version: 1,
    });
    await userEvent.click(within(form).getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('form', { name: 'Editar atestado' })).not.toBeInTheDocument();
  });

  it('RN-PRO-046: issuing asks first and sends the version; a refusal (no CRO/UF) shows in the dialog', async () => {
    let refuse = true;
    const fake = renderTab({
      handlers: {
        'POST /certificates/cert-draft/issue': () => (refuse ? problem(422, 'PROFESSIONAL_LICENSE_REQUIRED', 'Cadastre o CRO/UF do profissional para emitir o documento.') : Response.json({ data: ISSUED })),
      },
    });
    await openTab();

    await userEvent.click((await card('Atestado de 23/12/2026')).getByRole('button', { name: 'Emitir' }));
    const dialog = screen.getByRole('dialog', { name: 'Emitir o atestado?' });
    expect(within(dialog).getByText(/não se edita/)).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Emitir' }));
    expect(await within(dialog).findByText('Cadastre o CRO/UF do profissional para emitir o documento.')).toBeInTheDocument();

    refuse = false;
    await userEvent.click(within(dialog).getByRole('button', { name: 'Emitir' }));
    expect(await last(fake, 'POST', '/certificates/cert-draft/issue')).toEqual({ version: 1 });
    await vi.waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('RN-PRO-046: a draft of another professional is not issued here, and says who issues it', async () => {
    renderTab({ certificates: [{ ...DRAFT, professional_id: RAFAEL.user_id, professional_name: 'Dr. Rafael Couto', may_issue: false }] });
    await openTab();

    const draft = await card('Atestado de 23/12/2026');
    expect(draft.queryByRole('button', { name: 'Emitir' })).not.toBeInTheDocument();
    expect(draft.getByText('Só Dr. Rafael Couto pode emiti-lo.')).toBeInTheDocument();
  });

  it('RN-PRO-046: annulling asks the reason and sends it with the version; a missing reason shows on the field', async () => {
    const fake = renderTab({
      handlers: {
        'POST /certificates/cert-issued/annul': async (request) =>
          ((await bodyOf(request)) as { reason: string }).reason === ''
            ? problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'reason', code: 'CHANGE_REASON_REQUIRED', message: 'Informe o motivo.' }])
            : Response.json({ data: ANNULLED }),
      },
    });
    await openTab();

    await userEvent.click((await card('Atestado de 25/11/2026')).getByRole('button', { name: 'Anular' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Anular este atestado?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular atestado' }));
    expect(await within(dialog).findByText('Informe o motivo.')).toBeInTheDocument();

    await userEvent.type(within(dialog).getByLabelText('Motivo'), 'Data errada');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular atestado' }));
    expect(await last(fake, 'POST', '/certificates/cert-issued/annul')).toEqual({ version: 2, reason: 'Data errada' });
    await vi.waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
  });

  it('RN-PRO-046: removing a draft asks first and sends the version', async () => {
    const fake = renderTab({ handlers: { 'DELETE /certificates/cert-draft': () => new Response(null, { status: 204 }) } });
    await openTab();

    await userEvent.click((await card('Atestado de 23/12/2026')).getByRole('button', { name: 'Excluir' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Excluir este rascunho?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir rascunho' }));

    expect(await last(fake, 'DELETE', '/certificates/cert-draft')).toEqual({ version: 1 });
  });

  it('RN-PRO-044: an issued certificate prints the PDF of the server in a new tab; a failure closes it and shows why', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:atestado') });
    let fail = false;
    renderTab({
      handlers: {
        'GET /certificates/cert-issued/pdf': () =>
          fail ? problem(503, 'DOCUMENT_RENDERER_UNAVAILABLE', 'Não foi possível gerar o PDF agora. Tente de novo em instantes.') : new Response(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), { headers: { 'Content-Type': 'application/pdf' } }),
      },
    });
    await openTab();

    const issued = await card('Atestado de 25/11/2026');
    await userEvent.click(issued.getByRole('button', { name: 'Imprimir (PDF)' }));
    await vi.waitFor(() => expect(target.location.href).toBe('blob:atestado'));

    fail = true;
    await userEvent.click(issued.getByRole('button', { name: 'Imprimir (PDF)' }));
    expect(await issued.findByText('Não foi possível gerar o PDF agora. Tente de novo em instantes.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-PRO-046: without clinical.documents the certificates are read and printed, never drafted or annulled', async () => {
    renderTab({ keys: [...ALL_KEYS, 'clinical.view'] });
    await openTab();

    const issued = await card('Atestado de 25/11/2026');
    expect(issued.getByRole('button', { name: 'Imprimir (PDF)' })).toBeInTheDocument();
    expect(issued.queryByRole('button', { name: 'Anular' })).not.toBeInTheDocument();
    expect((await card('Atestado de 23/12/2026')).queryByRole('button')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Novo atestado' })).not.toBeInTheDocument();
  });

  it('RN-PRO-046: a removed patient has no documents tab content', async () => {
    renderTab({ record: { ...MARIANA_RECORD, removed_at: '2026-12-20T12:00:00Z' } });
    await openTab();

    expect(await screen.findByText('Paciente excluído: as receitas e os atestados não ficam disponíveis.')).toBeInTheDocument();
  });

  it('RN-PRO-043: a failure to load the certificates shows its message', async () => {
    renderTab({ handlers: { [`GET /patients/${ID}/certificates`]: () => problem(404, 'PATIENT_NOT_FOUND', 'Paciente não encontrado.') } });
    await openTab();

    expect(await screen.findByText('Paciente não encontrado.')).toBeInTheDocument();
  });
});
