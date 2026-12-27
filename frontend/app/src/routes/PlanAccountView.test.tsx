import type { PlanAccount, PlanInstallment, TreatmentPlan } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';
import { ACCOUNT, APPROVED, BEM_ESTAR, PARTICULAR } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const KEYS = [...ALL_KEYS, 'clinical.view', 'plans.view', 'payments.manage'];
const NOW = new Date('2026-12-09T15:00:00Z');
const BASE = `/treatment-plans/${APPROVED.id}`;

const second = ACCOUNT.installments[1] as PlanInstallment;
const third = ACCOUNT.installments[2] as PlanInstallment;
/** The account after the 2nd installment is received in full on 01/12/2026. */
const SECOND_PAID: PlanAccount = {
  ...ACCOUNT,
  version: 3,
  paid_cents: 82304,
  open_cents: 41152,
  overdue_cents: 0,
  installments: [
    ACCOUNT.installments[0] as PlanInstallment,
    {
      ...second,
      paid_cents: 41152,
      balance_cents: 0,
      status: 'paid',
      overdue: false,
      payments: [
        {
          id: 'pg-2',
          amount_cents: 41152,
          paid_on: '2026-12-01',
          payment_method: 'credit_card',
          recorded_by: MARIA.id,
          recorded_by_name: 'Dra. Maria Teles',
          recorded_at: '2026-12-09T12:00:00-03:00',
          reversed: false,
          reversal: null,
        },
      ],
    },
    third,
  ],
};

function renderPlan({ plan = APPROVED, account = ACCOUNT, keys = KEYS, handlers = {} }: { plan?: TreatmentPlan; account?: PlanAccount; keys?: string[]; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET ${BASE}`]: () => Response.json({ data: plan }),
    [`GET ${BASE}/installments`]: () => Response.json({ data: account }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}/planos/${plan.id}`] })} api={fake.api} />);

  return fake;
}

const row = async (n: number) => within(await screen.findByRole('listitem', { name: `Parcela ${n}` }));
const lastBody = (fake: ReturnType<typeof fakeApi>, method: string) => bodyOf(fake.requests.filter((request) => request.method === method).at(-1));

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('RN-FIN-010: the installments and payments of an approved plan', () => {
  it('RN-FIN-020: shows paid and open, the overdue installment as the next action, and each installment with its situation', async () => {
    renderPlan();

    expect(await screen.findByRole('heading', { name: 'Plano #2026-014' })).toBeInTheDocument();
    expect(screen.getByText('Aprovado')).toBeInTheDocument();
    expect(screen.getByText('Mariana Lopes · tabela Particular · aprovado em 01/11/2026 por Dra. Maria Teles')).toBeInTheDocument();
    expect(within(screen.getByRole('list', { name: 'Etapas do plano' })).getByRole('listitem', { current: 'step' })).toHaveTextContent('Tratamento e pagamentos');

    await screen.findByText('Parcela 2 está atrasada há 8 dias');
    const next = within(screen.getByRole('region', { name: 'Próxima ação' }));
    expect(next.getByText('Saldo R$ 411,52 · Cartão de crédito')).toBeInTheDocument();
    expect(screen.getByText('Situação: Financeiro em atraso · Clínico 1 de 3 realizados')).toBeInTheDocument();
    expect(screen.getByRole('progressbar', { name: 'Pago do plano' })).toHaveAttribute('aria-valuenow', '33');

    expect((await row(1)).getByText('Paga em 01/11')).toBeInTheDocument();
    expect((await row(1)).getByText('R$ 411,52 em 01/11/2026 · PIX · registrado por Juliana Prado')).toBeInTheDocument();
    expect((await row(2)).getByText('Em atraso · 8 dias')).toBeInTheDocument();
    expect((await row(3)).getByText('A vencer')).toBeInTheDocument();
    expect((await row(1)).queryByRole('button', { name: 'Receber' })).not.toBeInTheDocument();
    expect((await row(3)).getByRole('button', { name: 'Receber' })).toBeInTheDocument();
  });

  it('RN-PLA-030: the treatment tab lists the items as they stand', async () => {
    renderPlan();

    await userEvent.click(await screen.findByRole('tab', { name: 'Tratamento · 1 de 3 realizados' }));
    const items = within(screen.getByRole('list', { name: 'Itens do tratamento' }));
    expect(within(items.getByRole('listitem', { name: 'Restauração em resina composta' })).getByText('Realizado em 05/11/2026 · Dra. Maria Teles')).toBeInTheDocument();
    expect(within(items.getByRole('listitem', { name: 'Profilaxia e aplicação de flúor' })).getByText('Dente / região: Boca toda')).toBeInTheDocument();
    expect(within(items.getByRole('listitem', { name: 'Tratamento endodôntico (molar)' })).getByText('Pendente')).toBeInTheDocument();
  });

  it('RN-FIN-011: receiving the whole balance by credit card suggests the due date', async () => {
    const fake = renderPlan({ handlers: { [`POST ${BASE}/installments/${second.id}/payments`]: () => Response.json({ data: SECOND_PAID }, { status: 201 }) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Receber agora' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Receber parcela 2 de 3' }));
    expect(dialog.getByText('Mariana Lopes · plano #2026-014 · venceu em 01/12/2026')).toBeInTheDocument();
    expect(dialog.getByLabelText('Data do pagamento')).toHaveValue('2026-12-01');
    expect(dialog.getByText('No cartão de crédito, a data sugerida é o vencimento.')).toBeInTheDocument();
    expect(dialog.getByRole('radio', { name: 'Valor integral (R$ 411,52)' })).toBeChecked();
    await userEvent.click(dialog.getByRole('button', { name: 'Confirmar recebimento' }));

    expect(await lastBody(fake, 'POST')).toEqual({ amount_cents: 41152, payment_method: 'credit_card', paid_on: '2026-12-01' });
    expect(await (await row(2)).findByText('Paga em 01/12')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Próxima ação' })).getByText('Tudo em dia. Próxima parcela: 3, em 01/01/2027')).toBeInTheDocument();
  });

  it('RN-FIN-013: another value is a partial payment that keeps the balance, and a value above it is refused by the server', async () => {
    const fake = renderPlan({
      handlers: {
        [`POST ${BASE}/installments/${third.id}/payments`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'amount_cents', code: 'PAYMENT_EXCEEDS_BALANCE', message: 'O valor é maior que o saldo da parcela.' }]),
      },
    });

    await userEvent.click((await row(3)).getByRole('button', { name: 'Receber' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Receber parcela 3 de 3' }));
    expect(dialog.getByLabelText('Data do pagamento')).toHaveValue('2026-12-09');
    expect(dialog.queryByText('No cartão de crédito, a data sugerida é o vencimento.')).toBeInTheDocument();
    await userEvent.selectOptions(dialog.getByLabelText('Forma'), 'pix');
    expect(dialog.queryByText('No cartão de crédito, a data sugerida é o vencimento.')).not.toBeInTheDocument();
    await userEvent.click(dialog.getByRole('radio', { name: 'Outro valor' }));
    await userEvent.type(dialog.getByLabelText('Valor recebido (R$)'), '200');
    expect(dialog.getByText(/A parcela fica parcialmente paga; o saldo de R\$ 211,52 continua nela, com o mesmo vencimento\./)).toBeInTheDocument();
    await userEvent.click(dialog.getByRole('button', { name: 'Confirmar recebimento' }));

    expect(await lastBody(fake, 'POST')).toEqual({ amount_cents: 20000, payment_method: 'pix', paid_on: '2026-12-09' });
    expect(await dialog.findByText('O valor é maior que o saldo da parcela.')).toBeInTheDocument();
  });

  it('RN-FIN-013: a partially paid installment shows its balance and is received by its balance', async () => {
    const partial: PlanAccount = { ...ACCOUNT, installments: [ACCOUNT.installments[0] as PlanInstallment, { ...second, paid_cents: 20000, balance_cents: 21152, status: 'partially_paid' }, third] };
    renderPlan({ account: partial });

    const late = await row(2);
    expect(late.getByText('Parcial · saldo R$ 211,52 · em atraso')).toBeInTheDocument();
    await userEvent.click(late.getByRole('button', { name: 'Receber saldo' }));
    const dialog = within(screen.getByRole('dialog'));
    expect(dialog.getByText('Já pago')).toBeInTheDocument();
    expect(dialog.getByRole('radio', { name: 'Valor integral (R$ 211,52)' })).toBeChecked();
  });

  it('RN-FIN-014: a reversal asks for the reason and keeps the payment, marked', async () => {
    const reversed: PlanAccount = {
      ...ACCOUNT,
      installments: [
        {
          ...(ACCOUNT.installments[0] as PlanInstallment),
          paid_cents: 0,
          balance_cents: 41152,
          status: 'open',
          overdue: true,
          payments: (ACCOUNT.installments[0] as PlanInstallment).payments.map((payment) => ({
            ...payment,
            reversed: true,
            reversal: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:10:00-03:00', reason: 'PIX devolvido pelo banco.' },
          })),
        },
        second,
        third,
      ],
    };
    const fake = renderPlan({ handlers: { [`POST ${BASE}/payments/pg-1/reversal`]: () => Response.json({ data: reversed }) } });

    await userEvent.click((await row(1)).getByRole('button', { name: 'Estornar' }));
    const dialog = within(screen.getByRole('alertdialog', { name: 'Estornar o pagamento da parcela 1?' }));
    expect(dialog.getByText('Pago em 01/11/2026 · PIX · R$ 411,52')).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Estornar pagamento' })).toBeDisabled();
    await userEvent.type(dialog.getByLabelText('Motivo do estorno'), 'PIX devolvido pelo banco.');
    await userEvent.click(dialog.getByRole('button', { name: 'Estornar pagamento' }));

    expect(await lastBody(fake, 'POST')).toEqual({ reason: 'PIX devolvido pelo banco.' });
    const first = await row(1);
    expect(await first.findByText('Estornado em 09/12/2026 às 12:10 por Dra. Maria Teles. Motivo: PIX devolvido pelo banco.')).toBeInTheDocument();
    expect(first.queryByRole('button', { name: 'Recibo (PDF)' })).not.toBeInTheDocument();
    expect(first.getByRole('button', { name: 'Receber' })).toBeInTheDocument();
  });

  it('RN-FIN-012: the invoice mark switches at any time', async () => {
    const fake = renderPlan({
      handlers: { [`PUT ${BASE}/installments/${second.id}/invoice`]: () => Response.json({ data: { ...ACCOUNT, installments: ACCOUNT.installments.map((one) => (one.id === second.id ? { ...one, invoice_issued: true } : one)) } }) },
    });

    const mark = (await row(2)).getByRole('button', { name: 'Nota fiscal emitida, parcela 2' });
    expect(mark).toHaveAttribute('aria-pressed', 'false');
    expect((await row(1)).getByRole('button', { name: 'Nota fiscal emitida, parcela 1' })).toHaveAttribute('aria-pressed', 'true');
    await userEvent.click(mark);

    expect(await lastBody(fake, 'PUT')).toEqual({ invoice_issued: true });
    await vi.waitFor(async () => expect((await row(2)).getByRole('button', { name: 'Nota fiscal emitida, parcela 2' })).toHaveAttribute('aria-pressed', 'true'));
  });

  it('RN-FIN-007: the due date and method of an installment not paid change with the version of the account', async () => {
    const fake = renderPlan({
      handlers: { [`PATCH ${BASE}/installments/${third.id}`]: () => Response.json({ data: { ...ACCOUNT, version: 3, installments: ACCOUNT.installments.map((one) => (one.id === third.id ? { ...one, due_date: '2027-01-15', payment_method: 'boleto' } : one)) } }) },
    });

    expect((await row(1)).queryByRole('button', { name: /Alterar vencimento/ })).not.toBeInTheDocument();
    await userEvent.click((await row(3)).getByRole('button', { name: 'Alterar vencimento ou forma da parcela 3' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Alterar a parcela 3' }));
    expect(dialog.getByRole('button', { name: 'Salvar alteração' })).toBeDisabled();
    await userEvent.clear(dialog.getByLabelText('Vencimento'));
    await userEvent.type(dialog.getByLabelText('Vencimento'), '2027-01-15');
    await userEvent.selectOptions(dialog.getByLabelText('Forma'), 'boleto');
    await userEvent.click(dialog.getByRole('button', { name: 'Salvar alteração' }));

    expect(await lastBody(fake, 'PATCH')).toEqual({ version: 2, due_date: '2027-01-15', payment_method: 'boleto' });
    expect(await (await row(3)).findByText('Vence 15/01/2027')).toBeInTheDocument();
  });

  it('RN-FIN-016: each payment prints its receipt, and a refusal shows on the page', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:recibo') });
    let refuse = false;
    const fake = renderPlan({
      handlers: {
        [`GET ${BASE}/payments/pg-1/receipt`]: () =>
          refuse ? problem(422, 'PAYMENT_REVERSED', 'Pagamento estornado não tem recibo.') : new Response(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), { headers: { 'Content-Type': 'application/pdf' } }),
      },
    });

    await userEvent.click((await row(1)).getByRole('button', { name: 'Recibo (PDF)' }));
    await vi.waitFor(() => expect(target.location.href).toBe('blob:recibo'));
    expect(fake.requests.filter((request) => request.url.endsWith('/payments/pg-1/receipt'))).toHaveLength(1);

    refuse = true;
    await userEvent.click((await row(1)).getByRole('button', { name: 'Recibo (PDF)' }));
    expect(await screen.findByText('Pagamento estornado não tem recibo.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-FIN-009: without payments.manage the installments are read only, and the receipts still print', async () => {
    renderPlan({ account: { ...ACCOUNT, may_manage_payments: false }, keys: [...ALL_KEYS, 'plans.view'] });

    const first = await row(1);
    expect(first.getByText('NF emitida')).toBeInTheDocument();
    expect(first.getByRole('button', { name: 'Recibo (PDF)' })).toBeInTheDocument();
    expect(first.queryByRole('button', { name: 'Estornar' })).not.toBeInTheDocument();
    expect((await row(2)).queryByRole('button', { name: /Receber/ })).not.toBeInTheDocument();
    expect((await row(2)).getByText('NF pendente')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Próxima ação' })).queryByRole('button')).not.toBeInTheDocument();
  });

  it('T-277: right after the approval the page waits for the installments', async () => {
    let calls = 0;
    renderPlan({
      handlers: {
        [`GET ${BASE}/installments`]: () => {
          calls += 1;

          return calls === 1 ? problem(404, 'PLAN_INSTALLMENTS_NOT_FOUND', 'Este plano não tem parcelas.') : Response.json({ data: ACCOUNT });
        },
      },
    });

    expect(await screen.findByText('Preparando as parcelas…')).toBeInTheDocument();
    expect(screen.getByText('Situação: Financeiro preparando as parcelas · Clínico 1 de 3 realizados')).toBeInTheDocument();
    expect(await screen.findByRole('list', { name: 'Parcelas do plano' }, { timeout: 4000 })).toBeInTheDocument();
    expect(calls).toBe(2);
  });

  it('RN-PLA-040: a cancelled plan shows the refund and the installments cancelled, without actions', async () => {
    const plan: TreatmentPlan = {
      ...APPROVED,
      status: 'cancelled',
      cancellation: { reason: 'Mudou de cidade.', by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T11:00:00-03:00', refund_cents: 20000, refunded_on: '2026-12-09', refund_method: 'pix', retained_cents: 21152, retention_reason: 'Restauração feita.' },
      may_execute: false,
      may_close: false,
      may_cancel: false,
      may_amend: false,
    };
    const account: PlanAccount = {
      ...ACCOUNT,
      open_cents: 0,
      overdue_cents: 0,
      cancellation: { cancelled_on: '2026-12-09', refund_cents: 20000, retained_cents: 21152 },
      may_manage_payments: false,
      installments: ACCOUNT.installments.map((one, index) => (index === 0 ? one : { ...one, status: 'cancelled', overdue: false })),
    };
    renderPlan({ plan, account });

    expect(await screen.findByText('Cancelado')).toBeInTheDocument();
    expect(screen.getByText(/^Plano cancelado em/)).toHaveTextContent('Plano cancelado em 09/12/2026 às 11:00 por Dra. Maria Teles. Motivo: Mudou de cidade. Devolvido R$ 200,00, retido R$ 211,52.');
    expect((await row(2)).getByText('Cancelada')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Próxima ação' })).not.toBeInTheDocument();
    expect(screen.getByText('Situação: Financeiro cancelado · Clínico cancelado')).toBeInTheDocument();
  });
});
