import type { Dashboard, DashboardFinancial } from '@odontoapp/api-client';
import { isApiError } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Notice } from '@odontoapp/ui';
import { Link } from '@tanstack/react-router';
import { useId, useState, type ReactNode } from 'react';
import { clinicNow, longDate, timeOf } from '../agenda';
import { brl } from '../catalog';
import { useCurrentUser } from '../currentUser';
import { comparisonText, countText, dayMonth, monthName, share, useDashboard, WHOLE_CLINIC } from '../dashboard';
import { useMyPermissions, useProfessionals } from '../patients';
import { PLANS_VIEW } from '../plans';
import { REPORTS_VIEW } from '../reports';
import { Icon } from './brand';
import { errorText } from './PatientsPage';

const REFRESH_ICON = 'M20 11a8 8 0 1 0-2.3 6.3M20 5v6h-6';
const LINK = 'self-start text-[13px] font-medium text-primary hover:text-primary-strong';

/** Whoever looks at the numbers, and the names the scopes need. */
interface Viewer {
  id: string;
  professional: boolean;
  nameOf: (id: string) => string;
}

function Tile({ label, value, note, dark = false, children }: { label: string; value: number; note: string; dark?: boolean; children?: ReactNode }) {
  const labelId = useId();

  return (
    <div
      role="group"
      aria-labelledby={labelId}
      className={`flex flex-[1_1_200px] flex-col gap-1.5 rounded-card border px-[22px] py-5 ${dark ? 'on-dark bg-gradient-dark-alt border-transparent text-surface shadow-soft' : 'border-border bg-surface shadow-soft'}`}
    >
      <span id={labelId} className={`text-[13px] font-medium ${dark ? 'text-on-dark' : 'text-text-muted'}`}>
        {label}
      </span>
      <span className="text-[32px] font-bold leading-tight tracking-[-0.02em] tabular-nums">{value}</span>
      <span className={`text-[13px] leading-snug ${dark ? 'text-on-dark' : 'text-text-muted'}`}>{note}</span>
      {children}
    </div>
  );
}

function SectionHead({ id, title, scope }: { id: string; title: string; scope: string }) {
  return (
    <div className="flex flex-wrap items-baseline gap-x-2.5 gap-y-0.5">
      <h2 id={id} className="m-0 text-base font-semibold">
        {title}
      </h2>
      <span className="text-[13px] text-text-muted">{scope}</span>
    </div>
  );
}

function Bar({ percent, muted = false }: { percent: number; muted?: boolean }) {
  return (
    <span aria-hidden="true" className="block h-2 overflow-hidden rounded-full bg-[#E9F0F2]">
      <span className={`block h-full rounded-full ${muted ? 'bg-[#9DB4BC]' : 'bg-primary'}`} style={{ width: `${percent}%` }} />
    </span>
  );
}

/** The numbers of the agenda of the day, open to everyone (RN-REL-002, RN-REL-003). */
function AgendaSection({ data, viewer, canReport }: { data: Dashboard; viewer: Viewer; canReport: boolean }) {
  const { agenda, professional_id: professional } = data;
  const scope = professional === null ? 'Clínica inteira' : professional === viewer.id ? 'Só os meus' : viewer.nameOf(professional);

  return (
    <section aria-labelledby="painel-agenda" className="flex flex-col gap-2.5">
      <SectionHead id="painel-agenda" title="Agenda de hoje" scope={scope} />
      <div className="flex flex-wrap gap-4">
        <Tile dark label="Atendimentos hoje" value={agenda.appointments} note="Sem compromissos, bloqueios e cancelados">
          <Link to="/agenda" search={professional === null ? { dia: 'hoje' } : { dia: 'hoje', profissional: professional }} className="self-start text-[13px] font-medium text-surface underline hover:text-on-dark">
            Abrir agenda
          </Link>
        </Tile>
        <Tile label="Faltas hoje" value={agenda.missed} note={agenda.missed === 0 ? 'Nenhuma falta até agora' : `De ${countText(agenda.appointments, 'atendimento', 'atendimentos')} do dia`} />
        <Tile label="Pacientes para retorno" value={agenda.patients_to_return} note={`Último atendimento há ${countText(agenda.return_months, 'mês', 'meses')} ou mais e nada marcado`}>
          {canReport && agenda.patients_to_return > 0 ? (
            <Link to="/relatorios" search={professional === null ? { relatorio: 'retorno' } : { relatorio: 'retorno', profissional: professional }} aria-label="Ver lista de pacientes para retorno" className={LINK}>
              Ver lista
            </Link>
          ) : null}
        </Tile>
      </div>
    </section>
  );
}

function ByProfessional({ rows }: { rows: Dashboard['agenda']['by_professional'] }) {
  const largest = Math.max(0, ...rows.map((row) => row.appointments));

  return (
    <Card aria-labelledby="painel-profissionais" className="overflow-hidden">
      <h2 id="painel-profissionais" className="m-0 border-b border-[#EEF2F5] px-[22px] py-4 text-base font-semibold">
        Atendimentos de hoje por profissional
      </h2>
      {rows.length === 0 ? (
        <p className="m-0 px-[22px] py-5 text-sm text-text-muted">Nenhum atendimento marcado para hoje.</p>
      ) : (
        <ul aria-labelledby="painel-profissionais" className="m-0 list-none p-0">
          {rows.map(({ professional, appointments, missed }) => (
            <li
              key={professional.id}
              className="grid grid-cols-[1fr_auto] items-center gap-x-5 gap-y-2 border-b border-[#EEF2F5] px-[22px] py-3.5 text-sm last:border-b-0 wide:grid-cols-[minmax(160px,1fr)_2fr_180px_88px]"
            >
              <span className="font-semibold">{professional.name ?? 'Profissional que não atende mais'}</span>
              <span className="order-1 col-span-2 wide:order-none wide:col-span-1">
                <Bar percent={share(appointments, largest)} />
              </span>
              <span className="whitespace-nowrap text-[13px] text-text-muted">
                <b className="text-sm text-text">{appointments}</b> {appointments === 1 ? 'atendimento' : 'atendimentos'}
                {missed > 0 ? ` · ${countText(missed, 'falta', 'faltas')}` : ''}
              </span>
              {/* The agenda opens only for whoever still attends. */}
              {professional.name === null ? null : (
                <Link to="/agenda" search={{ dia: 'hoje', profissional: professional.id }} aria-label={`Ver a agenda de ${professional.name}`} className="order-2 col-span-2 justify-self-start whitespace-nowrap text-[13px] font-medium text-primary hover:text-primary-strong wide:order-none wide:col-span-1 wide:justify-self-end">
                  Ver agenda
                </Link>
              )}
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function DueLine({ title, note, cents, danger = false, children }: { title: string; note: string; cents: number; danger?: boolean; children?: ReactNode }) {
  return (
    <div role="group" aria-label={title} className="flex flex-1 items-center justify-between gap-4 border-b border-[#EEF2F5] px-[22px] py-4 last:border-b-0">
      <span className="flex flex-col gap-0.5">
        <span className="text-sm font-semibold">{title}</span>
        <span className="text-[13px] text-text-muted">{note}</span>
        {children}
      </span>
      <span className={`whitespace-nowrap text-xl font-bold tabular-nums tracking-[-0.02em] ${danger ? 'text-danger' : ''}`}>{brl(cents)}</span>
    </div>
  );
}

/** The financial numbers (RN-REL-003 to RN-REL-005), of the clinic or of the plans of one responsible. */
function FinancialSection({ date, financial, viewer, canList }: { date: string; financial: DashboardFinancial; viewer: Viewer; canList: boolean }) {
  const { responsible_id: responsible, received, due_next_days: next, overdue } = financial;
  const { previous } = received;
  const scope = responsible === null ? 'Clínica inteira' : responsible === viewer.id ? 'Só os planos em que você é o responsável' : `Planos de ${viewer.nameOf(responsible)}`;
  const largest = Math.max(received.cents, previous.cents);
  const month = monthName(received.from);
  const bars = [
    { period: received, cents: received.cents, muted: false },
    { period: previous, cents: previous.cents, muted: true },
  ];

  return (
    <section aria-labelledby="painel-financeiro" className="flex flex-col gap-2.5">
      <SectionHead id="painel-financeiro" title="Financeiro" scope={scope} />
      <div className="grid gap-4 wide:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Card aria-label={`Recebido em ${month}`} className="flex flex-col gap-[18px] p-[22px]">
          <div className="flex flex-col gap-1">
            <span className="text-[13px] text-text-muted">
              Recebido em {month}, de {dayMonth(received.from)} a {dayMonth(received.to)}
            </span>
            <span className="text-4xl font-bold leading-[1.1] tracking-[-0.02em] tabular-nums">{brl(received.cents)}</span>
            <span className="text-sm font-medium">{comparisonText(received.cents, previous)}</span>
          </div>
          <dl className="m-0 grid grid-cols-[auto_minmax(40px,1fr)_auto] items-center gap-x-3 gap-y-2.5 text-[13px]">
            {bars.map(({ period, cents, muted }) => (
              <div key={period.from} className="contents">
                <dt className="whitespace-nowrap text-text-muted">
                  <span className="capitalize">{monthName(period.from)}</span>, até dia {Number(period.to.slice(8, 10))}
                </dt>
                <dd aria-hidden="true" className="m-0">
                  <Bar percent={share(cents, largest)} muted={muted} />
                </dd>
                <dd className="m-0 whitespace-nowrap text-right font-semibold tabular-nums">{brl(cents)}</dd>
              </div>
            ))}
          </dl>
          <div className="flex flex-col gap-1.5 border-t border-[#EEF2F5] pt-3.5 text-[13px] leading-snug text-text-muted">
            <span>
              Devolvido a pacientes no período: <b className="whitespace-nowrap text-text">{brl(received.refunded_cents)}</b>, não descontado do recebido.
            </span>
            <span>Inclui pagamentos de planos cancelados depois; por isso pode ser maior que o total da lista de planos.</span>
          </div>
        </Card>
        <Card aria-label="A receber" className="flex flex-col">
          <DueLine title="A receber hoje" note={`Parcelas que vencem em ${dayMonth(date)}`} cents={financial.due_today_cents} />
          <DueLine title="Vence nos próximos 7 dias" note={`De ${dayMonth(next.from)} a ${dayMonth(next.to)}`} cents={next.cents} />
          <DueLine
            title="Total em atraso"
            note={overdue.installments === 0 ? 'Nenhuma parcela em atraso' : `${countText(overdue.installments, 'parcela', 'parcelas')} de ${countText(overdue.patients, 'paciente', 'pacientes')}`}
            cents={overdue.cents}
            danger={overdue.cents > 0}
          >
            {canList && overdue.installments > 0 ? (
              <Link to="/planos" search={responsible === null ? { situacao: 'em-atraso' } : { situacao: 'em-atraso', responsavel: responsible }} className={`mt-1 ${LINK}`}>
                Ver inadimplentes
              </Link>
            ) : null}
          </DueLine>
        </Card>
      </div>
    </section>
  );
}

/**
 * The dashboard (PRD-007 §2, D-090; prototype PainelR5): the day of the
 * agenda and what comes in, in sums. A professional opens on their own numbers.
 */
export function DashboardPage() {
  const me = useCurrentUser();
  const permissions = useMyPermissions();
  const professionals = useProfessionals();
  const [chosen, setChosen] = useState<string | null>(null);
  const selectId = useId();
  const user = me.data?.user;
  const own = user?.kind === 'professional' ? user.id : null;
  const scope = chosen ?? (user === undefined ? undefined : (own ?? WHOLE_CLINIC));
  const dashboard = useDashboard(scope);
  const keys = permissions.data ?? [];
  const people = professionals.data ?? [];
  const data = dashboard.data;
  const viewer: Viewer = { id: user?.id ?? '', professional: own !== null, nameOf: (id) => people.find((person) => person.user_id === id)?.name ?? '…' };
  const options = [
    ...(own === null ? [] : [{ value: own, label: 'Só os meus' }]),
    { value: WHOLE_CLINIC, label: 'Clínica inteira' },
    ...people.filter((person) => person.user_id !== own).map((person) => ({ value: person.user_id, label: person.name })),
  ];
  const refresh = () => void dashboard.refetch();

  return (
    <div className="flex w-full max-w-[1280px] flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Painel</h1>
          <span role="status" className="text-sm text-text-muted">
            {data === undefined || me.data === undefined
              ? dashboard.isError
                ? ''
                : 'Carregando…'
              : `${longDate(data.date)} · atualizado às ${timeOf(clinicNow(me.data.timeZone, new Date(data.generated_at)).minutes)}`}
          </span>
        </div>
        <div className="flex w-full flex-wrap items-end gap-2.5 wide:w-auto">
          <div className="flex min-w-0 flex-[1_1_200px] flex-col gap-1">
            <label htmlFor={selectId} className="text-[13px] font-medium text-text-muted">
              Mostrar números de
            </label>
            <select id={selectId} value={scope ?? ''} onChange={(event) => setChosen(event.target.value)} className="h-11 w-full rounded-control border border-border-input bg-surface px-2.5 text-[15px] text-text wide:h-10 wide:min-w-[220px]">
              {options.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>
          <Button variant="secondary" busy={dashboard.isFetching} onClick={refresh}>
            <Icon path={REFRESH_ICON} size={16} />
            Atualizar
          </Button>
        </div>
      </div>

      {dashboard.isError ? (
        <div className="flex flex-col items-start gap-3">
          <div className="w-full">
            <ErrorBox title="Não foi possível carregar o painel." messages={[isApiError(dashboard.error) ? errorText(dashboard.error) : 'Verifique a conexão e tente de novo.']} />
          </div>
          <Button variant="secondary" busy={dashboard.isFetching} onClick={refresh}>
            Tentar de novo
          </Button>
        </div>
      ) : null}

      {data === undefined ? null : (
        <div aria-busy={dashboard.isPlaceholderData} className={`flex flex-col gap-6 ${dashboard.isPlaceholderData ? 'opacity-60' : ''}`}>
          <AgendaSection data={data} viewer={viewer} canReport={keys.includes(REPORTS_VIEW)} />
          {data.professional_id === null ? <ByProfessional rows={data.agenda.by_professional} /> : null}
          {data.financial === null ? (
            <Notice>
              {viewer.professional
                ? 'Você vê os números financeiros só dos planos em que é o responsável.'
                : 'Os números financeiros não aparecem porque seu usuário não tem essa permissão. Quem gerencia os usuários da clínica pode liberar.'}
            </Notice>
          ) : (
            <FinancialSection date={data.date} financial={data.financial} viewer={viewer} canList={keys.includes(PLANS_VIEW)} />
          )}
        </div>
      )}
    </div>
  );
}
