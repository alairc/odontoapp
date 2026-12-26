import type { Prescription, PrescriptionItem, PrescriptionTemplate } from '@odontoapp/api-client';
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

const DIPIRONA: PrescriptionItem = { medication: 'Dipirona', concentration: '500 mg', presentation: 'Comprimido', posology: 'Tomar 1 comprimido a cada 6 horas, se dor.', use: 'internal' };
const IBUPROFENO: PrescriptionItem = { medication: 'Ibuprofeno', concentration: '600 mg', presentation: null, posology: 'Tomar 1 comprimido a cada 8 horas.', use: 'internal' };
const CLOREXIDINA: PrescriptionItem = { medication: 'Digluconato de clorexidina', concentration: '0,12%', presentation: 'Solução para bochecho', posology: 'Bochechar 15 ml, 2 vezes ao dia.', use: 'external' };

const TEMPLATES: PrescriptionTemplate[] = [
  {
    id: 't1',
    name: 'Dipirona 500 mg',
    use: 'internal',
    concentration: '500 mg',
    presentation: 'Comprimido',
    posology: '1 comprimido a cada 6 h, se dor',
    description: 'Não exceder 4 comprimidos por dia.',
    as_item: { medication: 'Dipirona 500 mg', concentration: '500 mg', presentation: 'Comprimido', posology: '1 comprimido a cada 6 h, se dor\nNão exceder 4 comprimidos por dia.', use: 'internal' },
    version: 1,
  },
  {
    id: 't2',
    name: 'Clorexidina 0,12%',
    use: 'external',
    concentration: null,
    presentation: null,
    posology: null,
    description: null,
    as_item: { medication: 'Clorexidina 0,12%', concentration: null, presentation: null, posology: null, use: 'external' },
    version: 1,
  },
  {
    id: 't3',
    name: 'Ácido tranexâmico',
    use: 'internal',
    concentration: null,
    presentation: null,
    posology: null,
    description: null,
    as_item: { medication: 'Ácido tranexâmico', concentration: null, presentation: null, posology: null, use: 'internal' },
    version: 1,
  },
];

const base: Prescription = {
  id: 'rx-draft',
  patient_id: ID,
  status: 'draft',
  professional_id: MARIA.id,
  professional_name: 'Dra. Maria Teles',
  items: [DIPIRONA, CLOREXIDINA, IBUPROFENO],
  guidance: 'Evitar alimentos quentes nas primeiras 24 horas.',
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

const DRAFT: Prescription = base;
const ISSUED: Prescription = {
  ...base,
  id: 'rx-issued',
  status: 'issued',
  items: [IBUPROFENO],
  guidance: null,
  created_at: '2026-11-24T18:00:00-03:00',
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
const ANNULLED: Prescription = {
  ...ISSUED,
  id: 'rx-annulled',
  status: 'annulled',
  items: [CLOREXIDINA],
  guidance: 'Não engolir.',
  issued: { ...(ISSUED.issued as NonNullable<Prescription['issued']>), document_date: '2026-11-10', at: '2026-11-10T09:00:00-03:00' },
  annulled: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-11-11T09:00:00-03:00', reason: 'Posologia errada' },
  may_annul: false,
  version: 3,
};

function renderTab({ prescriptions = [DRAFT, ISSUED, ANNULLED], keys = DOCUMENTS, user = MARIA, handlers = {} }: { prescriptions?: Prescription[]; keys?: string[]; user?: typeof MARIA; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /prescription-templates': () => Response.json({ data: TEMPLATES }),
    [`GET /patients/${ID}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { current: null, versions: [], link: null } }),
    [`GET /patients/${ID}/certificates`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/prescriptions`]: () => Response.json({ data: prescriptions }),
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
const item = (form: ReturnType<typeof within>, name: string) => within(form.getByRole('group', { name }));
const newForm = async () => {
  await userEvent.click(await screen.findByRole('button', { name: '+ Nova receita' }));

  return within(screen.getByRole('form', { name: 'Nova receita' }));
};

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('RN-PRO-042: prescriptions in the record', () => {
  it('RN-PRO-046: lists each prescription with its situation, the items by use as they print, the guidance and what may be done', async () => {
    renderTab();
    await openTab();

    const draft = await card('Receita de 23/12/2026');
    expect(draft.getByText('Rascunho')).toBeInTheDocument();
    const lists = draft.getAllByRole('list');
    expect(lists).toHaveLength(2);
    expect(within(lists[0] as HTMLElement).getAllByRole('listitem').map((line) => line.textContent)).toEqual([
      'Dipirona 500 mg, ComprimidoTomar 1 comprimido a cada 6 horas, se dor.',
      'Ibuprofeno 600 mgTomar 1 comprimido a cada 8 horas.',
    ]);
    expect(within(lists[1] as HTMLElement).getAllByRole('listitem').map((line) => line.textContent)).toEqual(['Digluconato de clorexidina 0,12%, Solução para bochechoBochechar 15 ml, 2 vezes ao dia.']);
    expect(draft.getByText('Uso interno')).toBeInTheDocument();
    expect(draft.getByText('Uso externo')).toBeInTheDocument();
    expect(draft.getByText('Evitar alimentos quentes nas primeiras 24 horas.')).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Editar' })).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Emitir' })).toBeInTheDocument();
    expect(draft.getByRole('button', { name: 'Excluir' })).toBeInTheDocument();
    expect(draft.queryByRole('button', { name: 'Imprimir (PDF)' })).not.toBeInTheDocument();

    const issued = await card('Receita de 25/11/2026');
    expect(issued.getByText('Emitida')).toBeInTheDocument();
    expect(issued.getByText('Dra. Maria Teles · emitida em 25/11/2026 às 14:05')).toBeInTheDocument();
    expect(issued.queryByText('Uso externo')).not.toBeInTheDocument();
    expect(issued.getByRole('button', { name: 'Imprimir (PDF)' })).toBeInTheDocument();
    expect(issued.getByRole('button', { name: 'Anular' })).toBeInTheDocument();
    expect(issued.queryByRole('button', { name: 'Editar' })).not.toBeInTheDocument();

    const annulled = await card('Receita de 10/11/2026');
    expect(annulled.getByText('Anulada')).toBeInTheDocument();
    expect(annulled.getByText('Anulada em 11/11/2026 às 09:00 por Dra. Maria Teles. Motivo: Posologia errada')).toBeInTheDocument();
    expect(annulled.getAllByRole('button').map((button) => button.textContent)).toEqual(['Nova receita a partir desta']);
  });

  it('RN-PRO-042: a new prescription takes items from the templates or blank, groups them by use and sends them in order', async () => {
    const fake = renderTab({ prescriptions: [], handlers: { [`POST /patients/${ID}/prescriptions`]: () => Response.json({ data: DRAFT }, { status: 201 }) } });
    await openTab();

    expect(await screen.findByText('Nenhuma receita ainda.')).toBeInTheDocument();
    const form = await newForm();
    expect(form.getByLabelText('Profissional')).toHaveValue(MARIA.id);
    expect(form.getByText(/Acrescente pelo menos um item/)).toBeInTheDocument();

    await userEvent.click(await form.findByRole('button', { name: '+ Clorexidina 0,12%' }));
    await userEvent.click(form.getByRole('button', { name: '+ Dipirona 500 mg' }));
    await userEvent.click(form.getByRole('button', { name: 'Item em branco' }));

    const dipirona = item(form, 'Uso interno, item 1');
    expect(dipirona.getByLabelText('Medicamento')).toHaveValue('Dipirona 500 mg');
    expect(dipirona.getByLabelText(/Posologia/)).toHaveValue('1 comprimido a cada 6 h, se dor\nNão exceder 4 comprimidos por dia.');
    await userEvent.clear(dipirona.getByLabelText('Medicamento'));
    await userEvent.type(dipirona.getByLabelText('Medicamento'), 'Dipirona sódica');

    const blank = item(form, 'Uso interno, item 2');
    await userEvent.type(blank.getByLabelText('Medicamento'), 'Gel de fluoreto');
    await userEvent.selectOptions(blank.getByLabelText('Uso'), 'external');
    expect(form.queryByRole('group', { name: 'Uso interno, item 2' })).not.toBeInTheDocument();
    expect(item(form, 'Uso externo, item 2').getByLabelText('Medicamento')).toHaveValue('Gel de fluoreto');
    expect(form.getByText('2 itens')).toBeInTheDocument();

    await userEvent.type(form.getByLabelText(/Orientações gerais/), 'Evitar alimentos quentes.');
    await userEvent.click(form.getByRole('button', { name: 'Salvar rascunho' }));

    expect(await last(fake, 'POST', `/patients/${ID}/prescriptions`)).toEqual({
      professional_id: MARIA.id,
      items: [
        { medication: 'Clorexidina 0,12%', concentration: null, presentation: null, posology: null, use: 'external' },
        { medication: 'Dipirona sódica', concentration: '500 mg', presentation: 'Comprimido', posology: '1 comprimido a cada 6 h, se dor\nNão exceder 4 comprimidos por dia.', use: 'internal' },
        { medication: 'Gel de fluoreto', concentration: null, presentation: null, posology: null, use: 'external' },
      ],
      guidance: 'Evitar alimentos quentes.',
    });
    await vi.waitFor(() => expect(screen.queryByRole('form', { name: 'Nova receita' })).not.toBeInTheDocument());
  });

  it('RN-PRO-040: the search of templates ignores case and accents', async () => {
    renderTab({ prescriptions: [] });
    await openTab();

    const form = await newForm();
    await form.findByRole('button', { name: '+ Dipirona 500 mg' });
    await userEvent.type(form.getByLabelText('Adicionar item a partir dos modelos'), 'ACIDO');
    expect(form.getByRole('button', { name: '+ Ácido tranexâmico' })).toBeInTheDocument();
    expect(form.queryByRole('button', { name: '+ Dipirona 500 mg' })).not.toBeInTheDocument();

    await userEvent.type(form.getByLabelText('Adicionar item a partir dos modelos'), 'xyz');
    expect(form.getByText('Nenhum modelo com esse nome.')).toBeInTheDocument();
  });

  it('RN-PRO-042: every broken field shows its message at once, on its item, and a collaborator has to choose the professional', async () => {
    const fake = renderTab({
      prescriptions: [],
      user: JULIANA,
      handlers: {
        [`POST /patients/${ID}/prescriptions`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
            { field: 'professional_id', code: 'PRESCRIPTION_PROFESSIONAL_REQUIRED', message: 'Escolha o profissional da receita.' },
            { field: 'items.1.medication', code: 'PRESCRIPTION_MEDICATION_REQUIRED', message: 'Informe o medicamento.' },
            { field: 'guidance', code: 'PRESCRIPTION_TEXT_TOO_LONG', message: 'O texto pode ter no máximo 2.000 caracteres.' },
          ]),
      },
    });
    await openTab();

    const form = await newForm();
    expect(form.getByLabelText('Profissional')).toHaveValue('');
    await userEvent.click(await form.findByRole('button', { name: '+ Clorexidina 0,12%' }));
    await userEvent.click(form.getByRole('button', { name: 'Item em branco' }));
    await userEvent.click(form.getByRole('button', { name: 'Salvar rascunho' }));

    expect(await form.findByText('Escolha o profissional da receita.')).toBeInTheDocument();
    expect(item(form, 'Uso interno, item 1').getByText('Informe o medicamento.')).toBeInTheDocument();
    expect(item(form, 'Uso externo, item 1').queryByText('Informe o medicamento.')).not.toBeInTheDocument();
    expect(form.getByText('O texto pode ter no máximo 2.000 caracteres.')).toBeInTheDocument();
    expect(await last(fake, 'POST', `/patients/${ID}/prescriptions`)).toMatchObject({ professional_id: null, guidance: null });
  });

  it('RN-PRO-042: a prescription without items shows the message of the server', async () => {
    renderTab({
      prescriptions: [],
      handlers: {
        [`POST /patients/${ID}/prescriptions`]: () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'items', code: 'PRESCRIPTION_ITEMS_REQUIRED', message: 'Acrescente pelo menos um item à receita.' }]),
      },
    });
    await openTab();

    const form = await newForm();
    await userEvent.click(form.getByRole('button', { name: 'Salvar rascunho' }));
    expect(await form.findByText('Acrescente pelo menos um item à receita.')).toBeInTheDocument();
  });

  it('RN-PRO-042: at 30 items nothing more is added', async () => {
    renderTab({ prescriptions: [{ ...DRAFT, items: Array.from({ length: 30 }, () => DIPIRONA) }] });
    await openTab();

    await userEvent.click((await card('Receita de 23/12/2026')).getByRole('button', { name: 'Editar' }));
    const form = within(screen.getByRole('form', { name: 'Editar receita' }));
    expect(form.getByText('A receita chegou ao limite de 30 itens.')).toBeInTheDocument();
    expect(form.getByRole('button', { name: 'Item em branco' })).toBeDisabled();
    expect(await form.findByRole('button', { name: '+ Dipirona 500 mg' })).toBeDisabled();

    await userEvent.click(item(form, 'Uso interno, item 30').getByRole('button', { name: 'Remover item' }));
    expect(form.getByRole('button', { name: 'Item em branco' })).toBeEnabled();
  });

  it('RN-PRO-046: editing a draft keeps its items, sends the version seen, and a refusal without violations shows in the form', async () => {
    const fake = renderTab({ handlers: { 'PUT /prescriptions/rx-draft': () => problem(409, 'VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.') } });
    await openTab();

    await userEvent.click((await card('Receita de 23/12/2026')).getByRole('button', { name: 'Editar' }));
    const form = within(screen.getByRole('form', { name: 'Editar receita' }));
    expect(item(form, 'Uso interno, item 2').getByLabelText('Medicamento')).toHaveValue('Ibuprofeno');
    await userEvent.click(item(form, 'Uso interno, item 1').getByRole('button', { name: 'Remover item' }));
    await userEvent.click(form.getByRole('button', { name: 'Salvar rascunho' }));

    expect(await form.findByText('Este registro foi alterado por outra pessoa. Recarregue e tente de novo.')).toBeInTheDocument();
    expect(await last(fake, 'PUT', '/prescriptions/rx-draft')).toEqual({ professional_id: MARIA.id, items: [CLOREXIDINA, IBUPROFENO], guidance: 'Evitar alimentos quentes nas primeiras 24 horas.', version: 1 });
    await userEvent.click(form.getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('form', { name: 'Editar receita' })).not.toBeInTheDocument();
  });

  it('RN-PRO-046: issuing asks first and sends the version; a refusal (no CRO/UF) shows in the dialog', async () => {
    let refuse = true;
    const fake = renderTab({
      handlers: {
        'POST /prescriptions/rx-draft/issue': () => (refuse ? problem(422, 'PROFESSIONAL_LICENSE_REQUIRED', 'Cadastre o CRO/UF do profissional para emitir o documento.') : Response.json({ data: ISSUED })),
      },
    });
    await openTab();

    await userEvent.click((await card('Receita de 23/12/2026')).getByRole('button', { name: 'Emitir' }));
    const dialog = screen.getByRole('dialog', { name: 'Emitir a receita?' });
    expect(within(dialog).getByText(/não se edita/)).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Emitir' }));
    expect(await within(dialog).findByText('Cadastre o CRO/UF do profissional para emitir o documento.')).toBeInTheDocument();

    refuse = false;
    await userEvent.click(within(dialog).getByRole('button', { name: 'Emitir' }));
    expect(await last(fake, 'POST', '/prescriptions/rx-draft/issue')).toEqual({ version: 1 });
    await vi.waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('RN-PRO-046: a draft of another professional is not issued here, and says who issues it', async () => {
    renderTab({ prescriptions: [{ ...DRAFT, professional_id: RAFAEL.user_id, professional_name: 'Dr. Rafael Couto', may_issue: false }] });
    await openTab();

    const draft = await card('Receita de 23/12/2026');
    expect(draft.queryByRole('button', { name: 'Emitir' })).not.toBeInTheDocument();
    expect(draft.getByText('Só Dr. Rafael Couto pode emiti-la.')).toBeInTheDocument();
  });

  it('RN-PRO-046: annulling asks the reason and sends it with the version; a missing reason shows on the field', async () => {
    const fake = renderTab({
      handlers: {
        'POST /prescriptions/rx-issued/annul': async (request) =>
          ((await bodyOf(request)) as { reason: string }).reason === ''
            ? problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'reason', code: 'CHANGE_REASON_REQUIRED', message: 'Informe o motivo.' }])
            : Response.json({ data: ANNULLED }),
      },
    });
    await openTab();

    await userEvent.click((await card('Receita de 25/11/2026')).getByRole('button', { name: 'Anular' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Anular esta receita?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular receita' }));
    expect(await within(dialog).findByText('Informe o motivo.')).toBeInTheDocument();

    await userEvent.type(within(dialog).getByLabelText('Motivo'), 'Posologia errada');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular receita' }));
    expect(await last(fake, 'POST', '/prescriptions/rx-issued/annul')).toEqual({ version: 2, reason: 'Posologia errada' });
    await vi.waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
  });

  it('RN-PRO-046: removing a draft asks first and sends the version', async () => {
    const fake = renderTab({ handlers: { 'DELETE /prescriptions/rx-draft': () => new Response(null, { status: 204 }) } });
    await openTab();

    await userEvent.click((await card('Receita de 23/12/2026')).getByRole('button', { name: 'Excluir' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Excluir este rascunho?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir rascunho' }));

    expect(await last(fake, 'DELETE', '/prescriptions/rx-draft')).toEqual({ version: 1 });
  });

  it('RN-PRO-046: an annulled prescription starts a new draft with its items and guidance', async () => {
    const fake = renderTab({ handlers: { [`POST /patients/${ID}/prescriptions`]: () => Response.json({ data: DRAFT }, { status: 201 }) } });
    await openTab();

    await userEvent.click((await card('Receita de 10/11/2026')).getByRole('button', { name: 'Nova receita a partir desta' }));
    const form = within(screen.getByRole('form', { name: 'Nova receita' }));
    expect(item(form, 'Uso externo, item 1').getByLabelText('Medicamento')).toHaveValue('Digluconato de clorexidina');
    await userEvent.click(form.getByRole('button', { name: 'Salvar rascunho' }));

    expect(await last(fake, 'POST', `/patients/${ID}/prescriptions`)).toEqual({ professional_id: MARIA.id, items: [CLOREXIDINA], guidance: 'Não engolir.' });
  });

  it('RN-PRO-044: an issued prescription prints the PDF of the server in a new tab; a failure closes it and shows why', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:receita') });
    let fail = false;
    renderTab({
      handlers: {
        'GET /prescriptions/rx-issued/pdf': () =>
          fail ? problem(503, 'DOCUMENT_RENDERER_UNAVAILABLE', 'Não foi possível gerar o PDF agora. Tente de novo em instantes.') : new Response(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), { headers: { 'Content-Type': 'application/pdf' } }),
      },
    });
    await openTab();

    const issued = await card('Receita de 25/11/2026');
    await userEvent.click(issued.getByRole('button', { name: 'Imprimir (PDF)' }));
    await vi.waitFor(() => expect(target.location.href).toBe('blob:receita'));

    fail = true;
    await userEvent.click(issued.getByRole('button', { name: 'Imprimir (PDF)' }));
    expect(await issued.findByText('Não foi possível gerar o PDF agora. Tente de novo em instantes.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-PRO-046: without clinical.documents the prescriptions are read and printed, never drafted or annulled', async () => {
    renderTab({ keys: [...ALL_KEYS, 'clinical.view'] });
    await openTab();

    const issued = await card('Receita de 25/11/2026');
    expect(issued.getAllByRole('button').map((button) => button.textContent)).toEqual(['Imprimir (PDF)']);
    expect((await card('Receita de 23/12/2026')).queryByRole('button')).not.toBeInTheDocument();
    expect((await card('Receita de 10/11/2026')).queryByRole('button')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Nova receita' })).not.toBeInTheDocument();
  });

  it('RN-PRO-042: one form at a time, and a failure to load the prescriptions shows its message', async () => {
    renderTab({ handlers: { [`GET /patients/${ID}/prescriptions`]: () => problem(404, 'PATIENT_NOT_FOUND', 'Paciente não encontrado.') } });
    await openTab();

    expect(await screen.findByText('Paciente não encontrado.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: '+ Nova receita' }));
    expect(screen.queryByRole('button', { name: '+ Novo atestado' })).not.toBeInTheDocument();
  });
});
