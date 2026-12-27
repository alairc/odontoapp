import type { CatalogProcedure, PlanAccount, PlanInstallment, PriceTable, TreatmentPlan, TreatmentPlanItem } from '@odontoapp/api-client';
import { MARIA } from '../fakeApi';
import { MARIANA_RECORD } from './patientFixtures';

/** Fictitious plans of the prototypes (PlanoTratamento): Mariana Lopes, Dra. Maria Teles. */
export const PARTICULAR: PriceTable = { id: 'tb-particular', name: 'Particular', active: true, particular: true, version: 1 };
export const BEM_ESTAR: PriceTable = { id: 'tb-bem-estar', name: 'Convênio Bem-Estar', active: true, particular: false, version: 1 };
export const ANTIGA: PriceTable = { id: 'tb-antiga', name: 'Tabela antiga', active: false, particular: false, version: 2 };

const procedure = (id: string, name: string, price: number | null, active = true): CatalogProcedure => ({ id, group_id: 'g1', name, code: null, tuss_code: null, active, version: 1, price_cents: price });

export const RESINA = 'pr-resina';
export const ENDO = 'pr-endo';
export const PROFILAXIA = 'pr-profilaxia';
export const CLAREAMENTO = 'pr-clareamento';

/** GET /procedures?table_id=…: the price of each procedure in each table (null = no price). */
export const PROCEDURES: Record<string, CatalogProcedure[]> = {
  [PARTICULAR.id]: [
    procedure(RESINA, 'Restauração em resina composta', 28000),
    procedure(ENDO, 'Tratamento endodôntico (molar)', 85000),
    procedure(PROFILAXIA, 'Profilaxia e aplicação de flúor', 15456),
    procedure(CLAREAMENTO, 'Clareamento a laser', null),
    procedure('pr-inativo', 'Procedimento inativo', 10000, false),
  ],
  [BEM_ESTAR.id]: [procedure(RESINA, 'Restauração em resina composta', 21000), procedure(ENDO, 'Tratamento endodôntico (molar)', 85000), procedure(PROFILAXIA, 'Profilaxia e aplicação de flúor', null)],
};

/** The clinical part of an item still pending (TP-4). */
const pending = { status: 'pending', done_units: 0, cancellation: null, executions: [] } satisfies Partial<TreatmentPlanItem>;

export const DRAFT: TreatmentPlan = {
  id: 'pl-014',
  number: '2026-014',
  patient_id: MARIANA_RECORD.patient_id,
  status: 'draft',
  responsible_id: MARIA.id,
  responsible_name: 'Dra. Maria Teles',
  price_table_id: PARTICULAR.id,
  price_table: { id: PARTICULAR.id, name: 'Particular', active: true, particular: true },
  plan_date: '2026-10-28',
  notes: 'Endodontia em 2 sessões.',
  validity_days: 30,
  valid_until: '2027-01-25',
  expired: false,
  discount: { kind: 'amount', value: 5000 },
  subtotal_cents: 128456,
  discount_cents: 5000,
  total_cents: 123456,
  items: [
    { id: 'it-1', procedure_id: RESINA, description: 'Restauração em resina composta', unit_price_cents: 28000, quantity: 1, total_cents: 28000, teeth: [26], region: null, faces: ['O'], ...pending },
    { id: 'it-2', procedure_id: ENDO, description: 'Tratamento endodôntico (molar)', unit_price_cents: 85000, quantity: 1, total_cents: 85000, teeth: [36], region: null, faces: [], ...pending },
    { id: 'it-3', procedure_id: PROFILAXIA, description: 'Profilaxia e aplicação de flúor', unit_price_cents: 15456, quantity: 1, total_cents: 15456, teeth: [], region: 'whole_mouth', faces: [], ...pending },
  ],
  refusal: null,
  approval: null,
  conclusion: null,
  cancellation: null,
  created_by: MARIA.id,
  created_by_name: 'Dra. Maria Teles',
  created_at: '2026-10-28T10:00:00-03:00',
  updated_at: '2026-10-28T10:00:00-03:00',
  may_edit: true,
  may_discard: true,
  may_execute: false,
  may_close: false,
  may_cancel: false,
  may_amend: false,
  version: 4,
};

export const EXPIRED: TreatmentPlan = {
  ...DRAFT,
  id: 'pl-021',
  number: '2026-021',
  items: [],
  discount: null,
  subtotal_cents: 248000,
  discount_cents: 0,
  total_cents: 248000,
  created_at: '2026-11-09T10:00:00-03:00',
  plan_date: '2026-11-09',
  valid_until: '2026-12-09',
  expired: true,
  version: 1,
};

export const REFUSED: TreatmentPlan = {
  ...DRAFT,
  id: 'pl-009',
  number: '2026-009',
  status: 'refused',
  price_table_id: BEM_ESTAR.id,
  price_table: { id: BEM_ESTAR.id, name: 'Convênio Bem-Estar', active: true, particular: false },
  created_at: '2026-09-02T10:00:00-03:00',
  refusal: { reason: 'preferiu fazer só a profilaxia agora.', by: 'u-juliana', by_name: 'Juliana Prado', at: '2026-12-09T14:30:00-03:00' },
  may_edit: false,
  may_discard: false,
  version: 6,
};

/** The quote #2026-014 approved on 01/11/2026 in 3 installments (prototype PlanoTratamento, stage "Tratamento e pagamentos"). */
export const APPROVED: TreatmentPlan = {
  ...DRAFT,
  status: 'approved',
  items: DRAFT.items.map((item, index) =>
    index === 0
      ? {
          ...item,
          status: 'done',
          done_units: 1,
          executions: [
            {
              id: 'ex-1',
              performed_on: '2026-11-05',
              professional_id: MARIA.id,
              professional_name: 'Dra. Maria Teles',
              recorded_by: MARIA.id,
              recorded_by_name: 'Dra. Maria Teles',
              recorded_at: '2026-11-05T11:00:00-03:00',
              undone: false,
              undone_by: null,
              undone_by_name: null,
              undone_at: null,
            },
          ],
        }
      : item,
  ),
  approval: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-11-01T10:00:00-03:00', payment_method: 'credit_card', installments_count: 3, down_payment: true },
  may_edit: false,
  may_discard: false,
  may_execute: true,
  may_close: true,
  may_cancel: true,
  may_amend: true,
  version: 5,
};

const installment = (number: number, due: string, extra: Partial<PlanInstallment> = {}): PlanInstallment => ({
  id: `in-${number}`,
  number,
  amount_cents: 41152,
  due_date: due,
  payment_method: 'credit_card',
  paid_cents: 0,
  balance_cents: 41152,
  status: 'open',
  overdue: false,
  invoice_issued: false,
  suggested_paid_on: due,
  payments: [],
  ...extra,
});

/** The account of APPROVED on 09/12/2026: the 1st paid by PIX, the 2nd overdue 8 days, the 3rd to come. */
export const ACCOUNT: PlanAccount = {
  plan_id: APPROVED.id,
  patient_id: APPROVED.patient_id,
  number: APPROVED.number,
  version: 2,
  total_cents: 123456,
  paid_cents: 41152,
  open_cents: 82304,
  overdue_cents: 41152,
  settled: false,
  cancellation: null,
  approved_on: '2026-11-01',
  may_manage_payments: true,
  installments: [
    installment(1, '2026-11-01', {
      payment_method: 'pix',
      paid_cents: 41152,
      balance_cents: 0,
      status: 'paid',
      invoice_issued: true,
      suggested_paid_on: '2026-12-09',
      payments: [
        {
          id: 'pg-1',
          amount_cents: 41152,
          paid_on: '2026-11-01',
          payment_method: 'pix',
          recorded_by: 'u-juliana',
          recorded_by_name: 'Juliana Prado',
          recorded_at: '2026-11-01T10:05:00-03:00',
          reversed: false,
          reversal: null,
        },
      ],
    }),
    installment(2, '2026-12-01', { overdue: true }),
    installment(3, '2027-01-01', { suggested_paid_on: '2026-12-09' }),
  ],
};
