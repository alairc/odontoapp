import type { PlanAccountFilters, PlanAccountPage, PlanAccountStatus } from '@odontoapp/api-client';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useApi } from './api';
import { RECEIVABLES_KEY } from './plans';

/** Planos e contas a receber (RN-FIN-023, D-052): the list of the TP-3b. */
export const PLANS_PATH = '/planos' as const;

export type Situation = PlanAccountStatus | 'all';

/** What the screen filters by; the situation is apart, in the cards. */
export interface ListFilters {
  search: string;
  number: string;
  patient: { id: string; name: string } | null;
  responsibleId: string;
  tableId: string;
  dateOf: 'due' | 'paid';
  /** '' (any date), a month 'AAAA-MM' or 'custom', with `from` and `to`. */
  period: string;
  from: string;
  to: string;
}

/** What a link may open the list with, as "Ver inadimplentes" of the dashboard does. */
export interface PlansSearch {
  situacao?: 'em-atraso';
  responsavel?: string;
}

export const plansSearch = (search: Record<string, unknown>): PlansSearch => ({
  ...(search.situacao === 'em-atraso' ? { situacao: 'em-atraso' as const } : {}),
  ...(typeof search.responsavel === 'string' && search.responsavel !== '' ? { responsavel: search.responsavel } : {}),
});

export const NO_FILTERS: ListFilters = { search: '', number: '', patient: null, responsibleId: '', tableId: '', dateOf: 'due', period: '', from: '', to: '' };

const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

/** "Dezembro de 2026" */
export const monthLabel = (month: string) => `${MONTHS[Number(month.slice(5, 7)) - 1]} de ${month.slice(0, 4)}`;

/** The month of today and the two before it, as the prototype offers. */
export function recentMonths(today: string): string[] {
  const index = Number(today.slice(0, 4)) * 12 + Number(today.slice(5, 7)) - 1;

  return [index, index - 1, index - 2].map((at) => `${Math.floor(at / 12)}-${String((at % 12) + 1).padStart(2, '0')}`);
}

/** The first and the last day of the period; either end may be missing in a custom one. */
export function periodRange(filters: Pick<ListFilters, 'period' | 'from' | 'to'>): { from?: string; to?: string } {
  if (filters.period === '') return {};
  if (filters.period === 'custom') return { ...(filters.from === '' ? {} : { from: filters.from }), ...(filters.to === '' ? {} : { to: filters.to }) };
  const last = new Date(Date.UTC(Number(filters.period.slice(0, 4)), Number(filters.period.slice(5, 7)), 0)).getUTCDate();

  return { from: `${filters.period}-01`, to: `${filters.period}-${last}` };
}

/** The query string of the filters, without the ones left empty; the "#" of a number is only of the screen. */
export function accountQuery(filters: ListFilters): PlanAccountFilters {
  const range = periodRange(filters);
  const number = filters.number.replace('#', '').trim();
  const search = filters.search.trim();

  return {
    ...(range.from === undefined && range.to === undefined ? {} : { period: filters.dateOf, ...range }),
    ...(filters.patient === null ? {} : { patient_id: filters.patient.id }),
    ...(number === '' ? {} : { number }),
    ...(filters.tableId === '' ? {} : { price_table_id: filters.tableId }),
    ...(filters.responsibleId === '' ? {} : { responsible_id: filters.responsibleId }),
    ...(search === '' ? {} : { q: search }),
  };
}

/** A page of the list; the one before stays on the screen while the next arrives. */
export function usePlanAccounts(filters: PlanAccountFilters, situation: Situation, page: number) {
  const api = useApi();
  const query: PlanAccountFilters = { ...filters, ...(situation === 'all' ? {} : { status: situation }), ...(page === 1 ? {} : { page }) };

  return useQuery({
    queryKey: [...RECEIVABLES_KEY, 'list', query],
    placeholderData: keepPreviousData,
    queryFn: async (): Promise<PlanAccountPage> => {
      const { data } = await api.GET('/plan-accounts', { params: { query } });
      if (data === undefined) throw new Error('Resposta vazia dos planos.');

      return data;
    },
  });
}
