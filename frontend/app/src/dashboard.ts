import type { Dashboard } from '@odontoapp/api-client';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useApi } from './api';
import { brl } from './catalog';
import { monthLabel } from './planAccounts';

/** The dashboard (RN-REL-001, D-090): sums only, no patient by name. */
export const DASHBOARD_PATH = '/painel' as const;
export const DASHBOARD_KEY = ['dashboard'] as const;

/** The scope of the whole clinic; any other is the ID of a professional. */
export const WHOLE_CLINIC = 'all';

/** The numbers of a scope, asked again each time the screen opens; the ones before stay while the next arrive. */
export function useDashboard(scope: string | undefined) {
  const api = useApi();

  return useQuery({
    queryKey: [...DASHBOARD_KEY, scope],
    enabled: scope !== undefined,
    placeholderData: keepPreviousData,
    refetchOnMount: 'always',
    queryFn: async (): Promise<Dashboard> => {
      const { data } = await api.GET('/dashboard', { params: { query: { professional: scope ?? WHOLE_CLINIC } } });
      if (data === undefined) throw new Error('Resposta vazia do painel.');

      return data.data;
    },
  });
}

/** "1 parcela", "4 parcelas" */
export const countText = (count: number, one: string, many: string) => `${count} ${count === 1 ? one : many}`;

/** "dezembro" */
export const monthName = (iso: string) => (monthLabel(iso).split(' ')[0] ?? '').toLowerCase();

/** "09/12" */
export const dayMonth = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`;

/** The received of the month against the same stretch of the month before (RN-REL-005). */
export function comparisonText(cents: number, previous: { cents: number; from: string }): string {
  const gap = cents - previous.cents;
  const period = `mesmo período de ${monthName(previous.from)}`;

  return gap === 0 ? `Igual ao ${period}` : `${brl(Math.abs(gap))} ${gap > 0 ? 'a mais' : 'a menos'} que no ${period}`;
}

/** The width of a bar against the largest one, in percent; nothing to show has no bar. */
export const share = (value: number, largest: number) => (largest <= 0 ? 0 : Math.round((value / largest) * 100));
