import type { RecentReport, ReportKey, SavedFilter } from '@odontoapp/api-client';
import { Card, ErrorBox, Field, Notice } from '@odontoapp/ui';
import { useQueryClient } from '@tanstack/react-query';
import { Link, useSearch } from '@tanstack/react-router';
import { useRef, useState } from 'react';
import { instantText } from '../agenda';
import { useApi } from '../api';
import {
  datesText,
  droppedText,
  EVERYONE,
  formOf,
  metaOf,
  monthsText,
  newRun,
  overdueLink,
  OVERDUE_REPORT_PATH,
  RELATIVE_PERIODS,
  reportInfo,
  reportQuery,
  savedFilterInput,
  SAVED_FILTERS_KEY,
  startForm,
  useRecentReports,
  useSavedFilters,
  type ReportForm,
  type ReportInfo,
  type ReportRun,
  type ReportsSearch,
} from '../reports';
import { Icon } from './brand';
import { errorText } from './PatientsPage';
import { ActionDialog } from './planParts';
import { OrientationField, ReportPanel, useReportsContext, type ReportsContext } from './reportParts';

const BOOKMARK_ICON = 'M6 3h12v18l-6-4-6 4z';
const CLOCK_ICON = 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2';
const EDIT_ICON = 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4';
const GROUP = 'px-2.5 py-1 text-[11.5px] font-semibold uppercase tracking-[.06em] text-text-muted';

function ReportMenu({ reports, chosen, onChoose }: { reports: ReportInfo[]; chosen: ReportKey; onChoose: (report: ReportKey) => void }) {
  const groups = [
    { title: 'Pacientes', items: reports.filter((report) => !report.financial) },
    { title: 'Financeiro', items: reports.filter((report) => report.financial) },
  ].filter((group) => group.items.length > 0);

  return (
    <nav aria-label="Menu de relatórios" className="flex flex-col gap-3.5 rounded-card border border-border bg-surface px-2.5 py-3.5 shadow-soft">
      {groups.map((group) => (
        <div key={group.title} className="flex flex-col gap-0.5">
          <h2 className={`m-0 ${GROUP}`}>{group.title}</h2>
          {group.items.map((report) => {
            const current = report.key === chosen;

            return (
              <button
                key={report.key}
                type="button"
                aria-current={current ? 'true' : undefined}
                onClick={() => onChoose(report.key)}
                className={`flex items-start gap-2.5 rounded-[10px] border-0 p-2.5 text-left text-text ${current ? 'bg-primary-soft' : 'bg-transparent hover:bg-[#F2F8F9]'}`}
              >
                <span className={`flex size-8 shrink-0 items-center justify-center rounded-[9px] ${current ? 'bg-primary text-surface' : 'bg-neutral-soft text-primary'}`}>
                  <Icon path={report.icon} />
                </span>
                <span className="flex min-w-0 flex-col gap-0.5">
                  <span className={`text-sm ${current ? 'font-semibold' : 'font-medium'}`}>{report.title}</span>
                  <span className="text-xs leading-snug text-text-muted">{report.lead}</span>
                </span>
              </button>
            );
          })}
        </div>
      ))}
    </nav>
  );
}

/** "Dezembro de 2026" or "há 6 meses ou mais": what tells two reports of the same kind apart. */
const criteriaText = ({ report, filters }: Pick<RecentReport, 'report' | 'filters'>) => (report === 'patients_to_return' ? monthsText(filters.months ?? 6) : datesText(filters));

const ITEM = 'flex min-w-0 flex-1 items-center gap-2.5 rounded-[10px] border-0 bg-transparent px-2.5 py-2 text-left text-text hover:bg-[#F2F8F9]';

/** What only the user sees (RN-REL-026): the saved filters and the last reports they generated. */
function Mine({ reports, timeZone, onOpenSaved, onOpenRecent, onEdit }: { reports: ReportInfo[]; timeZone: string; onOpenSaved: (saved: SavedFilter) => void; onOpenRecent: (recent: RecentReport) => void; onEdit: (saved: SavedFilter) => void }) {
  const saved = useSavedFilters();
  const recent = useRecentReports();
  // Only what the user may still generate (RN-REL-002).
  const allowed = (item: { report: ReportKey }) => reports.some((report) => report.key === item.report);
  const filters = (saved.data ?? []).filter(allowed);
  const generated = (recent.data ?? []).filter(allowed);

  return (
    <Card aria-label="Meus relatórios" className="flex flex-col gap-3.5 px-2.5 py-3.5">
      <section aria-labelledby="relatorios-salvos" className="flex flex-col gap-0.5">
        <h2 id="relatorios-salvos" className={`m-0 ${GROUP}`}>
          Meus filtros salvos
        </h2>
        {saved.isError ? (
          <ErrorBox title={errorText(saved.error)} />
        ) : filters.length === 0 ? (
          <p className="m-0 px-2.5 py-1 text-[13px] leading-snug text-text-muted">{saved.isPending ? 'Carregando…' : 'Nenhum ainda. Use "Salvar filtros" para gerar de novo com um clique.'}</p>
        ) : (
          <ul aria-labelledby="relatorios-salvos" className="m-0 list-none p-0">
            {filters.map((item) => (
              <li key={item.id} className="flex items-center">
                <button type="button" onClick={() => onOpenSaved(item)} className={ITEM}>
                  <span className="shrink-0 text-primary">
                    <Icon path={BOOKMARK_ICON} />
                  </span>
                  <span className="flex min-w-0 flex-col gap-px">
                    <span className="text-[13px] font-medium [overflow-wrap:anywhere]">{item.name}</span>
                    <span className="text-xs text-text-muted">
                      {reportInfo(item.report).title} · {item.period === null ? criteriaText(item) : RELATIVE_PERIODS[item.period]}
                    </span>
                  </span>
                </button>
                <button type="button" aria-label={`Alterar filtro ${item.name}`} onClick={() => onEdit(item)} className="flex size-11 shrink-0 items-center justify-center rounded-[10px] border-0 bg-transparent text-text-muted hover:bg-[#F2F8F9] hover:text-primary wide:size-9">
                  <Icon path={EDIT_ICON} size={16} />
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-labelledby="relatorios-recentes" className="flex flex-col gap-0.5">
        <h2 id="relatorios-recentes" className={`m-0 ${GROUP}`}>
          Gerados por mim recentemente
        </h2>
        {recent.isError ? (
          <ErrorBox title={errorText(recent.error)} />
        ) : generated.length === 0 ? (
          <p className="m-0 px-2.5 py-1 text-[13px] leading-snug text-text-muted">{recent.isPending ? 'Carregando…' : 'Nenhum nos últimos 30 dias.'}</p>
        ) : (
          <ul aria-labelledby="relatorios-recentes" className="m-0 list-none p-0">
            {generated.map((item) => (
              <li key={`${item.report}-${item.generated_at}-${JSON.stringify(item.filters)}`} className="flex">
                <button type="button" onClick={() => onOpenRecent(item)} className={ITEM}>
                  <span className="shrink-0 text-primary">
                    <Icon path={CLOCK_ICON} />
                  </span>
                  <span className="flex min-w-0 flex-col gap-px">
                    <span className="text-[13px] font-medium">
                      {reportInfo(item.report).title} · {criteriaText(item)}
                    </span>
                    <span className="text-xs text-text-muted">{instantText(item.generated_at, timeZone)}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
      <span className="px-2.5 text-xs text-text-muted">Só você vê estas duas listas.</span>
    </Card>
  );
}

/** Saves the filters on the screen under a name (RN-REL-026). */
function SaveDialog({ report, form, today, onClose, onSaved }: { report: ReportKey; form: ReportForm; today: string; onClose: () => void; onSaved: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const [orientation, setOrientation] = useState(form.orientation);
  const relative = report !== 'patients_to_return' && form.period in RELATIVE_PERIODS;

  return (
    <ActionDialog
      title="Salvar filtros"
      subtitle={reportInfo(report).title}
      action="Salvar"
      back="Cancelar"
      onClose={onClose}
      run={async () => {
        await api.POST('/saved-filters', { body: savedFilterInput(report, name, { ...form, orientation }, today) });
        await queryClient.invalidateQueries({ queryKey: SAVED_FILTERS_KEY });
        onSaved();
      }}
    >
      <Field label="Nome do filtro" maxLength={60} value={name} onChange={(event) => setName(event.target.value)} hint="De 3 a 60 caracteres. Só você vê." />
      <OrientationField value={orientation} onChange={setOrientation} />
      {relative ? <span className="text-[13px] text-text-muted">O período acompanha o dia em que você abrir o filtro.</span> : null}
    </ActionDialog>
  );
}

/** Renames, updates or removes a saved filter; its filters stay unless the ones on the screen take their place. */
function EditDialog({ saved, screen, context, onClose, onDone }: { saved: SavedFilter; screen: ReportForm | null; context: ReportsContext; onClose: () => void; onDone: (message: string) => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [name, setName] = useState(saved.name);
  const [orientation, setOrientation] = useState(saved.orientation);
  const [replace, setReplace] = useState(false);
  const [removing, setRemoving] = useState(false);
  const path = { params: { path: { filter: saved.id } } };
  const done = async (message: string) => {
    await queryClient.invalidateQueries({ queryKey: SAVED_FILTERS_KEY });
    onDone(message);
  };

  if (removing) {
    return (
      <ActionDialog
        danger
        title="Excluir filtro salvo?"
        text={`"${saved.name}" sai da sua lista. Os relatórios já gerados não mudam.`}
        action="Excluir"
        onClose={onClose}
        run={async () => {
          await api.DELETE('/saved-filters/{filter}', path);
          await done('Filtro excluído.');
        }}
      />
    );
  }

  return (
    <ActionDialog
      title="Alterar filtro salvo"
      subtitle={reportInfo(saved.report).title}
      action="Salvar"
      back="Cancelar"
      onClose={onClose}
      run={async () => {
        const kept = formOf(saved.filters, startForm(saved.report, null), saved.period);
        await api.PUT('/saved-filters/{filter}', { ...path, body: savedFilterInput(saved.report, name, { ...(replace && screen !== null ? screen : kept), orientation }, context.today) });
        await done('Filtro salvo.');
      }}
    >
      <Field label="Nome do filtro" maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />
      <OrientationField value={orientation} onChange={setOrientation} />
      {screen === null ? null : (
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" checked={replace} onChange={(event) => setReplace(event.target.checked)} className="mt-0.5 size-4 accent-primary" />
          Trocar pelos parâmetros que estão na tela
        </label>
      )}
      <button type="button" onClick={() => setRemoving(true)} className="self-start border-0 bg-transparent p-0 text-[13px] font-medium text-danger hover:text-danger-strong">
        Excluir este filtro
      </button>
    </ActionDialog>
  );
}

interface PageState {
  report: ReportKey;
  forms: Partial<Record<ReportKey, ReportForm>>;
  runs: Partial<Record<ReportKey, ReportRun>>;
}

/** What the link asks for, if the user may generate it: "Ver lista" of the dashboard opens the list at once. */
function openedBy(link: ReportsSearch, context: ReportsContext): PageState {
  const first = context.available[0]!.key;
  if (link.relatorio !== 'retorno' || !context.available.some((report) => report.key === 'patients_to_return')) return { report: first, forms: {}, runs: {} };
  const form = { ...startForm('patients_to_return', context.own), person: link.profissional ?? EVERYONE };

  return { report: 'patients_to_return', forms: { patients_to_return: form }, runs: { patients_to_return: newRun('patients_to_return', reportQuery('patients_to_return', form, context.today)) } };
}

function Centre({ context }: { context: ReportsContext }) {
  const link = useSearch({ strict: false }) as ReportsSearch;
  const [state, setState] = useState(() => openedBy(link, context));
  const [dialog, setDialog] = useState<'save' | SavedFilter | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const { report } = state;
  const form = state.forms[report] ?? startForm(report, context.own);
  const run = state.runs[report] ?? null;
  const setForm = (next: ReportForm) => setState((now) => ({ ...now, forms: { ...now.forms, [report]: next } }));
  const setRun = (next: ReportRun) => setState((now) => ({ ...now, runs: { ...now.runs, [report]: next } }));
  /** Opens a report with its filters and generates it, in one click (RN-REL-026). */
  const open = (key: ReportKey, next: ReportForm, dropped: readonly string[]) => {
    setState((now) => ({ report: key, forms: { ...now.forms, [key]: next }, runs: { ...now.runs, [key]: newRun(key, reportQuery(key, next, context.today)) } }));
    setNotice(droppedText(dropped));
    heading.current?.focus();
  };
  /** Without the criterion that is gone, the clinic; or their own plans, for whoever only sees those. */
  const base = (key: ReportKey) => startForm(key, context.wholeClinic ? null : context.own);

  return (
    <>
      <div className="grid items-start gap-5 min-[1100px]:grid-cols-[270px_minmax(0,1fr)] min-[1100px]:grid-rows-[auto_1fr]">
        <ReportMenu
          reports={context.available}
          chosen={report}
          onChoose={(key) => {
            setState((now) => ({ ...now, report: key }));
            setNotice(null);
          }}
        />
        <div className="flex min-w-0 flex-col gap-4 min-[1100px]:row-span-2">
          {notice === null ? null : <Notice live>{notice}</Notice>}
          <ReportPanel
            key={report}
            report={report}
            form={form}
            onForm={setForm}
            run={run}
            onRun={setRun}
            onGenerate={() => {
              setRun(newRun(report, reportQuery(report, form, context.today)));
              setNotice(null);
            }}
            onClear={() => {
              setState((now) => ({ ...now, forms: { ...now.forms, [report]: undefined }, runs: { ...now.runs, [report]: undefined } }));
              setNotice(null);
            }}
            onSave={() => setDialog('save')}
            context={context}
            headingRef={heading}
            after={(shown, result) =>
              result.report === 'overdue' && result.page.data.length > 0 ? (
                <div className="px-5 pb-4">
                  <Link to={OVERDUE_REPORT_PATH} search={overdueLink(shown.query, metaOf(result).generation_id)} className="text-[13px] font-medium text-primary hover:text-primary-strong">
                    Ver parcelas de cada paciente no relatório completo
                  </Link>
                </div>
              ) : null
            }
          />
        </div>
        <Mine
          reports={context.available}
          timeZone={context.timeZone}
          onOpenSaved={(saved) => open(saved.report, formOf(saved.filters, base(saved.report), saved.period, saved.orientation), saved.dropped)}
          onOpenRecent={(recent) => open(recent.report, formOf(recent.filters, base(recent.report)), recent.dropped)}
          onEdit={setDialog}
        />
      </div>
      {dialog === 'save' ? (
        <SaveDialog
          report={report}
          form={form}
          today={context.today}
          onClose={() => setDialog(null)}
          onSaved={() => {
            setDialog(null);
            setNotice('Filtros salvos. Eles aparecem em "Meus filtros salvos". Só você vê.');
          }}
        />
      ) : dialog !== null ? (
        <EditDialog
          key={dialog.id}
          saved={dialog}
          screen={dialog.report === report ? form : null}
          context={context}
          onClose={() => setDialog(null)}
          onDone={(message) => {
            setDialog(null);
            setNotice(message);
          }}
        />
      ) : null}
    </>
  );
}

/** The centre of reports (PRD-007 §3, RN-REL-010 to RN-REL-026; prototype Relatorios). */
export function ReportsPage() {
  const { context, error } = useReportsContext();

  return (
    <div className="flex w-full max-w-[1280px] flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Relatórios</h1>
        <span className="text-sm text-text-muted">Escolha o relatório, defina os parâmetros e gere. Depois é só imprimir ou baixar em PDF ou CSV.</span>
      </div>
      {context === undefined ? (
        error ? (
          <ErrorBox title={errorText(error)} />
        ) : (
          <p role="status" className="m-0 text-text-muted">
            Carregando…
          </p>
        )
      ) : context.available.length === 0 ? (
        <Notice>Seu usuário não tem permissão para ver relatórios. Quem gerencia os usuários da clínica pode liberar.</Notice>
      ) : (
        <Centre context={context} />
      )}
    </div>
  );
}
