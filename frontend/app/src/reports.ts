import type {
  AttendedPatientsReport,
  BirthdaysReport,
  OverdueReport,
  PageOrientation,
  PatientsToReturnReport,
  PaymentsReport,
  RecentReport,
  RelativePeriod,
  ReportFilters,
  ReportFormat,
  ReportKey,
  ReportMeta,
  SavedFilter,
  SavedFilterInput,
} from '@odontoapp/api-client';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { shortDate } from './agenda';
import { useApi, type AppApi } from './api';
import { brl } from './catalog';
import { countText } from './dashboard';
import { openPdf } from './documents';
import { formatPhone } from './patients';
import { monthLabel, periodRange } from './planAccounts';
import { addDays, isPaymentMethod, PAYMENT_METHOD_LABELS } from './plans';

/** The centre of reports and the complete report of who owes (PRD-007 §3, D-090). */
export const REPORTS_PATH = '/relatorios' as const;
export const OVERDUE_REPORT_PATH = '/relatorios/inadimplentes' as const;
export const REPORTS_VIEW = 'reports.view';
export const REPORTS_FINANCIAL = 'reports.financial';
export const RECENT_REPORTS_KEY = ['recent-reports'] as const;
export const SAVED_FILTERS_KEY = ['saved-filters'] as const;

/** Everyone: the whole clinic in the financial reports, any professional in the others. */
export const EVERYONE = 'all';
export const PARTICULAR = 'particular';
export const NO_PROFESSIONAL = 'Profissional que não atende mais';

export interface ReportInfo {
  key: ReportKey;
  title: string;
  lead: string;
  icon: string;
  financial: boolean;
  /** What the date and the person filter by, and what is said of the report. */
  dateLabel: string;
  personLabel: string;
  note: string;
}

export const REPORTS: readonly ReportInfo[] = [
  {
    key: 'attended_patients',
    title: 'Pacientes atendidos',
    lead: 'Atendimentos no período, com os itens realizados.',
    icon: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21c0-3.9 3.1-7 7-7 1.5 0 2.9.4 4 1.2M15 19l2 2 4-4',
    financial: false,
    dateLabel: 'Atendimento',
    personLabel: 'Profissional',
    note: 'Conta só atendimentos com status Atendido e mostra os itens de plano realizados por aquele profissional no período.',
  },
  {
    key: 'birthdays',
    title: 'Aniversariantes',
    lead: 'Quem faz aniversário no período, com celular.',
    icon: 'M4 21h16M5 21v-6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v6M5 17c2 1 3-1 4.7-1s2.6 2 4.6 2 2.7-2 4.7-1M12 13V9M12 6.5c.8 0 1.3-.6 1.3-1.3C13.3 4.3 12 3 12 3s-1.3 1.3-1.3 2.2c0 .7.5 1.3 1.3 1.3z',
    financial: false,
    dateLabel: 'Aniversário',
    personLabel: 'Dentista de referência',
    note: 'Mostra todos os pacientes ativos com data de nascimento, com ou sem plano.',
  },
  {
    key: 'patients_to_return',
    title: 'Pacientes para retorno',
    lead: 'Último atendimento há meses e nada marcado.',
    icon: 'M3 12a9 9 0 1 0 2.6-6.4L3 8M3 3v5h5M12 8v4l3 2',
    financial: false,
    dateLabel: '',
    personLabel: 'Profissional do último atendimento',
    note: 'Conta só atendimentos com status Atendido. Quem já tem agendamento futuro não aparece.',
  },
  {
    key: 'overdue',
    title: 'Inadimplentes',
    lead: 'Parcelas vencidas, com o valor por plano.',
    icon: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7.5v5.5M12 16.2v.3',
    financial: true,
    dateLabel: 'Vencimento',
    personLabel: 'Responsável',
    note: 'Parcela em atraso é a que venceu antes de hoje e não foi quitada. Planos cancelados e pacientes removidos ficam de fora.',
  },
  {
    key: 'payments',
    title: 'Recebimentos por período',
    lead: 'Pagamentos recebidos, por forma e responsável.',
    icon: 'M3 6h18v12H3zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 9v.01M18 15v.01',
    financial: true,
    dateLabel: 'Pagamento',
    personLabel: 'Responsável',
    note: 'O devolvido não é descontado do recebido. Inclui pagamentos de planos cancelados depois; por isso pode ser maior que o total da lista de planos.',
  },
];

export const reportInfo = (key: ReportKey): ReportInfo => REPORTS.find((report) => report.key === key)!;

/** What the user may generate (RN-REL-002, RN-REL-003): a professional always has the numbers of their own plans. */
export const availableReports = (keys: readonly string[], professional: boolean): ReportInfo[] => REPORTS.filter((report) => (report.financial ? professional || keys.includes(REPORTS_FINANCIAL) : keys.includes(REPORTS_VIEW)));

export const RELATIVE_PERIODS: Record<RelativePeriod, string> = { current_month: 'Mês atual', previous_month: 'Mês anterior', last_30_days: 'Últimos 30 dias' };
const isRelative = (period: string): period is RelativePeriod => period in RELATIVE_PERIODS;

/** The parameters of a report on the screen; each report uses its own. */
export interface ReportForm {
  /** '' (any date), a relative period, a month 'AAAA-MM' or 'custom', with `from` and `to`. */
  period: string;
  from: string;
  to: string;
  person: string;
  tableId: string;
  method: string;
  months: number;
  orientation: PageOrientation;
}

/** How a report opens: the month, but any due date for who owes; a professional on their own numbers (RN-REL-003). */
export const startForm = (report: ReportKey, own: string | null): ReportForm => ({
  period: report === 'overdue' ? '' : 'current_month',
  from: '',
  to: '',
  person: reportInfo(report).financial ? (own ?? EVERYONE) : EVERYONE,
  tableId: '',
  method: '',
  months: 6,
  orientation: 'portrait',
});

/** The days of the period, both included, by the rule the server keeps for the saved filters (T-353). */
export function reportDates(form: Pick<ReportForm, 'period' | 'from' | 'to'>, today: string): { from?: string; to?: string } {
  if (form.period === 'last_30_days') return { from: addDays(today, -29), to: today };
  const month = form.period === 'current_month' ? today.slice(0, 7) : form.period === 'previous_month' ? addDays(`${today.slice(0, 7)}-01`, -1).slice(0, 7) : form.period;

  return periodRange({ period: month, from: form.from, to: form.to });
}

/** The filters of the report's route, without the ones left empty. */
export function reportQuery(report: ReportKey, form: ReportForm, today: string): ReportFilters {
  const professional = form.person === EVERYONE ? {} : { professional_id: form.person };
  const dates = reportDates(form, today);

  switch (report) {
    case 'overdue':
      return { responsible: form.person, ...(form.tableId === '' ? {} : { price_table_id: form.tableId }), ...dates };
    case 'payments':
      return { responsible: form.person, ...(form.method === '' ? {} : { payment_method: form.method }), ...dates };
    case 'birthdays':
      return { ...professional, ...(form.tableId === '' ? {} : { insurance: form.tableId }), ...dates };
    case 'patients_to_return':
      return { ...professional, months: form.months };
    case 'attended_patients':
      return { ...professional, ...dates };
  }
}

/** The form back from the filters of a route, a saved filter or a recent report; what is missing starts as `start`. */
export function formOf(filters: ReportFilters, start: ReportForm, period: RelativePeriod | null = null, orientation: PageOrientation = 'portrait'): ReportForm {
  const dated = filters.from !== undefined || filters.to !== undefined;

  return {
    period: period ?? (dated ? 'custom' : ''),
    from: period === null ? (filters.from ?? '') : '',
    to: period === null ? (filters.to ?? '') : '',
    person: filters.responsible ?? filters.professional_id ?? start.person,
    tableId: filters.price_table_id ?? filters.insurance ?? '',
    method: filters.payment_method ?? '',
    months: filters.months ?? start.months,
    orientation,
  };
}

/** What saving a filter sends: a relative period goes by name, without the dates (RN-REL-026). */
export function savedFilterInput(report: ReportKey, name: string, form: ReportForm, today: string): SavedFilterInput {
  const { from, to, ...rest } = reportQuery(report, form, today);
  const dates = { ...(from === undefined ? {} : { from }), ...(to === undefined ? {} : { to }) };

  return { report, name, orientation: form.orientation, ...rest, ...(report !== 'patients_to_return' && isRelative(form.period) ? { period: form.period } : dates) };
}

/** "Dezembro de 2026", "01/12/2026 a 09/12/2026", "desde …", "até …", or "Qualquer data". */
export function datesText({ from, to }: { from?: string; to?: string }): string {
  if (from !== undefined && to !== undefined) {
    const whole = periodRange({ period: from.slice(0, 7), from: '', to: '' });

    return whole.from === from && whole.to === to ? monthLabel(from) : `${shortDate(from)} a ${shortDate(to)}`;
  }
  if (from !== undefined) return `desde ${shortDate(from)}`;

  return to === undefined ? 'Qualquer data' : `até ${shortDate(to)}`;
}

export const monthsText = (months: number) => `há ${countText(months, 'mês', 'meses')} ou mais`;

/** Names of the ids a filter holds. */
export interface Names {
  person: (id: string) => string;
  table: (id: string) => string;
}

/** The filters a report was generated with, as the sheet prints them. */
export function filterTexts(report: ReportKey, query: ReportFilters, names: Names): { label: string; value: string }[] {
  const { dateLabel, personLabel, financial } = reportInfo(report);
  const person = query.responsible ?? query.professional_id;
  const everyone = person === undefined || person === EVERYONE;

  return [
    report === 'patients_to_return' ? { label: 'Último atendimento', value: monthsText(query.months ?? 6) } : { label: dateLabel, value: datesText(query) },
    { label: personLabel, value: everyone ? (financial ? 'Clínica inteira' : 'Todos') : names.person(person) },
    ...(report === 'overdue' ? [{ label: 'Tabela', value: query.price_table_id === undefined ? 'Todas' : names.table(query.price_table_id) }] : []),
    ...(report === 'birthdays' ? [{ label: 'Convênio', value: query.insurance === undefined ? 'Todos' : query.insurance === PARTICULAR ? 'Particular' : names.table(query.insurance) }] : []),
    ...(report === 'payments' ? [{ label: 'Forma', value: query.payment_method === undefined ? 'Todas' : methodText(query.payment_method) }] : []),
  ];
}

export const methodText = (method: string) => (isPaymentMethod(method) ? PAYMENT_METHOD_LABELS[method] : method);

/** What was left out of a filter whose professional or table is gone (RN-REL-026). */
export function droppedText(dropped: readonly string[]): string | null {
  const gone = [
    ...(dropped.includes('responsible') || dropped.includes('professional_id') ? ['o profissional não atende mais'] : []),
    ...(dropped.includes('price_table_id') || dropped.includes('insurance') ? ['a tabela de preço não existe mais'] : []),
  ];

  return gone.length === 0 ? null : `Um critério saiu do filtro: ${gone.join(' e ')}. O relatório abriu sem ele.`;
}

export type ReportResult =
  | { report: 'overdue'; page: OverdueReport }
  | { report: 'payments'; page: PaymentsReport }
  | { report: 'birthdays'; page: BirthdaysReport }
  | { report: 'patients_to_return'; page: PatientsToReturnReport }
  | { report: 'attended_patients'; page: AttendedPatientsReport };

/** The result as the screen and the preview of the sheet show it. */
export interface ReportView {
  headline: string;
  empty: string;
  stats: { label: string; value: string; danger?: boolean }[];
  summaries: { title: string; rows: { label: string; value: string }[] }[];
  /** `whole`: read as one piece, never broken in two lines. */
  columns: { label: string; numeric?: boolean; whole?: boolean }[];
  rows: { key: string; cells: string[] }[];
}

const person = (ref: { name: string | null }) => ref.name ?? NO_PROFESSIONAL;
const phone = (digits: string | null) => formatPhone(digits) || '—';

export function reportView(result: ReportResult, today: string): ReportView {
  const base = { stats: [], summaries: [] };

  switch (result.report) {
    case 'overdue': {
      const { data, totals } = result.page;

      return {
        ...base,
        headline: `${countText(totals.patients, 'paciente', 'pacientes')} com parcela vencida`,
        empty: 'Nenhuma parcela em atraso com esses filtros.',
        stats: [
          { label: 'Total vencido', value: brl(totals.cents), danger: totals.cents > 0 },
          { label: 'Pacientes', value: String(totals.patients) },
          { label: 'Parcelas vencidas', value: String(totals.installments) },
        ],
        columns: [{ label: 'Paciente' }, { label: 'Celular', whole: true }, { label: 'Tabela' }, { label: 'Responsável' }, { label: 'Plano', whole: true }, { label: 'Vencido', numeric: true }],
        rows: data.map((line) => ({
          key: line.plan.id,
          cells: [line.patient.name ?? '—', phone(line.patient.mobile), line.price_table.name ?? '—', person(line.responsible), `#${line.plan.number}`, brl(line.overdue_cents)],
        })),
      };
    }
    case 'payments': {
      const { data, totals, by_method: methods, by_responsible: people } = result.page;
      const sum = (item: { payments: number; cents: number }) => `${brl(item.cents)} (${countText(item.payments, 'pagamento', 'pagamentos')})`;

      return {
        headline: `${countText(totals.payments, 'pagamento', 'pagamentos')} no período`,
        empty: 'Nenhum pagamento com esses filtros.',
        stats: [
          { label: 'Total recebido', value: brl(totals.cents) },
          { label: 'Pagamentos', value: String(totals.payments) },
          { label: 'Devolvido no período', value: brl(totals.refunded_cents) },
        ],
        summaries:
          totals.payments === 0
            ? []
            : [
                { title: 'Por forma', rows: methods.map((item) => ({ label: methodText(item.payment_method), value: sum(item) })) },
                { title: 'Por responsável', rows: people.map((item) => ({ label: person(item.responsible), value: sum(item) })) },
              ],
        columns: [{ label: 'Data' }, { label: 'Paciente' }, { label: 'Plano', whole: true }, { label: 'Parcela', numeric: true }, { label: 'Forma' }, { label: 'Responsável' }, { label: 'Valor', numeric: true }],
        rows: data.map((line) => ({
          key: line.id,
          cells: [
            shortDate(line.paid_on),
            line.patient.removed ? 'Paciente removido' : (line.patient.name ?? '—'),
            `#${line.plan.number}`,
            String(line.installment_number),
            methodText(line.payment_method),
            person(line.responsible),
            brl(line.amount_cents),
          ],
        })),
      };
    }
    case 'birthdays':
      return {
        ...base,
        headline: `${countText(result.page.totals.patients, 'aniversariante', 'aniversariantes')} no período`,
        empty: 'Nenhum aniversariante com esses filtros.',
        columns: [{ label: 'Paciente' }, { label: 'Aniversário' }, { label: 'Completa' }, { label: 'Celular', whole: true }, { label: 'Convênio' }, { label: 'Dentista de referência' }, { label: 'Responsável legal' }],
        rows: result.page.data.map((line) => ({
          key: `${line.patient.id}-${line.birthday_on}`,
          cells: [
            line.patient.name ?? '—',
            `${shortDate(line.birthday_on).slice(0, 5)}${line.birthday_on === today ? ' · hoje' : ''}`,
            countText(line.turns, 'ano', 'anos'),
            phone(line.mobile),
            line.insurance === null ? 'Particular' : (line.insurance.name ?? '—'),
            line.reference_dentist === null ? '—' : person(line.reference_dentist),
            line.guardian_name ?? '—',
          ],
        })),
      };
    case 'patients_to_return':
      return {
        ...base,
        headline: `${countText(result.page.totals.patients, 'paciente', 'pacientes')} para chamar de volta`,
        empty: 'Nenhum paciente para chamar de volta com esses filtros.',
        columns: [{ label: 'Paciente' }, { label: 'Celular', whole: true }, { label: 'Profissional' }, { label: 'Último atendimento' }],
        rows: result.page.data.map((line) => ({ key: line.patient.id, cells: [line.patient.name ?? '—', phone(line.mobile), person(line.professional), shortDate(line.last_attended_on)] })),
      };
    case 'attended_patients': {
      const { data, totals } = result.page;
      // The same for every line: it depends only on who asks (plans.view).
      const withItems = data.some((line) => line.items !== null);

      return {
        ...base,
        headline: `${countText(totals.appointments, 'atendimento', 'atendimentos')} de ${countText(totals.patients, 'paciente', 'pacientes')}`,
        empty: 'Nenhum paciente atendido com esses filtros.',
        columns: [{ label: 'Paciente' }, { label: 'Celular', whole: true }, { label: 'Profissional' }, { label: 'Atendimentos', numeric: true }, { label: 'Último atendimento' }, ...(withItems ? [{ label: 'Itens realizados' }] : [])],
        rows: data.map((line) => ({
          key: `${line.patient.id}-${line.professional.id}`,
          cells: [
            line.patient.name ?? '—',
            phone(line.mobile),
            person(line.professional),
            String(line.appointments),
            shortDate(line.last_attended_on),
            ...(withItems ? [(line.items ?? []).map((item) => `${item.units} × ${item.description}`).join('; ') || '—'] : []),
          ],
        })),
      };
    }
  }
}

const ROUTES = {
  overdue: '/reports/overdue',
  payments: '/reports/payments',
  birthdays: '/reports/birthdays',
  patients_to_return: '/reports/patients-to-return',
  attended_patients: '/reports/attended-patients',
} as const;

/** A report asked for once: turning pages keeps the run, and generating again starts another (RN-REL-025). */
export interface ReportRun {
  id: number;
  report: ReportKey;
  query: ReportFilters;
  /** When it was asked for. */
  at: string;
  page: number;
  /** The generation the pages belong to, so that turning them is not audited again (T-315). */
  generation: string | null;
}

let lastRun = 0;
export const newRun = (report: ReportKey, query: ReportFilters, generation: string | null = null): ReportRun => ({ id: ++lastRun, report, query, at: new Date().toISOString(), page: 1, generation });

/** The page of a run. It never refetches by itself: each generation is audited, so only the user generates. */
export function useReport(run: ReportRun | null) {
  const api = useApi();
  const queryClient = useQueryClient();

  return useQuery({
    queryKey: ['report', run?.id, run?.page],
    enabled: run !== null,
    staleTime: Infinity,
    gcTime: 30 * 60_000,
    placeholderData: (previous: ReportResult | undefined, before) => (before?.queryKey[1] === run?.id ? previous : undefined),
    queryFn: async (): Promise<ReportResult> => {
      const { report, query, page, generation } = run!;
      // The five routes take the same filters; the answer is the one of the report.
      const { data } = await api.GET(ROUTES[report] as '/reports/overdue', { params: { query: { ...query, ...(page === 1 ? {} : { page }), ...(generation === null ? {} : { generation }) } } });
      if (data === undefined) throw new Error('Resposta vazia do relatório.');
      void queryClient.invalidateQueries({ queryKey: RECENT_REPORTS_KEY });

      return { report, page: data } as unknown as ReportResult;
    },
  });
}

export const metaOf = (result: ReportResult): ReportMeta => result.page.meta;

/** The name the server gives the file, or a plain one. */
export function fileNameOf(response: Response, fallback: string): string {
  return /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? fallback;
}

/** Makes the file of a report (RN-REL-010): "print" opens the PDF in a tab, the others are downloaded. */
export async function exportReport(api: AppApi, run: ReportRun, format: ReportFormat, orientation: PageOrientation): Promise<void> {
  const route = `${ROUTES[run.report]}/export` as '/reports/overdue/export';
  const ask = () => api.GET(route, { params: { query: { ...run.query, format, ...(format === 'csv' ? {} : { orientation }) } }, parseAs: 'blob' });
  if (format === 'print') return openPdf(async () => (await ask()).data);

  const { data, response } = await ask();
  if (data === undefined) throw new Error('Resposta vazia do arquivo.');
  const url = URL.createObjectURL(data);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileNameOf(response, `relatorio.${format}`);
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export function useSavedFilters() {
  const api = useApi();

  return useQuery({
    queryKey: SAVED_FILTERS_KEY,
    queryFn: async (): Promise<SavedFilter[]> => {
      const { data } = await api.GET('/saved-filters');
      if (data === undefined) throw new Error('Resposta vazia dos filtros salvos.');

      return data.data;
    },
  });
}

export function useRecentReports() {
  const api = useApi();

  return useQuery({
    queryKey: RECENT_REPORTS_KEY,
    queryFn: async (): Promise<RecentReport[]> => {
      const { data } = await api.GET('/recent-reports');
      if (data === undefined) throw new Error('Resposta vazia dos relatórios recentes.');

      return data.data;
    },
  });
}

/** What a link may open the centre with, as "Ver lista" of the dashboard does; it generates at once. */
export interface ReportsSearch {
  relatorio?: 'retorno';
  profissional?: string;
}

const text = (value: unknown): value is string => typeof value === 'string' && value !== '';

export const reportsSearch = (search: Record<string, unknown>): ReportsSearch => ({
  ...(search.relatorio === 'retorno' ? { relatorio: 'retorno' as const } : {}),
  ...(text(search.profissional) ? { profissional: search.profissional } : {}),
});

/** The filters the complete report of who owes opens with, and the generation they come from. */
export interface OverdueSearch {
  responsavel?: string;
  tabela?: string;
  de?: string;
  ate?: string;
  geracao?: string;
}

export const overdueSearch = (search: Record<string, unknown>): OverdueSearch => Object.fromEntries((['responsavel', 'tabela', 'de', 'ate', 'geracao'] as const).filter((key) => text(search[key])).map((key) => [key, search[key]]));

export const overdueLink = (query: ReportFilters, generation: string): OverdueSearch => ({
  ...(query.responsible === undefined ? {} : { responsavel: query.responsible }),
  ...(query.price_table_id === undefined ? {} : { tabela: query.price_table_id }),
  ...(query.from === undefined ? {} : { de: query.from }),
  ...(query.to === undefined ? {} : { ate: query.to }),
  geracao: generation,
});

/** The filters back from the link; null when it brings none, and nothing is generated. */
export function overdueQuery(search: OverdueSearch): ReportFilters | null {
  if (search.responsavel === undefined) return null;

  return {
    responsible: search.responsavel,
    ...(search.tabela === undefined ? {} : { price_table_id: search.tabela }),
    ...(search.de === undefined ? {} : { from: search.de }),
    ...(search.ate === undefined ? {} : { to: search.ate }),
  };
}
