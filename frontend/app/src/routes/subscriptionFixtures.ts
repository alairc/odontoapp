import type { ClinicInvoice, ClinicSubscription, PlanUsage, SitePlan, SubscriptionStatus } from '@odontoapp/api-client';
import { ACTIVE_ACCOUNT } from '../fakeApi';

/** The day of the prototypes, 09/12/2026: 42 days left of the trial. */
export const TRIAL: SubscriptionStatus = { ...ACTIVE_ACCOUNT, status: 'trial', trial: { ends_on: '2027-01-20', days_left: 42 }, sees_invoices: true };
export const GRACE: SubscriptionStatus = {
  ...ACTIVE_ACCOUNT,
  overdue: { due_on: '2026-12-05', days_overdue: 4, regularize_by: '2026-12-15' },
  sees_invoices: true,
  payment_instructions: 'Pix: financeiro@odontoapp.example',
};
export const DELINQUENT: SubscriptionStatus = {
  ...GRACE,
  status: 'delinquent',
  overdue: { due_on: '2026-11-10', days_overdue: 29, regularize_by: '2026-11-20' },
  support_email: 'suporte@odontoapp.example',
};
/** What the other users get of the same account (RN-ASS-063). */
export const DELINQUENT_FOR_OTHERS: SubscriptionStatus = { ...DELINQUENT, overdue: null, sees_invoices: false, payment_instructions: null };

export const ESSENTIAL: ClinicSubscription = { plan_id: 'p-essencial', plan_name: 'Essencial', price_cents: 19990, billing_period: 'monthly', new_price: null, next_invoice_on: '2027-01-21' };
export const USAGE: PlanUsage = {
  professionals: { used: 2, limit: 3, near_limit: false },
  users: { used: 9, limit: 10, near_limit: true },
  exam_storage: { used_bytes: 13_314_398_618, limit_bytes: 21_474_836_480, near_limit: false },
};
export const SITE_PLANS: SitePlan[] = [
  { plan_id: 'p-essencial', name: 'Essencial', description: '', price_cents: 19990, billing_period: 'monthly', max_professionals: 3, max_users: 10, max_exam_storage_gb: 20 },
  { plan_id: 'p-clinica', name: 'Clínica', description: '', price_cents: 39990, billing_period: 'monthly', max_professionals: 1, max_users: null, max_exam_storage_gb: 100 },
];

const invoice = (number: number, change: Partial<ClinicInvoice>): ClinicInvoice => ({
  invoice_id: `i-${number}`,
  number,
  plan_name: 'Essencial',
  period_starts_on: '2026-11-05',
  period_ends_on: '2026-12-04',
  amount_cents: 19990,
  issued_on: '2026-11-05',
  due_on: '2026-11-10',
  state: 'open',
  days_overdue: 0,
  paid_on: null,
  fiscal_note: null,
  ...change,
});
export const INVOICES: ClinicInvoice[] = [
  invoice(47, { period_starts_on: '2026-12-05', period_ends_on: '2027-01-04', issued_on: '2026-12-05', due_on: '2026-12-10' }),
  invoice(42, { state: 'delinquent', days_overdue: 29 }),
  invoice(38, {
    period_starts_on: '2026-10-05',
    period_ends_on: '2026-11-04',
    due_on: '2026-10-10',
    state: 'paid',
    paid_on: '2026-10-08',
    fiscal_note: { number: '2026001', issued_on: '2026-10-09', files: ['pdf', 'xml'] },
  }),
  invoice(31, { state: 'cancelled' }),
];
