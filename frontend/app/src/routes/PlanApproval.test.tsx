import type { InstallmentTerms, TreatmentPlan } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { addDays } from '../plans';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';
import { ACCOUNT, APPROVED, BEM_ESTAR, DRAFT, PARTICULAR, PROCEDURES } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const KEYS = [...ALL_KEYS, 'clinical.view', 'plans.view', 'plans.create'];
const NOW = new Date('2026-12-09T15:00:00Z');

/** The same day some months later (the tests never reach a month without that day). */
const monthly = (first: string, months: number) => {
  const [year, month, day] = first.split('-').map(Number) as [number, number, number];

  return new Date(Date.UTC(year, month - 1 + months, day)).toISOString().slice(0, 10);
};

/** The even split of the server (RN-FIN-001, 002), monthly from the first due date. */
function proposal(request: Request): Response {
  const query = new URL(request.url).searchParams;
  const count = Number(query.get('installments_count'));
  const first = query.get('first_due_date') ?? '2026-12-09';
  const share = Math.floor(DRAFT.total_cents / count);
  const installments: InstallmentTerms[] = Array.from({ length: count }, (_, index) => ({
    number: index + 1,
    amount_cents: index === 0 ? DRAFT.total_cents - share * (count - 1) : share,
    due_date: monthly(first, index),
    payment_method: (query.get('payment_method') ?? 'pix') as InstallmentTerms['payment_method'],
  }));

  return Response.json({ data: { total_cents: DRAFT.total_cents, installments } });
}

function renderPlan({ plan = DRAFT, keys = KEYS, handlers = {} }: { plan?: TreatmentPlan; keys?: string[]; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR] }),
    'GET /procedures': (request) => Response.json({ data: PROCEDURES[new URL(request.url).searchParams.get('table_id') ?? ''] ?? [] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET /treatment-plans/${plan.id}`]: () => Response.json({ data: plan }),
    [`GET /treatment-plans/${plan.id}/installment-proposal`]: proposal,
    [`GET /treatment-plans/${plan.id}/installments`]: () => Response.json({ data: ACCOUNT }),
    [`GET /patients/${ID}/receivables`]: () => Response.json({ data: { patient_id: ID, open_cents: 0, overdue_cents: 0, overdue_installments: 0, defaulting: false, plans: [] } }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}/planos/${plan.id}`] })} api={fake.api} />);

  return fake;
}

const lines = () => within(screen.getByRole('list', { name: 'Parcelas propostas' }));
const amounts = () => lines().getAllByLabelText('Valor (R$)').map((input) => (input as HTMLInputElement).value);
const posted = (fake: ReturnType<typeof fakeApi>) => bodyOf(fake.requests.filter((request) => request.method === 'POST').at(-1));

async function startApproval(count = '3', method = 'credit_card') {
  await userEvent.click(await screen.findByRole('button', { name: 'Aprovar plano' }));
  await userEvent.selectOptions(screen.getByLabelText('Parcelas'), count);
  await userEvent.selectOptions(screen.getByLabelText('Forma de pagamento'), method);
  await screen.findByRole('list', { name: 'Parcelas propostas' });
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('RN-PLA-021: approving a quote with its installments', () => {
  it('RN-FIN-001: the server proposes the even split, cents on the first, and the approval sends the installments as shown', async () => {
    const fake = renderPlan({ handlers: { [`POST /treatment-plans/${DRAFT.id}/approval`]: () => Response.json({ data: APPROVED }) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Aprovar plano' }));
    expect(screen.getByRole('heading', { name: 'Orçamento #2026-014' })).toBeInTheDocument();
    expect(screen.getByText('Aprovando')).toBeInTheDocument();
    expect(within(screen.getByRole('list', { name: 'Etapas do plano' })).getByRole('listitem', { current: 'step' })).toHaveTextContent('Aprovação');
    expect(screen.getByText('Escolha a forma de pagamento para ver as parcelas.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Confirmar aprovação' })).toBeDisabled();
    expect(screen.getByLabelText('1º vencimento')).toHaveValue('2026-12-09');

    await userEvent.selectOptions(screen.getByLabelText('Parcelas'), '3');
    await userEvent.selectOptions(screen.getByLabelText('Forma de pagamento'), 'credit_card');
    await screen.findByRole('list', { name: 'Parcelas propostas' });
    expect(amounts()).toEqual(['411,52', '411,52', '411,52']);
    expect(lines().getAllByLabelText('Vencimento').map((input) => (input as HTMLInputElement).value)).toEqual(['2026-12-09', '2027-01-09', '2027-02-09']);
    expect(screen.getByText('R$ 1.234,56 de R$ 1.234,56')).toBeInTheDocument();
    const asked = new URL(fake.requests.filter((request) => request.url.includes('installment-proposal')).at(-1)?.url ?? '').searchParams;
    expect(Object.fromEntries(asked)).toEqual({ installments_count: '3', first_due_date: '2026-12-09', payment_method: 'credit_card' });

    await userEvent.selectOptions(lines().getAllByLabelText('Forma')[0] as HTMLElement, 'pix');
    await userEvent.click(screen.getByRole('button', { name: 'Confirmar aprovação' }));

    expect(await posted(fake)).toEqual({
      version: 4,
      payment_method: 'credit_card',
      down_payment: false,
      installments: [
        { amount_cents: 41152, due_date: '2026-12-09', payment_method: 'pix' },
        { amount_cents: 41152, due_date: '2027-01-09', payment_method: 'credit_card' },
        { amount_cents: 41152, due_date: '2027-02-09', payment_method: 'credit_card' },
      ],
    });
    expect(await screen.findByRole('heading', { name: 'Plano #2026-014' })).toBeInTheDocument();
    expect(await screen.findByRole('list', { name: 'Parcelas do plano' })).toBeInTheDocument();
  });

  it('RN-FIN-003: a new value spreads the difference over the following installments; the last one cannot break the sum', async () => {
    renderPlan();
    await startApproval('3');

    const first = lines().getAllByLabelText('Valor (R$)')[0] as HTMLElement;
    await userEvent.clear(first);
    await userEvent.type(first, '434,56');
    await userEvent.tab();
    expect(amounts()).toEqual(['434,56', '400,00', '400,00']);

    const second = lines().getAllByLabelText('Valor (R$)')[1] as HTMLElement;
    await userEvent.clear(second);
    await userEvent.type(second, '300,01');
    await userEvent.tab();
    expect(amounts()).toEqual(['434,56', '300,01', '499,99']);

    const last = lines().getAllByLabelText('Valor (R$)')[2] as HTMLElement;
    await userEvent.clear(last);
    await userEvent.type(last, '500');
    await userEvent.tab();
    expect(amounts()).toEqual(['434,56', '300,01', '500,00']);
    expect(screen.getByText('A soma das parcelas precisa ser igual ao valor do plano.')).toBeInTheDocument();
    expect(screen.getByText('R$ 1.234,57 de R$ 1.234,56')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Confirmar aprovação' })).toBeDisabled();
  });

  it('RN-FIN-003: a value above what is left keeps the others, and a value that is not money says so', async () => {
    renderPlan();
    await startApproval('2');

    const first = lines().getAllByLabelText('Valor (R$)')[0] as HTMLElement;
    await userEvent.clear(first);
    await userEvent.type(first, '1300');
    await userEvent.tab();
    expect(amounts()).toEqual(['1.300,00', '617,28']);
    expect(screen.getByText('A soma das parcelas precisa ser igual ao valor do plano.')).toBeInTheDocument();

    await userEvent.clear(first);
    await userEvent.type(first, '12,345');
    await userEvent.tab();
    expect(screen.getByText('Valor inválido.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Confirmar aprovação' })).toBeDisabled();
  });

  it('RN-FIN-004: the down payment shows only to whoever records payments and goes with the approval', async () => {
    const fake = renderPlan({ keys: [...KEYS, 'payments.manage'], handlers: { [`POST /treatment-plans/${DRAFT.id}/approval`]: () => Response.json({ data: APPROVED }) } });
    await startApproval('2', 'pix');

    await userEvent.click(screen.getByRole('checkbox', { name: /1ª parcela paga agora \(entrada\)/ }));
    expect(lines().getByText('Entrada, paga hoje')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Confirmar aprovação' }));

    expect(await posted(fake)).toMatchObject({ payment_method: 'pix', down_payment: true });
  });

  it('RN-FIN-009: without payments.manage there is no down payment', async () => {
    renderPlan();
    await startApproval('2');

    expect(screen.queryByRole('checkbox', { name: /entrada/ })).not.toBeInTheDocument();
  });

  it('RN-FIN-003: the refusals of the server show by installment and at once', async () => {
    renderPlan({
      handlers: {
        [`POST /treatment-plans/${DRAFT.id}/approval`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
            { field: 'installments.1.due_date', code: 'INSTALLMENT_DUE_DATE_INVALID', message: 'Data inválida.' },
            { field: 'installments', code: 'INSTALLMENTS_TOTAL_MISMATCH', message: 'A soma das parcelas precisa ser igual ao valor do plano.' },
          ]),
      },
    });
    await startApproval('2');

    await userEvent.click(screen.getByRole('button', { name: 'Confirmar aprovação' }));

    expect(await within(screen.getByRole('listitem', { name: 'Parcela 2' })).findByText('Data inválida.')).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('A soma das parcelas precisa ser igual ao valor do plano.');
  });

  it('RN-FIN-006: 1 to 24 installments; a new count or date proposes again, and Voltar returns to the quote', async () => {
    const fake = renderPlan();
    await startApproval('2');

    expect(within(screen.getByLabelText('Parcelas')).getAllByRole('option')).toHaveLength(24);
    await userEvent.clear(screen.getByLabelText('1º vencimento'));
    await userEvent.type(screen.getByLabelText('1º vencimento'), '2026-12-31');
    await vi.waitFor(() => expect(lines().getAllByLabelText('Vencimento').map((input) => (input as HTMLInputElement).value)).toEqual(['2026-12-31', addDays('2026-12-31', 31)]));
    expect(fake.requests.filter((request) => request.url.includes('installment-proposal')).length).toBeGreaterThanOrEqual(2);

    await userEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(await screen.findByRole('list', { name: 'Itens do orçamento' })).toBeInTheDocument();
  });

  it('RN-PLA-021: a quote without items cannot be approved', async () => {
    renderPlan({ plan: { ...DRAFT, items: [], subtotal_cents: 0, discount: null, discount_cents: 0, total_cents: 0 } });

    expect(await screen.findByRole('button', { name: 'Aprovar plano' })).toBeDisabled();
    expect(screen.getByText('Inclua ao menos um procedimento para aprovar.')).toBeInTheDocument();
  });

  it('RN-PLA-021: whoever may not edit the quote does not approve it', async () => {
    renderPlan({ plan: { ...DRAFT, may_edit: false } });

    await screen.findByRole('heading', { name: 'Orçamento #2026-014' });
    expect(screen.queryByRole('button', { name: 'Aprovar plano' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Imprimir orçamento (PDF)' })).toBeEnabled();
  });
});

describe('RN-PLA-022: printing the quote', () => {
  const pdf = () => new Response(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), { headers: { 'Content-Type': 'application/pdf' } });

  function spyTab() {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:orcamento') });

    return target;
  }

  it('D-088: without terms the PDF says "À vista" and nothing goes in the query', async () => {
    const target = spyTab();
    const fake = renderPlan({ handlers: { [`GET /treatment-plans/${DRAFT.id}/pdf`]: pdf } });

    await userEvent.click(await screen.findByRole('button', { name: 'Imprimir orçamento (PDF)' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Imprimir orçamento' }));
    expect(dialog.getByText('Orçamento #2026-014 · válido até 25/01/2027')).toBeInTheDocument();
    await userEvent.click(dialog.getByRole('button', { name: 'Gerar PDF' }));

    await vi.waitFor(() => expect(target.location.href).toBe('blob:orcamento'));
    expect(new URL(fake.requests.find((request) => request.url.includes('/pdf'))?.url ?? '').search).toBe('');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('D-088: the proposed terms go in the query and are not saved', async () => {
    spyTab();
    const fake = renderPlan({ handlers: { [`GET /treatment-plans/${DRAFT.id}/pdf`]: pdf } });

    await userEvent.click(await screen.findByRole('button', { name: 'Imprimir orçamento (PDF)' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Imprimir orçamento' }));
    await userEvent.selectOptions(dialog.getByLabelText('Parcelas'), '3');
    expect(dialog.getByRole('button', { name: 'Gerar PDF' })).toBeDisabled();
    await userEvent.selectOptions(dialog.getByLabelText('Forma de pagamento'), 'boleto');
    await userEvent.click(dialog.getByRole('button', { name: 'Gerar PDF' }));

    await vi.waitFor(() => expect(fake.requests.some((request) => request.url.includes('/pdf'))).toBe(true));
    const query = new URL(fake.requests.find((request) => request.url.includes('/pdf'))?.url ?? '').searchParams;
    expect(Object.fromEntries(query)).toEqual({ installments_count: '3', first_due_date: '2026-12-09', payment_method: 'boleto' });
    expect(fake.requests.some((request) => request.method !== 'GET')).toBe(false);
  });

  it('D-088: a refusal of the PDF closes the tab and shows why in the dialog', async () => {
    const target = spyTab();
    renderPlan({
      handlers: { [`GET /treatment-plans/${DRAFT.id}/pdf`]: () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'first_due_date', code: 'INSTALLMENT_DUE_DATE_INVALID', message: 'Data inválida.' }]) },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Imprimir orçamento (PDF)' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Imprimir orçamento' }));
    await userEvent.selectOptions(dialog.getByLabelText('Parcelas'), '2');
    await userEvent.selectOptions(dialog.getByLabelText('Forma de pagamento'), 'pix');
    await userEvent.click(dialog.getByRole('button', { name: 'Gerar PDF' }));

    expect(await dialog.findByText('Data inválida.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-PLA-022: an approved plan prints its installments as they are, without asking for terms', async () => {
    const target = spyTab();
    const fake = renderPlan({ plan: APPROVED, handlers: { [`GET /treatment-plans/${APPROVED.id}/pdf`]: pdf } });

    await userEvent.click(await screen.findByRole('button', { name: 'Imprimir plano (PDF)' }));

    await vi.waitFor(() => expect(target.location.href).toBe('blob:orcamento'));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(new URL(fake.requests.find((request) => request.url.includes('/pdf'))?.url ?? '').search).toBe('');
  });
});
