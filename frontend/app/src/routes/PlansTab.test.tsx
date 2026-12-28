import type { TreatmentPlan } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';
import { APPROVED, BEM_ESTAR, DRAFT, EXPIRED, PARTICULAR, PROCEDURES, REFUSED } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const PLANS = [...ALL_KEYS, 'clinical.view', 'plans.view', 'plans.create'];
const NOW = new Date('2026-12-26T12:00:00Z');

function renderRecord({ plans = [EXPIRED, DRAFT, REFUSED], keys = PLANS, user = MARIA, patient = MARIANA_RECORD, handlers = {} }: { plans?: TreatmentPlan[]; keys?: string[]; user?: typeof MARIA; patient?: typeof MARIANA_RECORD; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR] }),
    'GET /procedures': (request) => Response.json({ data: PROCEDURES[new URL(request.url).searchParams.get('table_id') ?? ''] ?? [] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: patient }),
    [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { current: null, versions: [], link: null } }),
    [`GET /patients/${ID}/treatment-plans`]: () => Response.json({ data: plans }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}`] })} api={fake.api} />);

  return fake;
}

async function openTab() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Planos' }));
}

const card = async (name: string) => within(await screen.findByRole('listitem', { name: new RegExp(`^${name}`) }));

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-PLA-020: plans in the record', () => {
  it('RN-PLA-026: lists each quote with value, responsible, table and situation, "Vencido" past the validity and "Recusado" when refused', async () => {
    renderRecord();
    await openTab();

    const draft = await card('Orçamento #2026-014');
    expect(draft.getByText('Orçamento')).toBeInTheDocument();
    expect(draft.getByText('Criado em 28/10/2026 · Dra. Maria Teles · Particular')).toBeInTheDocument();
    expect(draft.getByText('R$ 1.234,56')).toBeInTheDocument();
    expect(draft.getByRole('link', { name: 'Abrir o orçamento #2026-014' })).toHaveAttribute('href', `/pacientes/${ID}/planos/pl-014`);

    expect((await card('Orçamento #2026-021')).getByText('Vencido')).toBeInTheDocument();
    const refused = await card('Orçamento #2026-009');
    expect(refused.getByText('Recusado')).toBeInTheDocument();
    expect(refused.getByText('Recusado pelo paciente · sem parcelas')).toBeInTheDocument();
  });

  it('RN-FIN-020: an approved plan shows what was paid, what is left and the overdue value', async () => {
    const settled = { ...APPROVED, id: 'pl-041', number: '2025-041', status: 'concluded' as const };
    const fake = renderRecord({
      plans: [APPROVED, settled, { ...DRAFT, id: 'pl-030', number: '2026-030' }],
      handlers: {
        [`GET /patients/${ID}/receivables`]: () =>
          Response.json({
            data: {
              patient_id: ID,
              open_cents: 82304,
              overdue_cents: 41152,
              overdue_installments: 1,
              defaulting: true,
              plans: [
                { plan_id: APPROVED.id, number: APPROVED.number, approved_on: '2026-11-01', total_cents: 123456, paid_cents: 41152, open_cents: 82304, overdue_cents: 41152, settled: false, cancelled: false },
                { plan_id: 'pl-041', number: '2025-041', approved_on: '2025-03-10', total_cents: 48000, paid_cents: 48000, open_cents: 0, overdue_cents: 0, settled: true, cancelled: false },
              ],
            },
          }),
      },
    });
    await openTab();

    const approved = await card('Plano #2026-014');
    expect(approved.getByText('Aprovado')).toBeInTheDocument();
    expect(approved.getByText('Aprovado em 01/11/2026 · Dra. Maria Teles · Particular')).toBeInTheDocument();
    expect(await approved.findByText(/Pago R\$ 411,52 de R\$ 1\.234,56/)).toHaveTextContent('Pago R$ 411,52 de R$ 1.234,56 · R$ 411,52 em atraso');
    expect(approved.getByText('Falta pagar')).toBeInTheDocument();
    expect(approved.getByText('R$ 823,04')).toBeInTheDocument();
    expect(approved.getByRole('link', { name: 'Abrir o plano #2026-014' })).toBeInTheDocument();
    const concluded = await card('Plano #2025-041');
    expect(concluded.getByText('Concluído')).toBeInTheDocument();
    expect(concluded.getByText('Pago R$ 480,00 de R$ 480,00 · quitado')).toBeInTheDocument();
    expect((await card('Orçamento #2026-030')).getByText('Orçamento · sem parcelas')).toBeInTheDocument();
    expect(fake.requests.filter((request) => request.url.endsWith('/receivables'))).toHaveLength(1);
  });

  it('TP-3: a list of quotes only does not ask for the receivables', async () => {
    const fake = renderRecord();
    await openTab();

    await card('Orçamento #2026-014');
    expect(fake.requests.some((request) => request.url.endsWith('/receivables'))).toBe(false);
  });

  it('shows the empty list, and hides "+ Novo plano" without plans.create', async () => {
    renderRecord({ plans: [], keys: [...ALL_KEYS, 'clinical.view', 'plans.view'] });
    await openTab();

    expect(await screen.findByText('Nenhum plano ainda.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Novo plano' })).not.toBeInTheDocument();
  });

  it('RN-PLA-001: with plans.view and without clinical.view, the record shows only Planos and Dados', async () => {
    renderRecord({ keys: [...ALL_KEYS, 'plans.view'], user: JULIANA });

    const tabs = within(await screen.findByRole('tablist', { name: 'Seções da ficha' }));
    expect(tabs.getAllByRole('tab').map((tab) => tab.textContent)).toEqual(['Planos', 'Dados']);
    expect(await card('Orçamento #2026-014')).toBeTruthy();
  });

  it('RN-IAM-026: a collaborator without plans.change_responsible does not create plans', async () => {
    renderRecord({ keys: [...PLANS], user: JULIANA });
    await openTab();

    await card('Orçamento #2026-014');
    expect(screen.queryByRole('button', { name: '+ Novo plano' })).not.toBeInTheDocument();
  });

  it('shows no plan of a removed patient', async () => {
    renderRecord({ patient: { ...MARIANA_RECORD, removed_at: '2026-12-20T13:00:00.000Z' } });
    await openTab();

    expect(await screen.findByText('Paciente excluído: os planos não ficam disponíveis.')).toBeInTheDocument();
  });
});

describe('RN-PLA-002: a new quote', () => {
  it('RN-PLA-003: a professional stays the responsible, the table suggested is the patient\'s, and the new quote opens', async () => {
    const created: TreatmentPlan = { ...DRAFT, id: 'pl-new', number: '2026-030', items: [], discount: null, notes: null, price_table_id: BEM_ESTAR.id, price_table: { id: BEM_ESTAR.id, name: 'Convênio Bem-Estar', active: true, particular: false }, version: 1 };
    const fake = renderRecord({
      patient: { ...MARIANA_RECORD, price_table_id: BEM_ESTAR.id },
      handlers: {
        [`POST /patients/${ID}/treatment-plans`]: () => Response.json({ data: created }, { status: 201 }),
        'GET /treatment-plans/pl-new': () => Response.json({ data: created }),
      },
    });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo plano' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Novo orçamento' }));
    expect(dialog.getByText('Você fica como responsável pelo plano.')).toBeInTheDocument();
    expect(dialog.queryByLabelText('Responsável')).not.toBeInTheDocument();
    expect(await dialog.findByRole('option', { name: 'Convênio Bem-Estar' })).toBeInTheDocument();
    expect(dialog.getByLabelText('Tabela de preço')).toHaveValue(BEM_ESTAR.id);
    await userEvent.click(dialog.getByRole('button', { name: 'Criar orçamento' }));

    expect(await screen.findByRole('heading', { name: 'Orçamento #2026-030' })).toBeInTheDocument();
    const post = fake.requests.find((request) => request.method === 'POST');
    expect(await bodyOf(post)).toEqual({ responsible_id: null, price_table_id: BEM_ESTAR.id });
  });

  it('RN-PLA-002: with plans.change_responsible the responsible is chosen, and the refusal shows on the field', async () => {
    const fake = renderRecord({
      keys: [...PLANS, 'plans.change_responsible'],
      user: JULIANA,
      handlers: {
        [`POST /patients/${ID}/treatment-plans`]: () => problem(422, 'PLAN_RESPONSIBLE_REQUIRED', 'Erro', [{ field: 'responsible_id', code: 'PLAN_RESPONSIBLE_REQUIRED', message: 'Escolha o profissional responsável pelo plano.' }]),
      },
    });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo plano' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Novo orçamento' }));
    expect(await dialog.findByRole('option', { name: 'Particular' })).toBeInTheDocument();
    expect(dialog.getByLabelText('Tabela de preço')).toHaveValue(PARTICULAR.id);
    await userEvent.click(dialog.getByRole('button', { name: 'Criar orçamento' }));
    expect(await dialog.findByText('Escolha o profissional responsável pelo plano.')).toBeInTheDocument();

    await userEvent.selectOptions(dialog.getByLabelText('Responsável'), RAFAEL.user_id);
    await userEvent.click(dialog.getByRole('button', { name: 'Criar orçamento' }));
    const posts = fake.requests.filter((request) => request.method === 'POST');
    expect(await bodyOf(posts.at(-1))).toEqual({ responsible_id: RAFAEL.user_id, price_table_id: PARTICULAR.id });
  });
});
