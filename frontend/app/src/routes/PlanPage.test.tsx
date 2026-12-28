import type { TreatmentPlan } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';
import { ANTIGA, BEM_ESTAR, CLAREAMENTO, DRAFT, ENDO, PARTICULAR, PROCEDURES, REFUSED } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const KEYS = [...ALL_KEYS, 'clinical.view', 'plans.view', 'plans.create'];
const NOW = new Date('2026-12-26T12:00:00Z');

function renderPlan({ plan = DRAFT, keys = KEYS, handlers = {} }: { plan?: TreatmentPlan; keys?: string[]; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR, ANTIGA] }),
    'GET /procedures': (request) => Response.json({ data: PROCEDURES[new URL(request.url).searchParams.get('table_id') ?? ''] ?? [] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET /treatment-plans/${plan.id}`]: () => Response.json({ data: plan }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}/planos/${plan.id}`] })} api={fake.api} />);

  return fake;
}

const items = async () => within(await screen.findByRole('list', { name: 'Itens do orçamento' }));
const summary = () => within(screen.getByRole('region', { name: 'Resumo' }));
const lastPut = (fake: ReturnType<typeof fakeApi>) => bodyOf(fake.requests.filter((request) => request.method === 'PUT').at(-1));
const saved = (plan: TreatmentPlan) => () => Response.json({ data: { ...plan, version: plan.version + 1 } });

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-PLA-020: the quote of a patient', () => {
  it('RN-PLA-013: shows the stages, the items with tooth, face or region, and the summary with the discount', async () => {
    renderPlan();

    expect(await screen.findByRole('heading', { name: 'Orçamento #2026-014' })).toBeInTheDocument();
    expect(screen.getByText('Rascunho')).toBeInTheDocument();
    expect(screen.getByText('Mariana Lopes · tabela Particular · criado em 28/10/2026 por Dra. Maria Teles')).toBeInTheDocument();
    const steps = within(screen.getByRole('list', { name: 'Etapas do plano' }));
    expect(steps.getAllByRole('listitem').map((step) => step.textContent)).toEqual(['1OrçamentoItens e valores', '2AprovaçãoParcelas combinadas', '3Tratamento e pagamentosReceber e marcar realizado']);

    const list = await items();
    expect(list.getAllByRole('listitem').map((item) => within(item).getAllByText(/./)[1]?.textContent)).toEqual(['Restauração em resina composta', 'Tratamento endodôntico (molar)', 'Profilaxia e aplicação de flúor']);
    expect(list.getByText('Dente 26 · face O/I · 1 × R$ 280,00')).toBeInTheDocument();
    expect(list.getByText('Dente 36 · 1 × R$ 850,00')).toBeInTheDocument();
    expect(list.getByText('Boca toda · 1 × R$ 154,56')).toBeInTheDocument();
    expect(list.getByText('BT')).toBeInTheDocument();

    expect(summary().getByText('R$ 1.284,56')).toBeInTheDocument();
    expect(summary().getByText('− R$ 50,00')).toBeInTheDocument();
    expect(summary().getByText('R$ 1.234,56')).toBeInTheDocument();
    expect(summary().getByText('Válido até 27/11/2026.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '‹ Mariana Lopes' })).toHaveAttribute('href', `/pacientes/${ID}?aba=planos`);
    expect(screen.getByRole('button', { name: 'Aprovar plano' })).toBeEnabled();
  });

  it('RN-PLA-024: a refused quote is read-only, with who registered the refusal and the reason', async () => {
    renderPlan({ plan: REFUSED });

    expect(await screen.findByText('Recusado pelo paciente em 09/12/2026 às 14:30. Registrado por Juliana Prado. Motivo: preferiu fazer só a profilaxia agora.')).toBeInTheDocument();
    expect(screen.getByText('Orçamento recusado')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Adicionar procedimento' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Salvar orçamento' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Paciente recusou' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Editar/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Aprovar plano' })).not.toBeInTheDocument();
    expect(summary().getByText('30 dias, até 25/01/2027')).toBeInTheDocument();
  });
});

describe('RN-PLA-010: items of the quote', () => {
  it('RN-PLA-010: adds a procedure of the plan table with tooth and faces, and saves every item at once', async () => {
    const fake = renderPlan({ handlers: { [`PUT /treatment-plans/${DRAFT.id}`]: saved(DRAFT) } });

    await userEvent.click(await screen.findByRole('button', { name: '+ Adicionar procedimento' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Adicionar procedimento' }));
    const select = dialog.getByLabelText('Procedimento');
    await dialog.findByRole('option', { name: 'Restauração em resina composta · R$ 280,00' });
    expect(within(select).getAllByRole('option').map((option) => option.textContent)).toEqual([
      'Escolha o procedimento',
      'Restauração em resina composta · R$ 280,00',
      'Tratamento endodôntico (molar) · R$ 850,00',
      'Profilaxia e aplicação de flúor · R$ 154,56',
    ]);
    await userEvent.type(dialog.getByLabelText('Buscar procedimento'), 'endo');
    expect(within(select).getAllByRole('option')).toHaveLength(2);
    await userEvent.selectOptions(select, ENDO);
    expect(dialog.getByLabelText('Descrição')).toHaveValue('Tratamento endodôntico (molar)');
    expect(dialog.getByLabelText('Valor unitário (R$)')).toHaveValue('850,00');
    await userEvent.click(dialog.getByLabelText('Dente(s)'));
    await userEvent.type(dialog.getByLabelText('Dentes (FDI)'), '46');
    await userEvent.click(dialog.getByLabelText('O/I'));
    await userEvent.click(dialog.getByLabelText('M'));
    await userEvent.clear(dialog.getByLabelText('Quantidade'));
    await userEvent.type(dialog.getByLabelText('Quantidade'), '2');
    await userEvent.click(dialog.getByRole('button', { name: 'Adicionar ao orçamento' }));

    expect((await items()).getByText('Dente 46 · faces M, O/I · 2 × R$ 850,00')).toBeInTheDocument();
    expect(summary().getByText('R$ 2.984,56')).toBeInTheDocument();
    expect(screen.getByText('Alterações não salvas.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));

    expect(await screen.findByText('Orçamento salvo.')).toBeInTheDocument();
    expect(await lastPut(fake)).toEqual({
      version: 4,
      plan_date: '2026-10-28',
      notes: 'Endodontia em 2 sessões.',
      validity_days: 30,
      discount: { kind: 'amount', value: 5000 },
      items: [
        { id: 'it-1', description: 'Restauração em resina composta', unit_price_cents: 28000, quantity: 1, teeth: [26], region: null, faces: ['O'] },
        { id: 'it-2', description: 'Tratamento endodôntico (molar)', unit_price_cents: 85000, quantity: 1, teeth: [36], region: null, faces: [] },
        { id: 'it-3', description: 'Profilaxia e aplicação de flúor', unit_price_cents: 15456, quantity: 1, teeth: [], region: 'whole_mouth', faces: [] },
        { procedure_id: ENDO, description: 'Tratamento endodôntico (molar)', unit_price_cents: 85000, quantity: 2, teeth: [46], region: null, faces: ['M', 'O'] },
      ],
    });
  });

  it('RN-PLA-013: refuses a tooth outside the FDI numbering and every broken field of the item at once', async () => {
    renderPlan();

    await userEvent.click(await screen.findByRole('button', { name: '+ Adicionar procedimento' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Adicionar procedimento' }));
    await userEvent.click(dialog.getByLabelText('Dente(s)'));
    await userEvent.type(dialog.getByLabelText('Dentes (FDI)'), '19');
    await userEvent.clear(dialog.getByLabelText('Quantidade'));
    await userEvent.type(dialog.getByLabelText('Quantidade'), '100');
    await userEvent.click(dialog.getByRole('button', { name: 'Adicionar ao orçamento' }));

    expect(dialog.getByText('Escolha o procedimento.')).toBeInTheDocument();
    expect(dialog.getByText('Dente inválido: use a numeração FDI (11 a 48 ou 51 a 85).')).toBeInTheDocument();
    expect(dialog.getByText('A quantidade vai de 1 a 99.')).toBeInTheDocument();
    expect(screen.getByRole('dialog', { name: 'Adicionar procedimento' })).toBeInTheDocument();
  });

  it('RN-PLA-011: edits an item (region, quantity, value) and removes another', async () => {
    const fake = renderPlan({ handlers: { [`PUT /treatment-plans/${DRAFT.id}`]: saved(DRAFT) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Editar Restauração em resina composta' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Editar procedimento' }));
    expect(dialog.getByText('Restauração em resina composta', { selector: 'p' })).toBeInTheDocument();
    expect(dialog.getByLabelText('Dentes (FDI)')).toHaveValue('26');
    await userEvent.click(dialog.getByLabelText('Região'));
    await userEvent.selectOptions(dialog.getByRole('combobox', { name: 'Região' }), 'upper_arch');
    await userEvent.clear(dialog.getByLabelText('Valor unitário (R$)'));
    await userEvent.type(dialog.getByLabelText('Valor unitário (R$)'), '300');
    await userEvent.click(dialog.getByRole('button', { name: 'Salvar procedimento' }));
    await userEvent.click(screen.getByRole('button', { name: 'Remover Tratamento endodôntico (molar)' }));

    expect((await items()).getAllByRole('listitem')).toHaveLength(2);
    expect(screen.getByText('Arcada superior · 1 × R$ 300,00')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));
    const body = (await lastPut(fake)) as { items: unknown[] };
    expect(body.items).toEqual([
      { id: 'it-1', description: 'Restauração em resina composta', unit_price_cents: 30000, quantity: 1, teeth: [], region: 'upper_arch', faces: [] },
      { id: 'it-3', description: 'Profilaxia e aplicação de flúor', unit_price_cents: 15456, quantity: 1, teeth: [], region: 'whole_mouth', faces: [] },
    ]);
  });

  it('shows the refusals of the server on the item and the field they belong to', async () => {
    renderPlan({
      handlers: {
        [`PUT /treatment-plans/${DRAFT.id}`]: () =>
          problem(422, 'VALIDATION', 'Erro', [
            { field: 'items.1.unit_price_cents', code: 'PLAN_ITEM_PRICE_INVALID', message: 'O valor vai de R$ 0,00 a R$ 9.999.999,99.' },
            { field: 'notes', code: 'PLAN_NOTES_TOO_LONG', message: 'A observação pode ter no máximo 1.000 caracteres.' },
          ]),
      },
    });

    await userEvent.type(await screen.findByLabelText(/Observação/), ' Retorno em 7 dias.');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));

    const endo = within(await screen.findByRole('listitem', { name: 'Tratamento endodôntico (molar)' }));
    expect(await endo.findByText('O valor vai de R$ 0,00 a R$ 9.999.999,99.')).toBeInTheDocument();
    expect(screen.getByText('A observação pode ter no máximo 1.000 caracteres.')).toBeInTheDocument();
  });
});

describe('RN-PLA-012: discount, table and terms', () => {
  it('RN-PLA-012: a discount in percent follows the subtotal, rounded with half a cent up, and is saved in hundredths', async () => {
    const fake = renderPlan({ handlers: { [`PUT /treatment-plans/${DRAFT.id}`]: saved(DRAFT) } });

    await userEvent.selectOptions(await screen.findByLabelText('Desconto'), 'percent');
    await userEvent.type(screen.getByLabelText('Percentual (%)'), '12,5');

    expect(summary().getByText('Desconto (12,5%)')).toBeInTheDocument();
    expect(summary().getByText('− R$ 160,57')).toBeInTheDocument();
    expect(summary().getByText('R$ 1.123,99')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));
    expect(await lastPut(fake)).toMatchObject({ discount: { kind: 'percent', value: 1250 } });

    await userEvent.selectOptions(screen.getByLabelText('Desconto'), 'none');
    expect(summary().getByText('R$ 0,00')).toBeInTheDocument();
  });

  it('RN-PLA-015: a new table keeps the copied values and offers the new ones item by item or all at once', async () => {
    const fake = renderPlan({ plan: { ...DRAFT, items: [...DRAFT.items, { id: 'it-4', procedure_id: CLAREAMENTO, description: 'Clareamento a laser', unit_price_cents: 90000, quantity: 1, total_cents: 90000, teeth: [], region: null, faces: [], status: 'pending', done_units: 0, cancellation: null, executions: [] }] }, handlers: { [`PUT /treatment-plans/${DRAFT.id}`]: saved(DRAFT) } });

    const table = await screen.findByLabelText('Tabela de preço');
    await screen.findByRole('option', { name: 'Convênio Bem-Estar' });
    expect(within(table).getAllByRole('option').map((option) => option.textContent)).toEqual(['Particular', 'Convênio Bem-Estar']);
    await userEvent.selectOptions(table, BEM_ESTAR.id);

    expect(await screen.findByText(/A tabela mudou para Convênio Bem-Estar/)).toBeInTheDocument();
    const resina = within(screen.getByRole('listitem', { name: 'Restauração em resina composta' }));
    expect(await resina.findByRole('button', { name: 'Usar R$ 210,00' })).toBeInTheDocument();
    expect(within(screen.getByRole('listitem', { name: 'Tratamento endodôntico (molar)' })).queryByRole('button', { name: /^Usar/ })).not.toBeInTheDocument();
    expect(within(screen.getByRole('listitem', { name: 'Profilaxia e aplicação de flúor' })).getByText('Sem preço na nova tabela.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Atualizar todos os valores' })).not.toBeInTheDocument();
    await userEvent.click(resina.getByRole('button', { name: 'Usar R$ 210,00' }));

    expect(resina.getByText('Dente 26 · face O/I · 1 × R$ 210,00')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));
    expect(await lastPut(fake)).toMatchObject({ price_table_id: BEM_ESTAR.id, items: [{ id: 'it-1', unit_price_cents: 21000 }, { id: 'it-2' }, { id: 'it-3' }, { id: 'it-4' }] });
  });

  it('RN-PLA-015: "Atualizar todos os valores" takes the new price of every item that has one', async () => {
    const two = { ...DRAFT, items: [DRAFT.items[0], { ...DRAFT.items[0], id: 'it-9', unit_price_cents: 25000, teeth: [27] }] as TreatmentPlan['items'] };
    renderPlan({ plan: two });

    await screen.findByRole('option', { name: 'Convênio Bem-Estar' });
    await userEvent.selectOptions(screen.getByLabelText('Tabela de preço'), BEM_ESTAR.id);
    await userEvent.click(await screen.findByRole('button', { name: 'Atualizar todos os valores' }));

    expect(screen.getByText('Dente 26 · face O/I · 1 × R$ 210,00')).toBeInTheDocument();
    expect(screen.getByText('Dente 27 · face O/I · 1 × R$ 210,00')).toBeInTheDocument();
    expect(summary().getByText('R$ 420,00')).toBeInTheDocument();
  });

  it('RN-PLA-002: the responsible changes only with plans.change_responsible, and is sent only when changed', async () => {
    const fake = renderPlan({ keys: [...KEYS, 'plans.change_responsible'], handlers: { [`PUT /treatment-plans/${DRAFT.id}`]: saved(DRAFT) } });

    await screen.findByRole('option', { name: 'Dr. Rafael Couto' });
    await userEvent.selectOptions(screen.getByLabelText('Responsável'), RAFAEL.user_id);
    await userEvent.clear(screen.getByLabelText('Validade (dias)'));
    await userEvent.type(screen.getByLabelText('Validade (dias)'), '400');
    expect(screen.getByText('A validade vai de 1 a 365 dias.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Salvar orçamento' })).toBeDisabled();
    await userEvent.clear(screen.getByLabelText('Validade (dias)'));
    await userEvent.type(screen.getByLabelText('Validade (dias)'), '60');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar orçamento' }));

    expect(await lastPut(fake)).toMatchObject({ responsible_id: RAFAEL.user_id, validity_days: 60 });
  });

  it('RN-IAM-026: without plans.change_responsible the responsible is only shown', async () => {
    renderPlan();

    expect(await screen.findByText('Responsável')).toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: 'Responsável' })).not.toBeInTheDocument();
  });

  it('"Descartar alterações" brings back what was saved', async () => {
    renderPlan();

    await userEvent.click(await screen.findByRole('button', { name: 'Remover Restauração em resina composta' }));
    expect((await items()).getAllByRole('listitem')).toHaveLength(2);
    await userEvent.click(screen.getByRole('button', { name: 'Descartar alterações' }));

    expect((await items()).getAllByRole('listitem')).toHaveLength(3);
    expect(screen.getByText('Nenhuma alteração.')).toBeInTheDocument();
  });
});

describe('RN-PLA-024: refusal and discard', () => {
  it('RN-PLA-024: registers the refusal of the patient with an optional reason', async () => {
    const fake = renderPlan({
      handlers: { [`POST /treatment-plans/${DRAFT.id}/refusal`]: () => Response.json({ data: { ...REFUSED, id: DRAFT.id, number: DRAFT.number, refusal: { reason: 'Vai pensar.', by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-26T09:00:00-03:00' } } }) },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Paciente recusou' }));
    const dialog = within(screen.getByRole('dialog', { name: 'O paciente recusou o orçamento?' }));
    await userEvent.type(dialog.getByLabelText('Motivo da recusa (opcional)'), 'Vai pensar.');
    await userEvent.click(dialog.getByRole('button', { name: 'Registrar recusa' }));

    expect(await screen.findByText('Recusado pelo paciente em 26/12/2026 às 09:00. Registrado por Dra. Maria Teles. Motivo: Vai pensar.')).toBeInTheDocument();
    expect(await bodyOf(fake.requests.find((request) => request.method === 'POST'))).toEqual({ version: 4, reason: 'Vai pensar.' });
  });

  it('RN-PLA-040: discards the quote and goes back to the plans of the patient; with unsaved changes it asks to save first', async () => {
    const fake = renderPlan({
      handlers: {
        [`DELETE /treatment-plans/${DRAFT.id}`]: () => new Response(null, { status: 204 }),
        [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
        [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { current: null, versions: [], link: null } }),
        [`GET /patients/${ID}/treatment-plans`]: () => Response.json({ data: [] }),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Remover Restauração em resina composta' }));
    expect(screen.getByRole('button', { name: 'Excluir orçamento' })).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: 'Descartar alterações' }));
    await userEvent.click(screen.getByRole('button', { name: 'Excluir orçamento' }));
    const dialog = within(screen.getByRole('alertdialog', { name: 'Excluir o orçamento #2026-014?' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Excluir orçamento' }));

    expect(await screen.findByText('Nenhum plano ainda.')).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Planos' })).toHaveAttribute('aria-selected', 'true');
    expect(await bodyOf(fake.requests.find((request) => request.method === 'DELETE'))).toEqual({ version: 4 });
  });

  it('shows the refusal of the server inside the dialog', async () => {
    renderPlan({ handlers: { [`DELETE /treatment-plans/${DRAFT.id}`]: () => problem(409, 'VERSION_CONFLICT', 'Este orçamento foi alterado por outra pessoa. Recarregue a página.') } });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir orçamento' }));
    const dialog = within(screen.getByRole('alertdialog', { name: 'Excluir o orçamento #2026-014?' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Excluir orçamento' }));

    expect(await dialog.findByRole('alert')).toBeInTheDocument();
  });

  it('a plan of another patient or that does not exist shows "Plano não encontrado."', async () => {
    renderPlan({ handlers: { [`GET /treatment-plans/${DRAFT.id}`]: () => problem(404, 'PLAN_NOT_FOUND', 'Plano não encontrado.') } });

    expect(await screen.findByText('Plano não encontrado.')).toBeInTheDocument();
  });
});
