import type { BillingPeriod, ClinicInvoice, SitePlan } from '@odontoapp/api-client';
import type { Tone } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useApi } from './api';
import { brl } from './catalog';
import { formatDate } from './patients';

/** The subscription of the clinic (RN-ASS-072), for the titular. */
export const SUBSCRIPTION_PATH = '/configuracoes/assinatura' as const;
export const SUBSCRIPTION_KEY = ['subscription'] as const;

/** RN-ASS-040; an extended trial may be longer. */
export const TRIAL_DAYS = 60;

/** The situation of the account (RN-ASS-062), asked again whenever a screen that depends on it opens. */
export function useSubscriptionStatus({ onFocus = false }: { onFocus?: boolean } = {}) {
  const api = useApi();

  return useQuery({
    queryKey: [...SUBSCRIPTION_KEY, 'status'],
    refetchOnMount: 'always',
    refetchOnWindowFocus: onFocus ? 'always' : false,
    queryFn: async () => {
      const { data } = await api.GET('/subscription/status');
      if (data === undefined) throw new Error('Resposta vazia da situação da conta.');

      return data.data;
    },
  });
}

/** The plan hired; null for an account without one (RN-ASS-025). */
export function useSubscription(enabled: boolean) {
  const api = useApi();

  return useQuery({
    queryKey: [...SUBSCRIPTION_KEY, 'plan'],
    enabled,
    queryFn: async () => {
      const { data } = await api.GET('/subscription');
      if (data === undefined) throw new Error('Resposta vazia da assinatura.');

      return data.data;
    },
  });
}

export function usePlanUsage(enabled: boolean) {
  const api = useApi();

  return useQuery({
    queryKey: [...SUBSCRIPTION_KEY, 'usage'],
    enabled,
    queryFn: async () => {
      const { data } = await api.GET('/subscription/usage');
      if (data === undefined) throw new Error('Resposta vazia do uso do plano.');

      return data.data;
    },
  });
}

export function useInvoices(enabled: boolean) {
  const api = useApi();

  return useQuery({
    queryKey: [...SUBSCRIPTION_KEY, 'invoices'],
    enabled,
    queryFn: async () => {
      const { data } = await api.GET('/subscription/invoices');
      if (data === undefined) throw new Error('Resposta vazia das faturas.');

      return data.data;
    },
  });
}

const CHANGES_KEY = [...SUBSCRIPTION_KEY, 'plan-changes'] as const;

export function usePlanChanges(enabled: boolean) {
  const api = useApi();

  return useQuery({
    queryKey: CHANGES_KEY,
    enabled,
    queryFn: async () => {
      const { data } = await api.GET('/subscription/plan-changes');
      if (data === undefined) throw new Error('Resposta vazia dos pedidos de troca.');

      return data.data;
    },
  });
}

/** The plans of the site: the only ones the titular may ask for (T-390). */
export function useSitePlans() {
  const api = useApi();

  return useQuery({
    queryKey: ['site-plans'],
    queryFn: async () => {
      const { data } = await api.GET('/public/plans');
      if (data === undefined) throw new Error('Resposta vazia dos planos.');

      return data.data;
    },
  });
}

export function useRequestPlanChange(onDone: () => void) {
  const api = useApi();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (planId: string) => {
      await api.POST('/subscription/plan-changes', { body: { plan_id: planId } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: CHANGES_KEY });
      onDone();
    },
  });
}

/** Downloads the PDF or the XML of a fiscal note by a fresh link of 5 minutes (RN-ASS-057). */
export function useFiscalNoteDownload() {
  const api = useApi();

  return useMutation({
    mutationFn: async ({ invoiceId, kind }: { invoiceId: string; kind: 'pdf' | 'xml' }) => {
      const { data } = await api.GET('/subscription/invoices/{invoice}/fiscal-note/{kind}/link', { params: { path: { invoice: invoiceId, kind } } });
      if (data === undefined) throw new Error('Resposta vazia do link da nota.');
      // The server answers with an attachment: the screen stays.
      const anchor = document.createElement('a');
      anchor.href = data.data.url;
      anchor.click();
    },
  });
}

/** "1 dia", "42 dias" */
export const daysText = (days: number) => `${days} ${days === 1 ? 'dia' : 'dias'}`;

/** "R$ 199,90 por mês" */
export const priceText = (cents: number, period: BillingPeriod) => `${brl(cents)} ${period === 'monthly' ? 'por mês' : 'por ano'}`;

/** Still to be paid, overdue or not. */
export const isUnpaid = (invoice: ClinicInvoice) => invoice.state === 'open' || invoice.state === 'in_grace' || invoice.state === 'delinquent';

export function invoiceTag(invoice: ClinicInvoice): { tone: Tone; text: string } {
  switch (invoice.state) {
    case 'paid':
      return { tone: 'success', text: invoice.paid_on === null ? 'Paga' : `Paga em ${formatDate(invoice.paid_on)}` };
    case 'cancelled':
      return { tone: 'neutral', text: 'Cancelada' };
    case 'open':
      return { tone: 'neutral', text: 'A vencer' };
    default:
      return { tone: 'danger', text: `${daysText(invoice.days_overdue)} em atraso` };
  }
}

const limitText = (limit: number | null, one: string, many: string, none: string) => (limit === null ? none : `${limit} ${limit === 1 ? one : many}`);

/** "3 dentistas · 10 usuários · 20 GB de exames" */
export function planLimits(plan: SitePlan): string {
  return [
    limitText(plan.max_professionals, 'dentista', 'dentistas', 'Dentistas sem limite'),
    limitText(plan.max_users, 'usuário', 'usuários', 'usuários sem limite'),
    limitText(plan.max_exam_storage_gb, 'GB de exames', 'GB de exames', 'exames sem limite'),
  ].join(' · ');
}
