import type { PlanAccountPage, PlanAccountSummary } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Tag, type Tone } from '@odontoapp/ui';
import { useQuery } from '@tanstack/react-query';
import { Link, useSearch } from '@tanstack/react-router';
import { useId, useState } from 'react';
import { clinicNow, shortDate, useNow } from '../agenda';
import { useApi } from '../api';
import { brl, usePriceTables } from '../catalog';
import { initials, useCurrentUser } from '../currentUser';
import { fieldErrors } from '../forms';
import { PATIENTS_KEY, useMyPermissions, useProfessionals } from '../patients';
import { accountQuery, monthLabel, NO_FILTERS, periodRange, recentMonths, usePlanAccounts, type ListFilters, type PlansSearch, type Situation } from '../planAccounts';
import { PAYMENTS_MANAGE } from '../plans';
import { Icon } from './brand';
import { errorText, useDebounced } from './PatientsPage';
import { SelectField } from './userParts';

const MIN_SEARCH = 3;
const SEARCH_ICON = 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4';
const CLOSE_ICON = 'M6 6l12 12M18 6 6 18';

const plansText = (count: number) => (count === 1 ? '1 plano' : `${count} planos`);

/**
 * The patient of the filter, by the autocomplete (RN-PAC-021): a clinic has
 * too many patients for the closed list of the prototype.
 */
function PatientFilter({ patient, onPatient, error }: { patient: ListFilters['patient']; onPatient: (patient: ListFilters['patient']) => void; error: string | undefined }) {
  const api = useApi();
  const listId = useId();
  const [typed, setTyped] = useState('');
  const [active, setActive] = useState(0);
  const term = useDebounced(typed.trim());
  const found = useQuery({
    queryKey: [...PATIENTS_KEY, 'autocomplete', term],
    enabled: patient === null && term.length >= MIN_SEARCH,
    queryFn: async () => {
      const { data } = await api.GET('/patients/autocomplete', { params: { query: { q: term } } });
      if (data === undefined) throw new Error('Resposta vazia de /patients/autocomplete.');

      return data.data;
    },
  });
  const settled = typed.trim().length >= MIN_SEARCH && term === typed.trim();
  const results = patient === null && settled ? (found.data ?? []) : [];
  const selected = Math.min(active, Math.max(results.length - 1, 0));
  const choose = (chosen: { patient_id: string; name: string }) => {
    setTyped('');
    setActive(0);
    onPatient({ id: chosen.patient_id, name: chosen.name });
  };
  const hint =
    patient !== null || typed.trim() === ''
      ? undefined
      : typed.trim().length < MIN_SEARCH
        ? 'Digite pelo menos 3 caracteres.'
        : settled && found.isError
          ? errorText(found.error)
          : settled && found.isSuccess && results.length === 0
            ? 'Nenhum paciente encontrado.'
            : undefined;

  return (
    <div className="relative">
      <Field
        label="Paciente"
        role="combobox"
        autoComplete="off"
        aria-autocomplete="list"
        aria-expanded={results.length > 0}
        aria-controls={listId}
        aria-activedescendant={results.length > 0 ? `${listId}-${selected}` : undefined}
        placeholder="Todos os pacientes"
        value={patient?.name ?? typed}
        error={error}
        hint={hint}
        onChange={(event) => {
          if (patient !== null) onPatient(null);
          setTyped(event.target.value);
          setActive(0);
        }}
        onKeyDown={(event) => {
          if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive(Math.min(selected + 1, Math.max(results.length - 1, 0)));
          } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(Math.max(selected - 1, 0));
          } else if (event.key === 'Escape') {
            setTyped('');
          } else if (event.key === 'Enter' && results[selected]) {
            event.preventDefault();
            choose(results[selected]);
          }
        }}
      />
      {results.length > 0 ? (
        <ul id={listId} role="listbox" aria-label="Pacientes encontrados" className="absolute inset-x-0 top-full z-20 m-0 mt-1 flex max-h-72 list-none flex-col overflow-y-auto rounded-xl border border-border bg-surface p-0 shadow-float">
          {results.map((item, index) => (
            <li
              key={item.patient_id}
              id={`${listId}-${index}`}
              role="option"
              aria-selected={index === selected}
              onMouseEnter={() => setActive(index)}
              onClick={() => choose(item)}
              className={`flex cursor-pointer flex-col px-3 py-2.5 text-sm ${index > 0 ? 'border-t border-[#EEF2F5]' : ''} ${index === selected ? 'bg-primary-soft' : ''}`}
            >
              <span className="font-semibold">{item.name}</span>
              {item.birth_date ? <span className="text-[12.5px] text-text-muted">nasc. {shortDate(item.birth_date)}</span> : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

/** "Novembro de 2026", "01/11/2026 a 15/11/2026", "desde 01/11/2026", "até 15/11/2026", or null without a period. */
function periodText(filters: ListFilters): string | null {
  if (filters.period !== '' && filters.period !== 'custom') return monthLabel(filters.period);
  const { from, to } = periodRange(filters);
  if (from !== undefined && to !== undefined) return `${shortDate(from)} a ${shortDate(to)}`;
  if (from !== undefined) return `desde ${shortDate(from)}`;

  return to === undefined ? null : `até ${shortDate(to)}`;
}

function FilterCard({ filters, onChange, today, errors }: { filters: ListFilters; onChange: (filters: ListFilters) => void; today: string; errors: Record<string, string> }) {
  const searchId = useId();
  const dateId = useId();
  const professionals = useProfessionals();
  const tables = usePriceTables();
  const set = (change: Partial<ListFilters>) => onChange({ ...filters, ...change });
  const nameOf = (list: { id: string; name: string }[], id: string) => list.find((item) => item.id === id)?.name ?? '…';
  const people = (professionals.data ?? []).map((professional) => ({ id: professional.user_id, name: professional.name }));
  const period = periodText(filters);
  const applied: { label: string; clear: Partial<ListFilters> }[] = [
    ...(filters.search.trim() === '' ? [] : [{ label: `Busca: ${filters.search.trim()}`, clear: { search: '' } }]),
    ...(filters.patient === null ? [] : [{ label: `Paciente: ${filters.patient.name}`, clear: { patient: null } }]),
    ...(filters.number.trim() === '' ? [] : [{ label: `Plano: ${filters.number.trim()}`, clear: { number: '' } }]),
    ...(filters.responsibleId === '' ? [] : [{ label: `Dentista: ${nameOf(people, filters.responsibleId)}`, clear: { responsibleId: '' } }]),
    ...(filters.tableId === '' ? [] : [{ label: `Tabela: ${nameOf(tables.data ?? [], filters.tableId)}`, clear: { tableId: '' } }]),
    ...(period === null ? [] : [{ label: `${filters.dateOf === 'paid' ? 'Pagamento' : 'Vencimento'}: ${period}`, clear: { period: '', from: '', to: '' } }]),
  ];

  return (
    <Card aria-labelledby="planos-filtros" className="flex flex-col gap-3.5 px-[18px] py-4">
      <div className="flex min-h-6 flex-wrap items-center justify-between gap-2">
        <h2 id="planos-filtros" className="m-0 flex items-center gap-2 text-base font-semibold">
          <span className="text-primary">
            <Icon path="M4 6h16M7 12h10M10 18h4" size={18} />
          </span>
          Filtros
        </h2>
        {applied.length > 0 ? (
          <button type="button" onClick={() => onChange({ ...NO_FILTERS, dateOf: filters.dateOf })} className="border-0 bg-transparent p-0 text-[13px] font-medium text-primary hover:text-primary-strong">
            Limpar filtros
          </button>
        ) : null}
      </div>
      <div className="relative">
        <label htmlFor={searchId} className="sr-only">
          Buscar paciente ou procedimento
        </label>
        <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-text-muted">
          <Icon path={SEARCH_ICON} size={18} />
        </span>
        <input
          id={searchId}
          type="search"
          maxLength={200}
          value={filters.search}
          onChange={(event) => set({ search: event.target.value })}
          placeholder="Buscar paciente ou procedimento"
          className="h-11 w-full rounded-[10px] border border-border-input bg-surface pl-10 pr-3 text-[15px] text-text"
        />
      </div>
      <div className="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3">
        <PatientFilter patient={filters.patient} onPatient={(patient) => set({ patient })} error={errors['patient_id']} />
        <Field label="Nº do plano" placeholder="Ex.: 2026-014" maxLength={30} value={filters.number} onChange={(event) => set({ number: event.target.value })} error={errors['number']} />
        <SelectField label="Dentista responsável" value={filters.responsibleId} onChange={(responsibleId) => set({ responsibleId })} error={errors['responsible_id']}>
          <option value="">Todos</option>
          {people.map((person) => (
            <option key={person.id} value={person.id}>
              {person.name}
            </option>
          ))}
        </SelectField>
        <SelectField label="Tabela" value={filters.tableId} onChange={(tableId) => set({ tableId })} error={errors['price_table_id']}>
          <option value="">Todas</option>
          {(tables.data ?? []).map((table) => (
            <option key={table.id} value={table.id}>
              {table.active ? table.name : `${table.name} (inativa)`}
            </option>
          ))}
        </SelectField>
      </div>
      <div className="flex flex-wrap items-end gap-3 rounded-xl bg-background px-3.5 py-3">
        <div className="flex flex-col gap-1">
          <span id={dateId} className="text-[13px] font-medium">
            Filtrar pela data de
          </span>
          <div role="group" aria-labelledby={dateId} className="inline-flex overflow-hidden rounded-[10px] border border-border-input">
            {(
              [
                ['due', 'Vencimento'],
                ['paid', 'Pagamento'],
              ] as const
            ).map(([key, label]) => (
              <button
                key={key}
                type="button"
                aria-pressed={filters.dateOf === key}
                onClick={() => set({ dateOf: key })}
                className={`h-11 border-0 px-4 text-sm font-medium wide:h-[38px] ${filters.dateOf === key ? 'bg-primary text-surface' : 'bg-surface text-text hover:bg-background'}`}
              >
                {label}
              </button>
            ))}
          </div>
        </div>
        <SelectField label="Período" value={filters.period} onChange={(value) => set({ period: value, from: '', to: '' })} className="flex-[0_1_220px]">
          <option value="">Qualquer data</option>
          {recentMonths(today).map((month) => (
            <option key={month} value={month}>
              {monthLabel(month)}
            </option>
          ))}
          <option value="custom">Personalizado</option>
        </SelectField>
        {filters.period === 'custom' ? (
          <>
            <Field label="De" type="date" value={filters.from} onChange={(event) => set({ from: event.target.value })} error={errors['from']} className="flex-[0_1_160px]" />
            <Field label="Até" type="date" value={filters.to} onChange={(event) => set({ to: event.target.value })} error={errors['to']} className="flex-[0_1_160px]" />
          </>
        ) : null}
        <span className="flex-[1_1_220px] text-[12.5px] leading-snug text-text-muted">
          {filters.dateOf === 'paid' ? 'Mostra os planos com pagamento recebido no período, e o total recebido.' : 'Mostra os planos com parcela em aberto que vence no período, inclusive as já vencidas, e quanto falta pagar.'}
        </span>
      </div>
      {applied.length > 0 ? (
        <ul aria-label="Filtros aplicados" className="m-0 flex list-none flex-wrap gap-2 p-0">
          {applied.map((filter) => (
            <li key={filter.label} className="inline-flex min-h-[30px] items-center gap-1 rounded-full bg-primary-soft pl-3 pr-1 text-[13px] font-medium text-primary-strong">
              {filter.label}
              <button type="button" aria-label={`Remover filtro ${filter.label}`} onClick={() => set(filter.clear)} className="inline-flex size-6 items-center justify-center rounded-full border-0 bg-transparent text-primary-strong hover:bg-[#CFE6EA]">
                <Icon path={CLOSE_ICON} size={14} />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </Card>
  );
}

const SITUATIONS: { key: Situation; label: string; dot: string }[] = [
  { key: 'open', label: 'Em aberto', dot: 'bg-primary' },
  { key: 'overdue', label: 'Em atraso', dot: 'bg-danger' },
  { key: 'settled', label: 'Quitados', dot: 'bg-[#1D6B3A]' },
  { key: 'all', label: 'Todos', dot: 'bg-[#4A5B68]' },
];

/** The cards of situation (D-052): they follow the filters, and choosing one filters the list. */
function SituationCards({ summary, situation, onSituation }: { summary: PlanAccountPage | undefined; situation: Situation; onSituation: (situation: Situation) => void }) {
  const text = (key: Situation): [string, string] => {
    if (summary === undefined) return ['—', ' '];
    const { counts, totals } = summary;
    switch (key) {
      case 'open':
        return [brl(totals.open_cents), `${plansText(counts.open)} com parcelas a receber`];
      case 'overdue':
        return [brl(totals.overdue_cents), `${plansText(counts.overdue)} com parcela vencida`];
      case 'settled':
        return [plansText(counts.settled), 'Tudo pago'];
      default:
        return [plansText(counts.all), 'Em aberto e quitados'];
    }
  };

  return (
    <div role="group" aria-label="Situação" className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
      {SITUATIONS.map(({ key, label, dot }) => {
        const [value, sub] = text(key);
        const chosen = situation === key;

        return (
          <button
            key={key}
            type="button"
            aria-pressed={chosen}
            onClick={() => onSituation(key)}
            className={`flex flex-col gap-1.5 rounded-card border bg-surface px-[18px] py-4 text-left text-text shadow-soft ${chosen ? 'border-primary ring-1 ring-primary' : 'border-border hover:border-border-input'}`}
          >
            <span className={`flex items-center gap-2 text-[13px] font-semibold ${key === 'overdue' ? 'text-danger' : ''}`}>
              <span aria-hidden="true" className={`size-2 rounded-full ${dot}`} />
              {label}
            </span>
            <span className="text-2xl font-bold tabular-nums tracking-[-0.02em]">{value}</span>
            <span className="text-[12.5px] text-text-muted">{sub}</span>
          </button>
        );
      })}
    </div>
  );
}

function situationOf(account: PlanAccountSummary): { label: string; tone: Tone; note: string } {
  if (account.settled_on !== null) return { label: 'Quitado', tone: 'primary', note: `Quitado em ${shortDate(account.settled_on)}` };
  // Without payments there is no day to show.
  if (account.settled) return { label: 'Quitado', tone: 'primary', note: 'Tudo pago' };
  const due = account.next_due_date === null ? '' : shortDate(account.next_due_date);

  return account.overdue ? { label: `${account.overdue_installments} em atraso`, tone: 'danger', note: `Atrasada desde ${due}` } : { label: 'Em dia', tone: 'success', note: `Próx. vencimento ${due}` };
}

function AccountRow({ account, situation, canReceive }: { account: PlanAccountSummary; situation: Situation; canReceive: boolean }) {
  const name = account.patient.name ?? 'Paciente';
  const { label, tone, note } = situationOf(account);
  const share = account.total_cents === 0 ? 100 : Math.round((account.paid_cents / account.total_cents) * 100);
  const [keyLabel, keyValue] =
    account.received_cents !== null
      ? ['Recebido no período', account.received_cents]
      : account.due_cents !== null
        ? ['Vence no período', account.due_cents]
        : situation === 'overdue'
          ? ['Vencido', account.overdue_cents]
          : ['Falta pagar', account.open_cents];
  const red = account.overdue && account.received_cents === null;
  const receive = canReceive && !account.settled;
  const params = { patientId: account.patient.id, planId: account.plan_id };

  return (
    <li aria-label={`Plano #${account.number} de ${name}`} className="flex flex-wrap items-center gap-x-5 gap-y-3.5 border-b border-[#EEF2F5] px-4 py-3.5 last:border-b-0 hover:bg-[#F7FBFC]">
      <div className="flex min-w-0 flex-[2_1_260px] items-center gap-3">
        <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-primary-soft text-sm font-bold text-primary-strong">
          {initials(name)}
        </span>
        <div className="flex min-w-0 flex-col gap-0.5">
          <span className="text-[15px] font-semibold">{name}</span>
          <span className="text-[12.5px] text-text-muted">
            <Link to="/pacientes/$patientId/planos/$planId" params={params}>
              #{account.number}
            </Link>{' '}
            · {account.responsible.name ?? 'Profissional que não atende mais'} · {account.price_table.name ?? '—'}
          </span>
        </div>
      </div>
      <div className="flex flex-[1_1_180px] flex-col gap-1.5">
        <span className="text-[12.5px] text-text-muted">
          Pago {brl(account.paid_cents)} de {brl(account.total_cents)}
        </span>
        <span aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-[#E3EAEE]">
          <span className={`block h-full rounded-full ${account.settled ? 'bg-[#1D6B3A]' : account.overdue ? 'bg-danger' : 'bg-primary'}`} style={{ width: `${share}%` }} />
        </span>
      </div>
      <div className="flex flex-[1_1_150px] flex-col gap-0.5">
        <span className="text-xs text-text-muted">{keyLabel}</span>
        <span className={`text-base font-bold tabular-nums ${red ? 'text-danger' : ''}`}>{brl(keyValue)}</span>
      </div>
      <div className="flex flex-[1_1_150px] flex-col items-start gap-1">
        <Tag tone={tone}>{label}</Tag>
        <span className="text-xs text-text-muted">{note}</span>
      </div>
      <Link
        to="/pacientes/$patientId/planos/$planId"
        params={params}
        aria-label={`${receive ? 'Receber' : 'Abrir'} plano #${account.number}`}
        className={`inline-flex h-11 min-w-[104px] items-center justify-center rounded-control px-3.5 text-sm no-underline wide:h-[38px] ${
          receive && account.overdue ? 'bg-primary font-semibold text-surface hover:bg-primary-strong hover:text-surface' : 'border border-border-input bg-surface font-medium text-text hover:bg-background'
        }`}
      >
        {receive ? 'Receber' : 'Abrir'}
      </Link>
    </li>
  );
}

/** The total of what passes the filters (RN-FIN-023); with a period, what was received or is still to pay in it (D-052). */
function totalOf(totals: PlanAccountPage['totals'], situation: Situation, period: string | null): [string, number] {
  if (totals.received_cents !== null) return [`recebido${period === null ? ' no período' : ` · ${period}`}`, totals.received_cents];
  if (totals.due_cents !== null) return [`vence${period === null ? ' no período' : ` · ${period}`}`, totals.due_cents];
  switch (situation) {
    case 'open':
      return ['falta pagar', totals.open_cents];
    case 'overdue':
      return ['vencido', totals.overdue_cents];
    case 'settled':
      return ['recebido', totals.paid_cents];
    default:
      return ['valor total', totals.total_cents];
  }
}

/**
 * Plans and accounts to receive (RN-FIN-023, D-052; prototype PlanosLista):
 * the approved plans in force of the clinic, with filters always visible,
 * the cards of situation and the total, all following the filters.
 */
export function PlansPage() {
  const me = useCurrentUser();
  const now = useNow();
  const permissions = useMyPermissions();
  // The link only chooses how the list opens; from there on, the filters are of the screen.
  const link = useSearch({ strict: false }) as PlansSearch;
  const [filters, setFilters] = useState<ListFilters>({ ...NO_FILTERS, responsibleId: link.responsavel ?? '' });
  const [situation, setSituation] = useState<Situation>(link.situacao === 'em-atraso' ? 'overdue' : 'open');
  const [page, setPage] = useState(1);
  const search = useDebounced(filters.search);
  const number = useDebounced(filters.number);
  const today = clinicNow(me.data?.timeZone ?? 'America/Sao_Paulo', now).date;
  const query = accountQuery({ ...filters, search, number });
  const summary = usePlanAccounts(query, 'all', 1);
  const list = usePlanAccounts(query, situation, page);
  const canReceive = (permissions.data ?? []).includes(PAYMENTS_MANAGE);
  const change = (next: ListFilters) => {
    setFilters(next);
    setPage(1);
  };
  const errors = fieldErrors(list.error);
  const label = SITUATIONS.find((item) => item.key === situation)?.label ?? '';
  const pages = list.data?.meta.pages ?? 0;

  // Payments made meanwhile may leave the page past the end: back to the last one.
  if (!list.isPlaceholderData && pages > 0 && page > pages) setPage(pages);

  return (
    <>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Planos e contas a receber</h1>
        <span className="text-sm text-text-muted">Quem está devendo, quem paga em dia e o que falta receber, em um só lugar.</span>
      </div>

      <FilterCard filters={filters} onChange={change} today={today} errors={errors} />
      <SituationCards
        summary={summary.isError ? undefined : summary.data}
        situation={situation}
        onSituation={(next) => {
          setSituation(next);
          setPage(1);
        }}
      />

      <Card aria-label={label} aria-busy={list.isFetching} className="overflow-hidden">
        {list.isPending ? (
          <p role="status" className="m-0 px-4 py-6 text-text-muted">
            Carregando…
          </p>
        ) : list.isError ? (
          <div className="p-4">
            <ErrorBox title={errorText(list.error)} messages={Object.values(errors)} />
          </div>
        ) : (
          <>
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#EEF2F5] px-4 py-3">
              <span role="status" className="text-sm font-semibold">
                {label} · {plansText(list.data.totals.count)}
              </span>
              <span className="text-[12.5px] text-text-muted">{list.data.meta.per_page} por página</span>
            </div>
            {list.data.data.length === 0 ? (
              Object.keys(query).length === 0 ? (
                <div className="flex flex-col items-center gap-2 px-5 py-10 text-center">
                  <span className="text-base font-semibold">Nenhum plano nesta situação</span>
                  <span className="text-sm text-text-muted">Os planos entram aqui quando o orçamento é aprovado.</span>
                </div>
              ) : (
                <div className="flex flex-col items-center gap-2 px-5 py-10 text-center">
                  <span className="text-base font-semibold">Nenhum plano com esses filtros</span>
                  <span className="text-sm text-text-muted">Tire um filtro ou escolha outro período.</span>
                </div>
              )
            ) : (
              <ul aria-label="Planos" className="m-0 list-none p-0">
                {list.data.data.map((account) => (
                  <AccountRow key={account.plan_id} account={account} situation={situation} canReceive={canReceive} />
                ))}
              </ul>
            )}
            {pages > 1 ? (
              <nav aria-label="Páginas" className="flex flex-wrap items-center justify-end gap-3 border-t border-[#EEF2F5] px-4 py-3">
                <span className="text-[13px] text-text-muted">
                  Página {list.data.meta.page} de {pages}
                </span>
                <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                  Anterior
                </Button>
                <Button variant="secondary" disabled={page >= pages} onClick={() => setPage(page + 1)}>
                  Próxima
                </Button>
              </nav>
            ) : null}
            <TotalLine page={list.data} situation={situation} period={periodText(filters)} />
          </>
        )}
      </Card>

      <div className="flex flex-col gap-1 text-xs leading-normal text-text-muted">
        <span>&quot;Em atraso&quot; = parcela não quitada com vencimento antes de hoje, {shortDate(today)}. Os cartões e o total já consideram os filtros.</span>
        <span>Só entram planos aprovados em vigor. Orçamentos e planos cancelados ficam na ficha do paciente.</span>
      </div>
    </>
  );
}

function TotalLine({ page, situation, period }: { page: PlanAccountPage; situation: Situation; period: string | null }) {
  const [label, value] = totalOf(page.totals, situation, period);

  return (
    <div className="flex flex-wrap justify-between gap-2 border-t border-[#EEF2F5] bg-[#FAFCFD] px-4 py-3 text-[13.5px]">
      <span className="font-semibold">
        {plansText(page.totals.count)} · {label}
      </span>
      <span className="font-bold tabular-nums">{brl(value)}</span>
    </div>
  );
}
