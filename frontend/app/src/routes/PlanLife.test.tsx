import type { AmendmentPreview, CurrentUser, PlanAccount, PlanInstallment, TreatmentPlan, TreatmentPlanItem } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';
import { ACCOUNT, APPROVED, BEM_ESTAR, ENDO, PARTICULAR, PROCEDURES } from './planFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const ID = MARIANA_RECORD.patient_id;
const KEYS = [...ALL_KEYS, 'clinical.view', 'plans.view', 'payments.manage'];
const NOW = new Date('2026-12-09T15:00:00Z');
const BASE = `/treatment-plans/${APPROVED.id}`;
const [RESIN, ENDO_ITEM, PROPHYLAXIS] = APPROVED.items as [TreatmentPlanItem, TreatmentPlanItem, TreatmentPlanItem];

function renderPlan({ plan = APPROVED, account = ACCOUNT, user = MARIA, keys = KEYS, handlers = {} }: { plan?: TreatmentPlan; account?: PlanAccount; user?: CurrentUser; keys?: string[]; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR] }),
    'GET /procedures': (request) => Response.json({ data: PROCEDURES[new URL(request.url).searchParams.get('table_id') ?? ''] ?? [] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: MARIANA_RECORD }),
    [`GET ${BASE}`]: () => Response.json({ data: plan }),
    [`GET ${BASE}/installments`]: () => Response.json({ data: account }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}/planos/${plan.id}`] })} api={fake.api} />);

  return fake;
}

const lastBody = (fake: ReturnType<typeof fakeApi>, method: string, path?: string) => bodyOf(fake.requests.filter((request) => request.method === method && (path === undefined || request.url.endsWith(path))).at(-1));

async function openTreatment() {
  await userEvent.click(await screen.findByRole('tab', { name: /^Tratamento/ }));
}

const item = (name: string) => within(screen.getByRole('listitem', { name }));

/** The plan after the endodontic treatment is done today by Dra. Maria Teles. */
const ENDO_DONE: TreatmentPlan = {
  ...APPROVED,
  version: 6,
  items: [
    RESIN,
    {
      ...ENDO_ITEM,
      status: 'done',
      done_units: 1,
      executions: [
        {
          id: 'ex-2',
          performed_on: '2026-12-09',
          professional_id: MARIA.id,
          professional_name: 'Dra. Maria Teles',
          recorded_by: MARIA.id,
          recorded_by_name: 'Dra. Maria Teles',
          recorded_at: '2026-12-09T12:00:00-03:00',
          undone: false,
          undone_by: null,
          undone_by_name: null,
          undone_at: null,
        },
      ],
    },
    PROPHYLAXIS,
  ],
};

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
});

describe('RN-PLA-014: the treatment of an approved plan', () => {
  it('RN-PLA-014: a unit is marked done today by the professional who is using it', async () => {
    const fake = renderPlan({ handlers: { [`POST ${BASE}/items/${ENDO_ITEM.id}/executions`]: () => Response.json({ data: ENDO_DONE }, { status: 201 }) } });
    await openTreatment();

    expect(item('Restauração em resina composta').queryByRole('button', { name: 'Marcar realizado' })).not.toBeInTheDocument();
    await userEvent.click(item('Tratamento endodôntico (molar)').getByRole('button', { name: 'Marcar realizado' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Marcar realizado: Tratamento endodôntico (molar)' }));
    expect(dialog.getByLabelText('Data')).toHaveValue('2026-12-09');
    expect(dialog.getByLabelText('Profissional')).toHaveValue(MARIA.id);
    await userEvent.click(dialog.getByRole('button', { name: 'Marcar realizado' }));

    expect(await lastBody(fake, 'POST')).toEqual({ version: 5, performed_on: '2026-12-09', professional_id: MARIA.id });
    expect(await screen.findByRole('tab', { name: 'Tratamento · 2 de 3 realizados' })).toBeInTheDocument();
    expect(item('Tratamento endodôntico (molar)').getAllByText('Realizado em 09/12/2026 · Dra. Maria Teles')).toHaveLength(2);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('RN-PLA-014: whoever is not a professional chooses who did it; an item of 2 units says which one', async () => {
    const twice: TreatmentPlan = { ...APPROVED, items: [RESIN, { ...ENDO_ITEM, quantity: 2, total_cents: 170000, done_units: 1, executions: ENDO_DONE.items[1]?.executions ?? [] }, PROPHYLAXIS] };
    const fake = renderPlan({ plan: twice, user: JULIANA, handlers: { [`POST ${BASE}/items/${ENDO_ITEM.id}/executions`]: () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'performed_on', code: 'EXECUTION_DATE_IN_FUTURE', message: 'A data da execução não pode ser futura.' }]) } });
    await openTreatment();

    expect(item('Tratamento endodôntico (molar)').getByText('1 de 2 realizados')).toBeInTheDocument();
    await userEvent.click(item('Tratamento endodôntico (molar)').getByRole('button', { name: 'Marcar realizado' }));
    const dialog = within(screen.getByRole('dialog'));
    expect(dialog.getByText('Guarda a data e quem realizou. Unidade 2 de 2.')).toBeInTheDocument();
    expect(dialog.getByLabelText('Profissional')).toHaveValue('');
    expect(dialog.getByRole('button', { name: 'Marcar realizado' })).toBeDisabled();
    await userEvent.selectOptions(dialog.getByLabelText('Profissional'), RAFAEL.user_id);
    await userEvent.click(dialog.getByRole('button', { name: 'Marcar realizado' }));

    expect(await lastBody(fake, 'POST')).toMatchObject({ professional_id: RAFAEL.user_id });
    expect(await dialog.findByText('A data da execução não pode ser futura.')).toBeInTheDocument();
  });

  it('RN-PLA-014: undoing a unit keeps its record, marked', async () => {
    const undone: TreatmentPlan = {
      ...APPROVED,
      version: 6,
      items: [{ ...RESIN, status: 'pending', done_units: 0, executions: RESIN.executions.map((execution) => ({ ...execution, undone: true, undone_by: MARIA.id, undone_by_name: 'Dra. Maria Teles', undone_at: '2026-12-09T12:00:00-03:00' })) }, ENDO_ITEM, PROPHYLAXIS],
    };
    const fake = renderPlan({ handlers: { [`DELETE ${BASE}/executions/ex-1`]: () => Response.json({ data: undone }) } });
    await openTreatment();

    await userEvent.click(item('Restauração em resina composta').getByRole('button', { name: 'Desfazer a realização de 05/11/2026 de Restauração em resina composta' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Desfazer a realização de 05/11/2026?' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Desfazer' }));

    expect(await lastBody(fake, 'DELETE')).toEqual({ version: 5 });
    expect(await screen.findByText('Desfeito por Dra. Maria Teles')).toBeInTheDocument();
    expect(item('Restauração em resina composta').getByText('Pendente')).toBeInTheDocument();
    expect(item('Restauração em resina composta').getByRole('button', { name: 'Marcar realizado' })).toBeInTheDocument();
  });

  it('RN-PLA-027: closing the treatment asks for the reason and keeps the value', async () => {
    const closed: TreatmentPlan = {
      ...APPROVED,
      status: 'concluded',
      version: 6,
      items: [RESIN, { ...ENDO_ITEM, status: 'cancelled', cancellation: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00', keeps_value: true } }, { ...PROPHYLAXIS, status: 'cancelled', cancellation: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00', keeps_value: true } }],
      conclusion: { reason: 'Paciente mudou de cidade.', by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00' },
      may_close: false,
    };
    const fake = renderPlan({ handlers: { [`POST ${BASE}/closure`]: () => Response.json({ data: closed }) } });
    await openTreatment();

    await userEvent.click(screen.getByRole('button', { name: 'Encerrar tratamento' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Encerrar o tratamento?' }));
    expect(dialog.getByText(/Os 2 itens pendentes são cancelados, mas o valor continua no plano e as parcelas não mudam\./)).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Encerrar tratamento' })).toBeDisabled();
    await userEvent.type(dialog.getByLabelText('Motivo do encerramento'), 'Paciente mudou de cidade.');
    await userEvent.click(dialog.getByRole('button', { name: 'Encerrar tratamento' }));

    expect(await lastBody(fake, 'POST')).toEqual({ version: 5, reason: 'Paciente mudou de cidade.' });
    expect(await screen.findByText('Concluído')).toBeInTheDocument();
    expect(item('Profilaxia e aplicação de flúor').getByText('Cancelado no encerramento')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Encerrar tratamento' })).not.toBeInTheDocument();
  });

  it('RN-PLA-014, RN-PLA-027: a closed plan still shows the units done of an item closed halfway', async () => {
    const cancellation = { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00', keeps_value: true };
    renderPlan({
      plan: {
        ...APPROVED,
        status: 'concluded',
        items: [RESIN, { ...ENDO_ITEM, quantity: 2, done_units: 1, status: 'cancelled', cancellation, executions: ENDO_DONE.items[1]?.executions ?? [] }, { ...PROPHYLAXIS, status: 'cancelled', cancellation }],
        conclusion: { reason: 'Paciente mudou de cidade.', by: MARIA.id, by_name: 'Dra. Maria Teles', at: cancellation.at },
        may_close: false,
      },
    });

    await userEvent.click(await screen.findByRole('tab', { name: 'Tratamento · 1 de 3 realizados' }));
    const halfway = item('Tratamento endodôntico (molar)');
    expect(halfway.getByText('1 de 2 realizados · restante cancelado')).toBeInTheDocument();
    expect(halfway.getByText('Tratamento endodôntico (molar)')).not.toHaveClass('line-through');
    expect(item('Profilaxia e aplicação de flúor').getByText('Cancelado no encerramento')).toBeInTheDocument();
    expect(item('Profilaxia e aplicação de flúor').getByText('Profilaxia e aplicação de flúor')).toHaveClass('line-through');

    await userEvent.click(halfway.getByRole('button', { name: /^Desfazer/ }));
    const dialog = within(screen.getByRole('dialog', { name: /^Desfazer a realização/ }));
    expect(dialog.getByText(/deixa de ter essa unidade realizada\. O tratamento continua encerrado\./)).toBeInTheDocument();
  });

  it('RN-PLA-014: without may_execute, may_close, may_amend and may_cancel there is nothing to do', async () => {
    renderPlan({ plan: { ...APPROVED, may_execute: false, may_close: false, may_amend: false, may_cancel: false } });
    await openTreatment();

    expect(screen.queryByRole('button', { name: 'Marcar realizado' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Desfazer/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Encerrar tratamento' })).not.toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Mudanças no plano' })).not.toBeInTheDocument();
  });
});

describe('RN-PLA-033: the amendment of an approved plan', () => {
  /** Without the prophylaxis (R$ 154,56): the 2 open installments lose it, from the last one. */
  const PREVIEW: AmendmentPreview = {
    previous_total_cents: 123456,
    total_cents: 108000,
    paid_cents: 41152,
    installments_before: ACCOUNT.installments.map(({ number, amount_cents, due_date, payment_method, paid_cents, status }) => ({ number, amount_cents, due_date, payment_method, paid_cents, status })),
    installments_after: ACCOUNT.installments.map(({ number, amount_cents, due_date, payment_method, paid_cents, status }) => ({ number, amount_cents: number === 3 ? 25696 : amount_cents, due_date, payment_method, paid_cents, status })),
  };
  const AMENDED: TreatmentPlan = { ...APPROVED, version: 6, subtotal_cents: 113000, total_cents: 108000, items: [RESIN, ENDO_ITEM, { ...PROPHYLAXIS, status: 'cancelled', cancellation: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00', keeps_value: false } }] };

  it('RN-PLA-033: a pending item leaves, the server previews the value and the installments, and the account follows', async () => {
    let amended = false;
    let asked = 0;
    const fake = renderPlan({
      handlers: {
        [`POST ${BASE}/amendment-preview`]: () => Response.json({ data: PREVIEW }),
        [`POST ${BASE}/amendments`]: () => {
          amended = true;

          return Response.json({ data: AMENDED }, { status: 201 });
        },
        [`GET ${BASE}/installments`]: () => {
          if (amended) asked += 1;

          // The event reaches Receivables after the first read (T-292).
          return Response.json({ data: asked > 1 ? { ...ACCOUNT, version: 3, total_cents: 108000, open_cents: 66848 } : ACCOUNT });
        },
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Alterar itens (aditivo)' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Alterar itens do plano #2026-014 (aditivo)' }));
    expect(dialog.getByRole('button', { name: 'Confirmar aditivo' })).toBeDisabled();
    expect(within(dialog.getByRole('listitem', { name: 'Restauração em resina composta' })).getByLabelText('Quantidade')).toHaveValue(1);
    expect(within(dialog.getByRole('listitem', { name: 'Restauração em resina composta' })).queryByRole('button', { name: /Remover/ })).not.toBeInTheDocument();

    await userEvent.click(dialog.getByRole('button', { name: 'Remover Profilaxia e aplicação de flúor' }));
    expect(await dialog.findByText('→ R$ 1.080,00')).toBeInTheDocument();
    expect(await lastBody(fake, 'POST', '/amendment-preview')).toEqual({
      version: 5,
      items: [
        { id: 'it-1', description: 'Restauração em resina composta', unit_price_cents: 28000, quantity: 1, teeth: [26], region: null, faces: ['O'] },
        { id: 'it-2', description: 'Tratamento endodôntico (molar)', unit_price_cents: 85000, quantity: 1, teeth: [36], region: null, faces: [] },
      ],
    });
    const third = within(dialog.getByRole('listitem', { name: 'Parcela 3' }));
    expect(third.getByText('R$ 411,52')).toHaveClass('line-through');
    expect(third.getByText('→ R$ 256,96')).toBeInTheDocument();
    expect(within(dialog.getByRole('listitem', { name: 'Parcela 1' })).getByText(/paga/)).toBeInTheDocument();

    await userEvent.click(dialog.getByRole('button', { name: 'Confirmar aditivo' }));
    expect(await lastBody(fake, 'POST', '/amendments')).toEqual(await lastBody(fake, 'POST', '/amendment-preview'));
    expect(await screen.findByText('Atualizando as parcelas com a última mudança do plano…')).toBeInTheDocument();
    expect(await screen.findByText('R$ 668,48', {}, { timeout: 4000 })).toBeInTheDocument();
    expect(screen.queryByText('Atualizando as parcelas com a última mudança do plano…')).not.toBeInTheDocument();
  });

  it('RN-PLA-033: a new item comes from the plan table, marked "novo", and a refusal of the server shows on its item', async () => {
    const fake = renderPlan({
      handlers: {
        [`POST ${BASE}/amendment-preview`]: () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'items.3.unit_price_cents', code: 'PRICE_INVALID', message: 'Informe um valor válido.' }]),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Alterar itens (aditivo)' }));
    const dialog = within(screen.getByRole('dialog', { name: /aditivo/ }));
    await userEvent.click(dialog.getByRole('button', { name: '+ Adicionar procedimento' }));
    const add = within(screen.getByRole('dialog', { name: 'Adicionar procedimento' }));
    await add.findByRole('option', { name: 'Tratamento endodôntico (molar) · R$ 850,00' });
    await userEvent.selectOptions(add.getByLabelText('Procedimento'), ENDO);
    await userEvent.click(add.getByRole('button', { name: 'Adicionar ao aditivo' }));

    const added = within(dialog.getAllByRole('listitem', { name: /Tratamento endodôntico \(molar\)/ }).at(-1) as HTMLElement);
    expect(added.getByText('novo')).toBeInTheDocument();
    expect(await added.findByText('Informe um valor válido.')).toBeInTheDocument();
    expect(await lastBody(fake, 'POST', '/amendment-preview')).toMatchObject({ items: [{ id: 'it-1' }, { id: 'it-2' }, { id: 'it-3' }, { procedure_id: ENDO, unit_price_cents: 85000 }] });
    expect(dialog.getByRole('button', { name: 'Confirmar aditivo' })).toBeDisabled();
  });

  it('RN-PLA-033: with every installment paid the difference becomes a new installment, with due date and method', async () => {
    const paidAll: PlanAccount = { ...ACCOUNT, paid_cents: 123456, open_cents: 0, overdue_cents: 0, settled: true, installments: ACCOUNT.installments.map((one) => ({ ...one, paid_cents: one.amount_cents, balance_cents: 0, status: 'paid', overdue: false }) as PlanInstallment) };
    const fake = renderPlan({ account: paidAll, handlers: { [`POST ${BASE}/amendment-preview`]: () => Response.json({ data: PREVIEW }) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Alterar itens (aditivo)' }));
    const dialog = within(screen.getByRole('dialog', { name: /aditivo/ }));
    expect(dialog.getByText('Todas as parcelas estão pagas: se o valor subir, a diferença vira uma parcela nova.')).toBeInTheDocument();
    expect(dialog.getByLabelText('Forma')).toHaveValue('credit_card');
    await userEvent.clear(within(dialog.getByRole('listitem', { name: 'Restauração em resina composta' })).getByLabelText('Quantidade'));
    await userEvent.type(within(dialog.getByRole('listitem', { name: 'Restauração em resina composta' })).getByLabelText('Quantidade'), '2');

    await vi.waitFor(async () => expect(await lastBody(fake, 'POST', '/amendment-preview')).toMatchObject({ items: [{ id: 'it-1', quantity: 2 }, {}, {}], new_installment: { due_date: '2026-12-09', payment_method: 'credit_card' } }));
  });

  it('RN-PLA-033: an invalid quantity on screen holds the amendment, even after an accepted preview', async () => {
    renderPlan({ handlers: { [`POST ${BASE}/amendment-preview`]: () => Response.json({ data: PREVIEW }) } });

    await userEvent.click(await screen.findByRole('button', { name: 'Alterar itens (aditivo)' }));
    const dialog = within(screen.getByRole('dialog', { name: /aditivo/ }));
    const quantity = within(dialog.getByRole('listitem', { name: 'Restauração em resina composta' })).getByLabelText('Quantidade');
    await userEvent.clear(quantity);
    await userEvent.type(quantity, '2');
    await vi.waitFor(() => expect(dialog.getByRole('button', { name: 'Confirmar aditivo' })).toBeEnabled());

    await userEvent.clear(quantity);
    expect(dialog.getByText('De 1 a 99.')).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Confirmar aditivo' })).toBeDisabled();

    await userEvent.type(quantity, '2');
    await vi.waitFor(() => expect(dialog.getByRole('button', { name: 'Confirmar aditivo' })).toBeEnabled());
  });
});

describe('RN-PLA-040: cancelling an approved plan', () => {
  const CANCELLED: TreatmentPlan = {
    ...APPROVED,
    status: 'cancelled',
    version: 6,
    cancellation: { reason: 'Mudou de cidade.', by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T12:00:00-03:00', refund_cents: 20000, refunded_on: '2026-12-09', refund_method: 'pix', retained_cents: 21152, retention_reason: 'Restauração feita.' },
    may_execute: false,
    may_close: false,
    may_amend: false,
    may_cancel: false,
  };

  it('RN-PLA-041: what was paid splits into refund and retention, with date, method and reasons', async () => {
    let cancelled = false;
    const fake = renderPlan({
      handlers: {
        [`POST ${BASE}/cancellation`]: () => {
          cancelled = true;

          return Response.json({ data: CANCELLED });
        },
        [`GET ${BASE}/installments`]: () =>
          Response.json({
            data: cancelled
              ? { ...ACCOUNT, version: 3, open_cents: 0, overdue_cents: 0, may_manage_payments: false, cancellation: { cancelled_on: '2026-12-09', refund_cents: 20000, retained_cents: 21152 }, installments: ACCOUNT.installments.map((one, index) => (index === 0 ? one : { ...one, status: 'cancelled', overdue: false })) }
              : ACCOUNT,
          }),
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Cancelar plano' }));
    const dialog = within(screen.getByRole('alertdialog', { name: 'Cancelar o plano #2026-014?' }));
    expect(dialog.getByText(/As 2 parcelas em aberto são canceladas\. As pagas ficam no histórico\. Foi pago R\$ 411,52/)).toBeInTheDocument();
    expect(dialog.getByLabelText('Valor devolvido (R$)')).toHaveValue('411,52');
    expect(dialog.getByRole('button', { name: 'Manter o plano' })).toBeInTheDocument();
    expect(dialog.queryByLabelText('Motivo da retenção')).not.toBeInTheDocument();

    await userEvent.clear(dialog.getByLabelText('Valor devolvido (R$)'));
    await userEvent.type(dialog.getByLabelText('Valor devolvido (R$)'), '200');
    expect(dialog.getByText('R$ 211,52')).toBeInTheDocument();
    expect(within(dialog.getByLabelText('Forma da devolução')).getAllByRole('option').map((option) => option.textContent)).toEqual(['Escolha a forma', 'Dinheiro', 'Cartão de crédito', 'Cartão de débito', 'PIX', 'Transferência', 'Boleto', 'Cheque']);
    await userEvent.selectOptions(dialog.getByLabelText('Forma da devolução'), 'pix');
    await userEvent.type(dialog.getByLabelText('Motivo da retenção'), 'Restauração feita.');
    expect(dialog.getByRole('button', { name: 'Cancelar plano' })).toBeDisabled();
    await userEvent.type(dialog.getByLabelText('Motivo do cancelamento'), 'Mudou de cidade.');
    await userEvent.click(dialog.getByRole('button', { name: 'Cancelar plano' }));

    expect(await lastBody(fake, 'POST', '/cancellation')).toEqual({
      version: 5,
      reason: 'Mudou de cidade.',
      refund_cents: 20000,
      refunded_on: '2026-12-09',
      refund_method: 'pix',
      retained_cents: 21152,
      retention_reason: 'Restauração feita.',
    });
    expect(await screen.findByText(/^Plano cancelado em/)).toBeInTheDocument();
    expect(await within(await screen.findByRole('listitem', { name: 'Parcela 2' })).findByText('Cancelada', {}, { timeout: 4000 })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Cancelar plano' })).not.toBeInTheDocument();
  });

  it('RN-PLA-041: with nothing paid there is no refund to inform, only the reason; a value above the paid is refused', async () => {
    const nothing: PlanAccount = { ...ACCOUNT, paid_cents: 0, open_cents: 123456, installments: ACCOUNT.installments.map((one) => ({ ...one, paid_cents: 0, balance_cents: one.amount_cents, status: 'open', payments: [] })) };
    renderPlan({ account: nothing });

    await userEvent.click(await screen.findByRole('button', { name: 'Cancelar plano' }));
    const dialog = within(screen.getByRole('alertdialog'));
    expect(dialog.getByText(/Nada foi pago, então não há devolução\./)).toBeInTheDocument();
    expect(dialog.queryByLabelText('Valor devolvido (R$)')).not.toBeInTheDocument();
  });

  it('RN-PLA-041: the refund cannot pass what was paid', async () => {
    renderPlan();

    await userEvent.click(await screen.findByRole('button', { name: 'Cancelar plano' }));
    const dialog = within(screen.getByRole('alertdialog'));
    await userEvent.clear(dialog.getByLabelText('Valor devolvido (R$)'));
    await userEvent.type(dialog.getByLabelText('Valor devolvido (R$)'), '500');
    expect(dialog.getByText('Informe de R$ 0,00 a R$ 411,52.')).toBeInTheDocument();
  });

  it('T-291: right after the approval the plan does not change until the installments exist', async () => {
    renderPlan({ handlers: { [`GET ${BASE}/installments`]: () => problem(404, 'PLAN_INSTALLMENTS_NOT_FOUND', 'Este plano não tem parcelas.') } });

    expect(await screen.findByText('Espere as parcelas ficarem prontas para mudar o plano.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Alterar itens (aditivo)' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Cancelar plano' })).toBeDisabled();
  });
});
