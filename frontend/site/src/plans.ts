import type { SitePlan } from '@odontoapp/api-client';

const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

/** "R$ 199,90", with a common space. */
export function priceText(cents: number): string {
  return currency.format(cents / 100).replace(/\u00a0/g, ' ');
}

export function periodText(period: SitePlan['billing_period']): string {
  return period === 'yearly' ? 'por ano' : 'por mês';
}

const count = (value: number | null, one: string, many: string, unlimited: string): string =>
  value === null ? unlimited : `${value.toLocaleString('pt-BR')} ${value === 1 ? one : many}`;

/** The limits of a plan, the only difference between them (RN-ASS-003, RN-ASS-004). */
export function limitTexts(plan: SitePlan): string[] {
  return [
    count(plan.max_professionals, 'dentista', 'dentistas', 'Dentistas sem limite'),
    count(plan.max_users, 'usuário no total', 'usuários no total', 'Usuários sem limite'),
    count(plan.max_exam_storage_gb, 'GB para exames', 'GB para exames', 'Espaço para exames sem limite'),
  ];
}
