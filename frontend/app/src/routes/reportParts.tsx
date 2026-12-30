import type { PageOrientation, PriceTable, ReportFormat, ReportKey } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type FormEvent, type ReactNode, type Ref } from 'react';
import { clinicNow, instantText, useNow } from '../agenda';
import { useApi } from '../api';
import { usePriceTables } from '../catalog';
import { useCurrentUser } from '../currentUser';
import { countText } from '../dashboard';
import { fieldErrors } from '../forms';
import { useMyPermissions, useProfessionals } from '../patients';
import { monthLabel } from '../planAccounts';
import { PAYMENT_METHOD_LABELS, PAYMENT_METHODS } from '../plans';
import {
  availableReports,
  EVERYONE,
  exportReport,
  filterTexts,
  metaOf,
  NO_PROFESSIONAL,
  PARTICULAR,
  RECENT_REPORTS_KEY,
  RELATIVE_PERIODS,
  REPORTS_FINANCIAL,
  reportInfo,
  reportView,
  useReport,
  type Names,
  type ReportForm,
  type ReportInfo,
  type ReportResult,
  type ReportRun,
  type ReportView,
} from '../reports';
import { Icon } from './brand';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

const BOOKMARK_ICON = 'M6 3h12v18l-6-4-6 4z';
const PLAY_ICON = 'M5 3l14 9-14 9z';
const PRINT_ICON = 'M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z';
const DOWNLOAD_ICON = 'M12 3v12M7 10l5 5 5-5M5 21h14';
const FILE_ICON = 'M14 3H6v18h12V7zM14 3v4h4M9 13h6M9 17h6';
const CHART_ICON = 'M4 20V10M10 20V4M16 20v-7M2 20h20';

/** Who generates, and the lists the parameters choose from. */
export interface ReportsContext {
  today: string;
  timeZone: string;
  user: { id: string; name: string; clinicName: string };
  /** The professional's own id; null for a collaborator. */
  own: string | null;
  /** Whether the financial reports may leave the user's own plans (RN-REL-003). */
  wholeClinic: boolean;
  available: ReportInfo[];
  people: { id: string; name: string }[];
  tables: PriceTable[];
  names: Names;
}

/** Undefined until who the user is and what they may see arrive. */
export function useReportsContext(): { context: ReportsContext | undefined; error: unknown } {
  const me = useCurrentUser();
  const permissions = useMyPermissions();
  const professionals = useProfessionals();
  const tables = usePriceTables();
  const now = useNow();
  const error = me.error ?? permissions.error;
  if (me.data === undefined || permissions.data === undefined) return { context: undefined, error };

  const { user, timeZone } = me.data;
  const own = user.kind === 'professional' ? user.id : null;
  const people = (professionals.data ?? []).map((professional) => ({ id: professional.user_id, name: professional.name }));

  return {
    error,
    context: {
      today: clinicNow(timeZone, now).date,
      timeZone,
      user: { id: user.id, name: user.name, clinicName: user.clinic.name },
      own,
      wholeClinic: permissions.data.includes(REPORTS_FINANCIAL),
      available: availableReports(permissions.data, own !== null),
      people,
      tables: tables.data ?? [],
      names: {
        person: (id) => people.find((person) => person.id === id)?.name ?? (professionals.data === undefined ? '…' : NO_PROFESSIONAL),
        table: (id) => tables.data?.find((table) => table.id === id)?.name ?? (tables.data === undefined ? '…' : 'Tabela que não existe mais'),
      },
    },
  };
}

/** The month after another, "AAAA-MM", some months ahead. */
function monthAhead(today: string, ahead: number): string {
  const at = Number(today.slice(0, 4)) * 12 + Number(today.slice(5, 7)) - 1 + ahead;

  return `${Math.floor(at / 12)}-${String((at % 12) + 1).padStart(2, '0')}`;
}

function PeriodFields({ report, form, onChange, today, errors }: { report: ReportInfo; form: ReportForm; onChange: (change: Partial<ReportForm>) => void; today: string; errors: Record<string, string> }) {
  // Birthdays are looked up ahead: the next months, one by one (RN-REL-021).
  const months = report.key === 'birthdays' ? Array.from({ length: 11 }, (_, index) => monthAhead(today, index + 1)) : [];
  const custom = form.period === 'custom';

  return (
    <>
      <SelectField label={report.dateLabel} value={form.period} onChange={(period) => onChange({ period, from: '', to: '' })} error={custom ? undefined : (errors['period'] ?? errors['from'] ?? errors['to'])} className="flex-[1_1_180px]">
        {report.key === 'overdue' ? <option value="">Qualquer data</option> : null}
        {Object.entries(RELATIVE_PERIODS).map(([key, label]) => (
          <option key={key} value={key}>
            {label}
          </option>
        ))}
        {months.map((month) => (
          <option key={month} value={month}>
            {monthLabel(month)}
          </option>
        ))}
        <option value="custom">Escolher datas</option>
      </SelectField>
      {custom ? (
        <>
          <Field label="De" type="date" value={form.from} onChange={(event) => onChange({ from: event.target.value })} error={errors['from']} className="flex-[1_1_150px]" />
          <Field label="Até" type="date" value={form.to} onChange={(event) => onChange({ to: event.target.value })} error={errors['to']} className="flex-[1_1_150px]" />
        </>
      ) : null}
    </>
  );
}

/** The parameters of a report (prototype Relatorios): nothing is generated until asked. */
export function ParametersCard({
  report,
  form,
  onForm,
  context,
  errors,
  busy,
  headingRef,
  titled,
  onRun,
  onClear,
  onSave,
}: {
  report: ReportInfo;
  form: ReportForm;
  onForm: (form: ReportForm) => void;
  context: ReportsContext;
  errors: Record<string, string>;
  busy: boolean;
  headingRef?: Ref<HTMLHeadingElement>;
  /** The page already names the report. */
  titled: boolean;
  onRun: () => void;
  onClear: () => void;
  onSave?: () => void;
}) {
  const titleId = useId();
  const change = (next: Partial<ReportForm>) => onForm({ ...form, ...next });
  const { own, people, tables } = context;
  const onlyOwn = report.financial && !context.wholeClinic;
  const others = people.filter((person) => !report.financial || person.id !== own);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    onRun();
  };

  return (
    <Card aria-labelledby={titleId} className="overflow-hidden">
      <div className={titled ? 'sr-only' : 'flex flex-wrap items-center gap-3.5 border-b border-[#EEF2F5] px-5 py-[18px]'}>
        <span className="bg-gradient-dark flex size-11 shrink-0 items-center justify-center rounded-xl text-accent">
          <Icon path={report.icon} size={22} />
        </span>
        <div className="flex min-w-0 flex-[1_1_200px] flex-col gap-0.5">
          <h2 id={titleId} ref={headingRef} tabIndex={-1} className="m-0 text-xl font-semibold tracking-[-0.01em] outline-none">
            {titled ? 'Parâmetros' : report.title}
          </h2>
          <span className="text-[13px] leading-normal text-text-muted">{report.lead}</span>
        </div>
        <Tag>{report.financial ? 'Financeiro' : 'Pacientes'}</Tag>
      </div>
      <form aria-label={`Parâmetros de ${report.title}`} noValidate onSubmit={submit} className="flex flex-col gap-4 px-5 py-[18px]">
        <div className="flex flex-wrap items-start gap-3.5">
          {report.key === 'patients_to_return' ? (
            <SelectField label="Último atendimento há pelo menos" value={String(form.months)} onChange={(months) => change({ months: Number(months) })} error={errors['months']} className="flex-[1_1_220px]">
              {Array.from({ length: 24 }, (_, index) => index + 1).map((months) => (
                <option key={months} value={months}>
                  {countText(months, 'mês', 'meses')}
                </option>
              ))}
            </SelectField>
          ) : (
            <PeriodFields report={report} form={form} onChange={change} today={context.today} errors={errors} />
          )}
          <SelectField
            label={report.personLabel}
            value={form.person}
            onChange={(person) => change({ person })}
            disabled={onlyOwn}
            hint={onlyOwn ? 'Você vê só os planos em que é o responsável.' : undefined}
            error={errors['responsible'] ?? errors['professional_id']}
            className="flex-[1_1_200px]"
          >
            {report.financial && own !== null ? <option value={own}>Só os meus</option> : null}
            {onlyOwn ? null : <option value={EVERYONE}>{report.financial ? 'Clínica inteira' : 'Todos'}</option>}
            {onlyOwn
              ? null
              : others.map((person) => (
                  <option key={person.id} value={person.id}>
                    {person.name}
                  </option>
                ))}
          </SelectField>
          {report.key === 'overdue' || report.key === 'birthdays' ? (
            <SelectField label={report.key === 'overdue' ? 'Tabela de preço' : 'Convênio'} value={form.tableId} onChange={(tableId) => change({ tableId })} error={errors['price_table_id'] ?? errors['insurance']} className="flex-[1_1_180px]">
              <option value="">{report.key === 'overdue' ? 'Todas' : 'Particular e convênios'}</option>
              {report.key === 'birthdays' ? <option value={PARTICULAR}>Particular</option> : null}
              {/* A patient without insurance has no table (RN-PAC-008): "Particular" above is that choice. */}
              {tables
                .filter((table) => report.key === 'overdue' || !table.particular)
                .map((table) => (
                  <option key={table.id} value={table.id}>
                    {table.active ? table.name : `${table.name} (inativa)`}
                  </option>
                ))}
            </SelectField>
          ) : null}
          {report.key === 'payments' ? (
            <SelectField label="Forma de pagamento" value={form.method} onChange={(method) => change({ method })} error={errors['payment_method']} className="flex-[1_1_180px]">
              <option value="">Todas</option>
              {PAYMENT_METHODS.map((method) => (
                <option key={method} value={method}>
                  {PAYMENT_METHOD_LABELS[method]}
                </option>
              ))}
            </SelectField>
          ) : null}
        </div>
        <div className="flex flex-wrap items-center justify-end gap-2.5">
          {onSave === undefined ? null : (
            <Button variant="secondary" onClick={onSave}>
              <Icon path={BOOKMARK_ICON} size={16} />
              Salvar filtros
            </Button>
          )}
          <Button variant="secondary" onClick={onClear}>
            Limpar
          </Button>
          <Button type="submit" busy={busy}>
            <Icon path={PLAY_ICON} size={16} />
            Gerar relatório
          </Button>
        </div>
      </form>
    </Card>
  );
}

/** Portrait or landscape, as the saved filters keep it (RN-REL-010, RN-REL-026). */
export function OrientationField({ value, onChange }: { value: PageOrientation; onChange: (orientation: PageOrientation) => void }) {
  const labelId = useId();

  return (
    <div className="flex flex-col items-start gap-1.5">
      <span id={labelId} className="text-[13px] font-medium text-text">
        Orientação da folha
      </span>
      <div role="group" aria-labelledby={labelId} className="inline-flex overflow-hidden rounded-control border border-border-input">
        {(
          [
            ['portrait', 'Retrato'],
            ['landscape', 'Paisagem'],
          ] as const
        ).map(([key, label]) => (
          <button
            key={key}
            type="button"
            aria-pressed={value === key}
            onClick={() => onChange(key)}
            className={`h-11 border-0 px-4 text-[13px] font-medium wide:h-[34px] ${value === key ? 'bg-primary text-surface' : 'bg-surface text-text hover:bg-background'}`}
          >
            {label}
          </button>
        ))}
      </div>
      <span className="text-xs text-text-muted">Paisagem cabe melhor em tabelas largas.</span>
    </div>
  );
}

const PREVIEW_LINES = 12;

/** The dialog of printing (prototype Relatorios): a small sheet with the first lines, and the orientation. */
function PrintDialog({
  title,
  view,
  filters,
  context,
  generatedAt,
  orientation,
  onOrientation,
  exporting,
  error,
  onExport,
  onClose,
}: {
  title: string;
  view: ReportView;
  filters: string;
  context: ReportsContext;
  generatedAt: string;
  orientation: PageOrientation;
  onOrientation: (orientation: PageOrientation) => void;
  exporting: ReportFormat | null;
  error: unknown;
  onExport: (format: ReportFormat) => void;
  onClose: () => void;
}) {
  return (
    <Modal
      wide
      title="Imprimir relatório"
      subtitle={`${title} · ${view.headline}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button variant="secondary" busy={exporting === 'pdf'} disabled={exporting !== null} onClick={() => onExport('pdf')}>
            Baixar PDF
          </Button>
          <Button busy={exporting === 'print'} disabled={exporting !== null} onClick={() => onExport('print')}>
            <Icon path={PRINT_ICON} size={16} />
            Imprimir
          </Button>
        </>
      }
    >
      <div className="flex flex-wrap gap-6">
        <div aria-hidden="true" className="flex min-w-0 flex-[999_1_420px] items-start justify-center rounded-xl bg-[#E9EEF1] p-5">
          <div className={`flex w-full flex-col gap-2 overflow-hidden bg-surface px-6 py-5 text-text shadow-[0_4px_16px_rgba(16,40,48,.18)] ${orientation === 'portrait' ? 'aspect-[210/297] max-w-[380px]' : 'aspect-[297/210] max-w-[540px]'}`}>
            <div className="flex items-end justify-between gap-3 border-b-[1.5px] border-text pb-1.5">
              <span className="text-xs font-bold">{context.user.clinicName}</span>
              <span className="text-[10px] font-semibold">Relatório: {title}</span>
            </div>
            <span className="text-[8px] leading-normal text-text-muted">
              Gerado por {context.user.name} em {generatedAt} · {filters}
            </span>
            <table className="w-full border-collapse text-[8px]">
              <thead>
                <tr>
                  {view.columns.map((column) => (
                    <th key={column.label} className={`border-b border-text px-1 py-1 font-semibold text-text-muted ${column.numeric ? 'text-right' : 'text-left'}`}>
                      {column.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {view.rows.slice(0, PREVIEW_LINES).map((row) => (
                  <tr key={row.key}>
                    {row.cells.map((cell, index) => (
                      <td key={view.columns[index]!.label} className={`border-b border-border px-1 py-1 align-top ${view.columns[index]!.numeric ? 'text-right' : ''}`}>
                        {cell}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
        <div className="flex flex-[1_1_260px] flex-col gap-4">
          <OrientationField value={orientation} onChange={onOrientation} />
          <div className="flex flex-col gap-1.5 rounded-[10px] bg-background px-3.5 py-3 text-[13px] leading-normal">
            <span className="font-semibold text-text">A folha sai igual ao PDF</span>
            <span>Cabeçalho da clínica, quem gerou, data e hora e os filtros usados vão sempre impressos. A prévia mostra só as primeiras linhas.</span>
          </div>
          {error === null ? null : <ErrorBox title={errorText(error)} />}
        </div>
      </div>
    </Modal>
  );
}

export const TH = 'border-b border-border bg-[#F7FAFB] px-3 py-2.5 text-[11.5px] font-semibold uppercase tracking-[.05em] text-text-muted';
export const TD = 'border-b border-[#EEF2F5] px-3 py-2.5 align-top';

function ResultTable({ title, view }: { title: string; view: ReportView }) {
  return (
    <table aria-label={title} className="w-full min-w-[640px] border-separate border-spacing-0 text-sm">
      <thead>
        <tr>
          {view.columns.map((column) => (
            <th key={column.label} scope="col" className={`${TH} ${column.numeric ? 'text-right' : 'text-left'}`}>
              {column.label}
            </th>
          ))}
        </tr>
      </thead>
      <tbody className="[&>tr:last-child>*]:border-b-0">
        {view.rows.map((row) => (
          <tr key={row.key} className="hover:bg-[#F7FBFC]">
            {row.cells.map((cell, index) => {
              const { label, numeric, whole } = view.columns[index]!;

              return (
                <td key={label} className={`${TD} ${index === 0 ? 'font-medium' : ''} ${numeric ? 'whitespace-nowrap text-right tabular-nums' : ''} ${whole ? 'whitespace-nowrap' : ''}`}>
                  {cell}
                </td>
              );
            })}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function Stats({ stats }: { stats: ReportView['stats'] }) {
  return (
    <dl className="m-0 grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-3 px-5 pt-4">
      {stats.map((stat) => (
        <div key={stat.label} className="flex flex-col gap-0.5 rounded-xl border border-border px-3.5 py-3">
          <dt className="text-xs text-text-muted">{stat.label}</dt>
          <dd className={`m-0 text-[22px] font-bold tabular-nums tracking-[-0.02em] ${stat.danger ? 'text-danger' : ''}`}>{stat.value}</dd>
        </div>
      ))}
    </dl>
  );
}

function Summaries({ summaries }: { summaries: ReportView['summaries'] }) {
  return (
    <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-3 px-5 pt-4">
      {summaries.map((summary) => (
        <section key={summary.title} aria-label={summary.title} className="rounded-xl border border-border px-3.5 py-3">
          <h3 className="m-0 mb-1.5 text-[13px] font-semibold">{summary.title}</h3>
          <dl className="m-0 flex flex-col gap-1 text-[13px]">
            {summary.rows.map((row) => (
              <div key={row.label} className="flex justify-between gap-3">
                <dt className="text-text-muted">{row.label}</dt>
                <dd className="m-0 text-right font-medium tabular-nums">{row.value}</dd>
              </div>
            ))}
          </dl>
        </section>
      ))}
    </div>
  );
}

/** The result of a report: the filters used, the numbers, a page of lines, and its files (RN-REL-010). */
function Result({
  run,
  result,
  generatedAt,
  busy,
  context,
  orientation,
  onOrientation,
  onRun,
  table,
  children,
}: {
  run: ReportRun;
  result: ReportResult;
  generatedAt: string;
  busy: boolean;
  context: ReportsContext;
  orientation: PageOrientation;
  onOrientation: (orientation: PageOrientation) => void;
  onRun: (run: ReportRun) => void;
  table?: (result: ReportResult) => ReactNode;
  children?: ReactNode;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const titleId = useId();
  const [printing, setPrinting] = useState(false);
  const file = useMutation({
    mutationFn: (format: ReportFormat) => exportReport(api, run, format, orientation),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: RECENT_REPORTS_KEY }),
  });
  const { title } = reportInfo(run.report);
  const view = reportView(result, context.today);
  const meta = metaOf(result);
  const filters = filterTexts(run.report, run.query, context.names).map(({ label, value }) => `${label}: ${value}`);
  const exporting = file.isPending ? file.variables : null;
  const turn = (page: number) => onRun({ ...run, page, generation: meta.generation_id });

  return (
    <Card aria-labelledby={titleId} aria-busy={busy} className="overflow-hidden">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-4">
        <div role="status" className="flex flex-col gap-0.5">
          <h2 id={titleId} className="m-0 text-[17px] font-semibold">
            {view.headline}
          </h2>
          <span className="text-xs text-text-muted">
            Gerado por {context.user.name} em {generatedAt}
          </span>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="secondary"
            disabled={file.isPending}
            onClick={() => {
              file.reset();
              setPrinting(true);
            }}
          >
            <Icon path={PRINT_ICON} size={16} />
            Imprimir
          </Button>
          <Button variant="secondary" busy={exporting === 'pdf'} disabled={file.isPending} aria-label="Baixar PDF" onClick={() => file.mutate('pdf')}>
            <Icon path={DOWNLOAD_ICON} size={16} />
            PDF
          </Button>
          <Button variant="secondary" busy={exporting === 'csv'} disabled={file.isPending} aria-label="Baixar CSV" onClick={() => file.mutate('csv')}>
            <Icon path={FILE_ICON} size={16} />
            CSV
          </Button>
        </div>
      </div>
      {file.isError && !printing ? (
        <div className="px-5 pt-4">
          <ErrorBox title={errorText(file.error)} />
        </div>
      ) : null}
      <div className="flex flex-wrap items-center gap-1.5 border-b border-[#EEF2F5] bg-[#FAFCFD] px-5 py-3">
        <span className="mr-1 text-xs text-text-muted">Filtros usados:</span>
        <ul aria-label="Filtros usados" className="m-0 flex list-none flex-wrap gap-1.5 p-0">
          {filters.map((filter) => (
            <li key={filter} className="inline-flex min-h-[26px] items-center rounded-full bg-neutral-soft px-2.5 text-xs text-neutral-strong">
              {filter}
            </li>
          ))}
        </ul>
      </div>
      {view.stats.length > 0 ? <Stats stats={view.stats} /> : null}
      {view.summaries.length > 0 ? <Summaries summaries={view.summaries} /> : null}
      {view.rows.length === 0 ? (
        <div className="flex flex-col items-center gap-2 px-5 py-10 text-center">
          {/* Payments made meanwhile may leave the page past the end. */}
          <span className="text-base font-semibold">{meta.rows > 0 ? 'Esta página ficou vazia.' : view.empty}</span>
          <span className="text-sm text-text-muted">{meta.rows > 0 ? 'O relatório diminuiu. Volte à página anterior ou gere de novo.' : 'Mude os parâmetros e gere de novo.'}</span>
        </div>
      ) : (
        // The table may be wider than the screen: it scrolls by itself, by touch or keyboard.
        <div role="region" aria-label="Linhas do relatório" tabIndex={0} className={`px-5 py-4 ${busy ? 'opacity-60' : ''}`}>
          <div className="overflow-x-auto rounded-[10px] border border-border">{table === undefined ? <ResultTable title={title} view={view} /> : table(result)}</div>
        </div>
      )}
      {meta.pages > 1 || meta.page > 1 ? (
        <nav aria-label="Páginas" className="flex flex-wrap items-center justify-end gap-3 border-t border-[#EEF2F5] px-5 py-3">
          <span className="text-[13px] text-text-muted">
            Página {meta.page} de {meta.pages}
          </span>
          <Button variant="secondary" disabled={busy || meta.page <= 1} onClick={() => turn(meta.page - 1)}>
            Anterior
          </Button>
          <Button variant="secondary" disabled={busy || meta.page >= meta.pages} onClick={() => turn(meta.page + 1)}>
            Próxima
          </Button>
        </nav>
      ) : null}
      {children}
      {printing ? (
        <PrintDialog
          title={title}
          view={view}
          filters={filters.join('; ')}
          context={context}
          generatedAt={generatedAt}
          orientation={orientation}
          onOrientation={onOrientation}
          exporting={exporting}
          error={file.error}
          onExport={(format) => file.mutate(format, { onSuccess: () => setPrinting(false) })}
          onClose={() => setPrinting(false)}
        />
      ) : null}
    </Card>
  );
}

/** The parameters and what came of them. The state is of the page, which also opens saved filters and links. */
export function ReportPanel({
  report,
  form,
  onForm,
  run,
  onRun,
  onGenerate,
  onClear,
  onSave,
  context,
  headingRef,
  titled = false,
  table,
  after,
}: {
  report: ReportKey;
  form: ReportForm;
  onForm: (form: ReportForm) => void;
  run: ReportRun | null;
  onRun: (run: ReportRun) => void;
  onGenerate: () => void;
  onClear: () => void;
  onSave?: () => void;
  context: ReportsContext;
  headingRef?: Ref<HTMLHeadingElement>;
  titled?: boolean;
  table?: (result: ReportResult) => ReactNode;
  after?: (run: ReportRun, result: ReportResult) => ReactNode;
}) {
  const info = reportInfo(report);
  const asked = useReport(run);
  const errors = fieldErrors(asked.error);
  const orientation = (next: PageOrientation) => onForm({ ...form, orientation: next });

  return (
    <div className="flex min-w-0 flex-col gap-4">
      <ParametersCard report={info} form={form} onForm={onForm} context={context} errors={errors} busy={asked.isFetching} titled={titled} {...(headingRef === undefined ? {} : { headingRef })} onRun={onGenerate} onClear={onClear} {...(onSave === undefined ? {} : { onSave })} />
      {run === null ? (
        <section aria-label="Resultado" className="flex flex-col items-center gap-2.5 rounded-card border border-dashed border-border-input bg-surface px-6 py-12 text-center">
          <span className="flex size-14 items-center justify-center rounded-2xl bg-primary-soft text-primary">
            <Icon path={CHART_ICON} size={26} />
          </span>
          <span className="text-base font-semibold">Nenhum relatório gerado ainda</span>
          <span className="max-w-[420px] text-sm leading-normal text-text-muted">Defina os parâmetros acima e clique em &quot;Gerar relatório&quot;. O resultado aparece aqui, pronto para imprimir ou baixar.</span>
        </section>
      ) : asked.isError ? (
        <ErrorBox title={errorText(asked.error)} messages={Object.values(errors)} />
      ) : asked.data === undefined ? (
        <Card aria-label="Resultado" className="px-5 py-6">
          <p role="status" className="m-0 text-text-muted">
            Gerando…
          </p>
        </Card>
      ) : (
        <Result
          key={run.id}
          run={run}
          result={asked.data}
          generatedAt={instantText(run.at, context.timeZone)}
          busy={asked.isPlaceholderData}
          context={context}
          orientation={form.orientation}
          onOrientation={orientation}
          onRun={onRun}
          {...(table === undefined ? {} : { table })}
        >
          {after?.(run, asked.data)}
        </Result>
      )}
      <span className="text-xs leading-normal text-text-muted">{info.note} Cada geração, impressão ou download fica registrado com quem gerou e os filtros usados.</span>
    </div>
  );
}
