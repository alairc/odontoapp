import type { AgendaAppointment, AgendaDay, AgendaPreferences, AgendaView, Appointment, Professional, WaitlistRequest } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useSearch } from '@tanstack/react-router';
import { useState } from 'react';
import {
  addDays,
  AGENDA_KEY,
  clinicNow,
  CONFIGURE,
  dayLabel,
  isActive,
  linkedPreferences,
  longDate,
  MANAGE,
  MAX_SIDE_BY_SIDE,
  minutesOf,
  mondayOf,
  SHORT_WEEKDAYS,
  STATUS_LABELS,
  startingProfessional,
  startingSideBySide,
  useAgendaDays,
  useAgendasSideBySide,
  useAgendaPreferences,
  useNow,
  useSavePreferences,
  useWaitlist,
  weekdayOf,
  weekLabel,
  type AgendaLink,
} from '../agenda';
import { dayIsOpen, freeSlotAt, occupiesTime } from '../agendaTimes';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { useMyPermissions, useProfessionals } from '../patients';
import { AgendaEntryForm, RescheduleDialog, type ChosenPatient, type EntryResult } from './AgendaEntryForm';
import { AgendaGrid, AgendaLegend, appointmentTitle, releasedKey, type GridColumn } from './AgendaGrid';
import { AffectedList } from './AffectedList';
import { AgendaSearch } from './AgendaSearch';
import { AppointmentPanel } from './AppointmentPanel';
import { errorText } from './PatientsPage';
import { Icon } from './brand';
import { RemovedProfessionalAlert } from './RemovedProfessionalAlert';
import { UserAvatar } from './userParts';
import { WaitlistPanel, type OpenReleased } from './Waitlist';

type View = AgendaView;
type Filter = 'all' | 'scheduled' | 'confirmed' | 'attended' | 'lost';

const FILTERS: Record<Filter, (item: AgendaAppointment) => boolean> = {
  all: () => true,
  scheduled: (item) => item.status === 'scheduled',
  confirmed: (item) => item.status === 'confirmed',
  attended: (item) => item.status === 'attended',
  lost: (item) => item.status === 'missed' || item.status === 'cancelled',
};

/** The days the week shows (RN-AGE-041): Monday to Sunday, only days of attendance or with something in them. */
function weekDays(days: AgendaDay[]): AgendaDay[] {
  const shown = days.filter((day) => day.working || day.appointments.length > 0 || day.blocks.length > 0);

  return shown.length > 0 ? shown : days.filter((day) => day.weekday <= 5);
}

const treatments = (days: AgendaDay[]) => days.flatMap((day) => day.appointments.filter((item) => item.kind === 'treatment'));

function AgendaTitle() {
  return <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Agenda</h1>;
}

/** The agenda of one professional, by week or by day (RN-AGE-041, RN-AGE-044). */
export function AgendaPage() {
  const me = useCurrentUser();
  const professionals = useProfessionals();
  const preferences = useAgendaPreferences();
  const link = useSearch({ strict: false }) as AgendaLink;

  const failure = me.error ?? professionals.error ?? preferences.error;
  if (failure) {
    return (
      <>
        <AgendaTitle />
        <ErrorBox title={errorText(failure)} />
      </>
    );
  }

  if (me.data === undefined || professionals.data === undefined || preferences.data === undefined) {
    return (
      <>
        <AgendaTitle />
        <p role="status" className="m-0 text-text-muted">
          Carregando a agenda…
        </p>
      </>
    );
  }

  return <AgendaScreen userId={me.data.user.id} timeZone={me.data.timeZone} professionals={professionals.data} saved={linkedPreferences(preferences.data, link)} />;
}

type Entry = { professionalId: string; date: string; start: number | null; end?: number | null; patient?: ChosenPatient | null; waitlistRequestId?: string | null };

const VIEWS: { view: View; label: string }[] = [
  { view: 'week', label: 'Semana' },
  { view: 'day', label: 'Dia' },
  { view: 'side_by_side', label: 'Lado a lado' },
];

function AgendaScreen({ userId, timeZone, professionals, saved }: { userId: string; timeZone: string; professionals: Professional[]; saved: AgendaPreferences }) {
  const now = clinicNow(timeZone, useNow());
  const [view, setView] = useState<View>(saved.view);
  const [date, setDate] = useState(saved.date ?? now.date);
  const [professionalId, setProfessionalId] = useState(() => startingProfessional(professionals, saved.professional_id, userId));
  const [sideBySide, setSideBySide] = useState(() => startingSideBySide(professionals, saved.side_by_side));
  const [filter, setFilter] = useState<Filter>('all');
  const [selected, setSelected] = useState<string | null>(null);
  const save = useSavePreferences();
  const permissions = useMyPermissions();
  const canManage = (permissions.data ?? []).includes(MANAGE);
  const canConfigure = (permissions.data ?? []).includes(CONFIGURE);
  const [entry, setEntry] = useState<Entry | null>(null);
  const [rescheduling, setRescheduling] = useState<Appointment | null>(null);
  const [result, setResult] = useState<EntryResult | null>(null);
  const [waitlistOpen, setWaitlistOpen] = useState(false);
  const [released, setReleased] = useState<OpenReleased | null>(null);
  const waitlist = useWaitlist();

  const sideView = view === 'side_by_side';
  const from = view === 'week' ? mondayOf(date) : date;
  const to = view === 'week' ? addDays(from, 6) : date;
  const agenda = useAgendaDays(sideView ? null : professionalId, from, to);
  const side = useAgendasSideBySide(date, sideBySide, sideView);
  const professional = professionals.find((item) => item.user_id === professionalId);
  const loaded = sideView ? side : agenda;

  const remember = (next: { view?: View; date?: string; professionalId?: string | null; sideBySide?: string[] }) => {
    const state = {
      view: next.view ?? view,
      date: next.date ?? date,
      professionalId: next.professionalId === undefined ? professionalId : next.professionalId,
      sideBySide: next.sideBySide ?? sideBySide,
    };
    if (next.view) setView(next.view);
    if (next.date) setDate(next.date);
    if (next.professionalId !== undefined) setProfessionalId(next.professionalId);
    if (next.sideBySide) setSideBySide(next.sideBySide);
    setSelected(null);
    setReleased(null);
    save.mutate({ view: state.view, date: state.date, professional_id: state.professionalId, side_by_side: state.sideBySide });
  };
  const step = view === 'week' ? 7 : 1;

  if (professional === undefined) {
    return (
      <>
        <AgendaTitle />
        <Notice tone="neutral">A clínica ainda não tem profissionais com agenda. Convide um profissional em Configurações › Usuários.</Notice>
      </>
    );
  }

  const today = (sideView ? side.data?.today : agenda.data?.today) ?? now.date;
  const dayHeader = (day: AgendaDay) => (
    <>
      <span className={`text-[11.5px] font-semibold uppercase tracking-[.05em] ${day.date === today ? 'text-primary-strong' : 'text-text-muted'}`}>
        {SHORT_WEEKDAYS[weekdayOf(day.date) - 1]}
        {day.date === today ? ' · hoje' : ''}
      </span>
      <span className={`flex h-7 min-w-8 items-center justify-center rounded-full px-1.5 text-base font-bold ${day.date === today ? 'bg-primary text-surface' : ''}`}>{day.date.slice(8, 10)}</span>
    </>
  );
  const shown = agenda.data === undefined ? [] : view === 'week' ? weekDays(agenda.data.days) : agenda.data.days;
  /** Each column: its day and whose agenda it is. */
  const columns: (GridColumn & { professional: Professional })[] = sideView
    ? (side.data?.columns ?? []).flatMap((column) => {
        const owner = professionals.find((item) => item.user_id === column.professional_id);
        if (owner === undefined) return [];
        const count = treatments([column.day]).filter((item) => occupiesTime(item.status)).length;

        return [
          {
            key: owner.user_id,
            today: column.day.date === today,
            context: owner.name,
            day: column.day,
            professional: owner,
            header: (
              <span className="flex items-center gap-2.5 self-stretch text-left">
                <UserAvatar name={owner.name} kind="professional" agendaColor={owner.agenda_color} className="size-[34px] shrink-0 rounded-full text-[12.5px]" />
                <span className="flex min-w-0 flex-col">
                  <span className="truncate text-[14.5px] font-semibold">{owner.name}</span>
                  <span className="text-[12.5px] text-text-muted">
                    {count === 1 ? '1 atendimento' : `${count} atendimentos`}
                    {column.day.hours && dayIsOpen(column.day) ? ` · ${column.day.hours.start}–${column.day.hours.end}` : ' · sem atendimento'}
                  </span>
                </span>
              </span>
            ),
          },
        ];
      })
    : shown.map((day) => ({ key: day.date, today: day.date === today, context: dayLabel(day.date), day, professional, header: dayHeader(day) }));
  const pickedColumn = columns.find((column) => column.day.appointments.some((item) => item.id === selected));
  const picked = pickedColumn?.day.appointments.find((item) => item.id === selected);
  const visibleToday = !sideView && shown.some((day) => day.date === today);
  const entryDate = view === 'week' ? (from <= today && today <= to ? today : from) : date;
  const firstProfessional = sideView ? (columns[0]?.professional ?? professional) : professional;

  const openEntry = (next: Entry) => {
    setResult(null);
    setEntry(next);
  };
  const scheduleFromWaitlist = (request: WaitlistRequest | null, time: OpenReleased | null) => {
    const patient = request ? { patient_id: request.patient_id, name: request.patient_name ?? 'Paciente' } : null;
    const owner = time?.professionalId ?? request?.professional_id ?? firstProfessional.user_id;
    openEntry({
      professionalId: professionals.some((item) => item.user_id === owner) ? owner : firstProfessional.user_id,
      date: time?.date ?? entryDate,
      start: time ? minutesOf(time.slot.start) : null,
      end: time ? minutesOf(time.slot.end) : null,
      patient,
      waitlistRequestId: request?.id ?? null,
    });
  };
  const showPanel = picked !== undefined && pickedColumn !== undefined;
  const showWaitlist = waitlistOpen || released !== null;

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Agenda</h1>
          <span className="text-sm text-text-muted">
            {sideView ? `${longDate(date)} · profissionais lado a lado` : `${professional.name} · ${view === 'week' ? `semana de ${weekLabel(from)}` : dayLabel(date)}`}
          </span>
        </div>
        {canManage || canConfigure ? (
          <Button onClick={() => openEntry({ professionalId: firstProfessional.user_id, date: entryDate, start: null })}>
            <Icon path="M12 5v14M5 12h14" />
            Novo agendamento
          </Button>
        ) : null}
      </div>

      <Card className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5 px-4 py-3">
        {sideView ? null : (
          <label className="flex items-center gap-2">
            <span className="sr-only">Profissional</span>
            <select
              value={professionalId ?? ''}
              onChange={(event) => remember({ professionalId: event.target.value })}
              className="h-[38px] min-w-[190px] rounded-control border border-border-input bg-surface px-2.5 text-sm font-semibold"
            >
              {professionals.map((item) => (
                <option key={item.user_id} value={item.user_id}>
                  {item.name}
                </option>
              ))}
            </select>
          </label>
        )}
        <div className="flex items-center gap-1.5">
          <button type="button" aria-label={view === 'week' ? 'Semana anterior' : 'Dia anterior'} onClick={() => remember({ date: addDays(date, -step) })} className="flex size-[38px] items-center justify-center rounded-control border border-border-input bg-surface">
            <Icon path="m15 6-6 6 6 6" />
          </button>
          <Button variant="secondary" onClick={() => remember({ date: now.date })}>
            Hoje
          </Button>
          <button type="button" aria-label={view === 'week' ? 'Próxima semana' : 'Próximo dia'} onClick={() => remember({ date: addDays(date, step) })} className="flex size-[38px] items-center justify-center rounded-control border border-border-input bg-surface">
            <Icon path="m9 6 6 6-6 6" />
          </button>
        </div>
        <div role="group" aria-label="Visão" className="inline-flex overflow-hidden rounded-[10px] border border-border-input">
          {VIEWS.map((option, index) => (
            <button
              key={option.view}
              type="button"
              aria-pressed={view === option.view}
              onClick={() => remember({ view: option.view, date: option.view !== 'week' && view === 'week' ? entryDate : date })}
              className={`h-9 px-4 text-sm font-medium ${index > 0 ? 'border-l border-border-input' : ''} ${view === option.view ? 'bg-primary text-surface' : 'bg-surface text-text'}`}
            >
              {option.label}
            </button>
          ))}
        </div>
        <button
          type="button"
          aria-pressed={showWaitlist}
          onClick={() => {
            setWaitlistOpen(!showWaitlist);
            setReleased(null);
          }}
          className={`inline-flex h-[38px] items-center gap-2 rounded-control border px-3 text-sm font-medium ${showWaitlist ? 'border-primary bg-primary-soft text-primary-strong' : 'border-border-input bg-surface text-text'}`}
        >
          Lista de espera
          {waitlist.data ? <span className="rounded-full bg-primary-soft px-2 text-[12.5px] font-semibold text-primary-strong">{waitlist.data.length}</span> : null}
        </button>
        {sideView ? (
          <div role="group" aria-label="Profissionais na tela" className="flex flex-wrap items-center gap-2 wide:ml-auto">
            <span className="text-[13px] text-text-muted">Mostrar:</span>
            {professionals.map((item) => {
              const on = sideBySide.includes(item.user_id);
              const locked = on && sideBySide.length === 1;
              const full = !on && sideBySide.length >= MAX_SIDE_BY_SIDE;

              return (
                <button
                  key={item.user_id}
                  type="button"
                  aria-pressed={on}
                  disabled={locked || full}
                  title={locked ? 'Mostre ao menos um profissional.' : full ? `No máximo ${MAX_SIDE_BY_SIDE} profissionais lado a lado.` : undefined}
                  onClick={() => remember({ sideBySide: on ? sideBySide.filter((id) => id !== item.user_id) : professionals.map((other) => other.user_id).filter((id) => id === item.user_id || sideBySide.includes(id)) })}
                  className={`inline-flex h-[34px] items-center gap-2 rounded-full border py-0 pl-1.5 pr-3 text-[13.5px] font-medium disabled:cursor-not-allowed ${on ? 'border-primary bg-primary-soft text-primary-strong' : 'border-border-input bg-surface text-text'}`}
                >
                  <UserAvatar name={item.name} kind="professional" agendaColor={item.agenda_color} className="size-[22px] rounded-full text-[10.5px]" />
                  {item.name}
                </button>
              );
            })}
          </div>
        ) : (
          <AgendaSearch
            key={professional.user_id}
            professionalId={professional.user_id}
            professionalName={professional.name}
            onPick={(item) => {
              remember({ view: 'day', date: item.date });
              setSelected(item.id);
            }}
          />
        )}
      </Card>

      <RemovedProfessionalAlert
        canManage={canManage}
        onMessage={(message) => setResult({ message })}
        onBookElsewhere={(item) => {
          openEntry({
            professionalId: firstProfessional.user_id,
            date: item.date >= today ? item.date : entryDate,
            start: minutesOf(item.start),
            end: minutesOf(item.end),
            patient: item.patient_id ? { patient_id: item.patient_id, name: item.patient_name ?? 'Paciente' } : null,
          });
        }}
      />
      {result ? <EntryNotice result={result} professionals={professionals} onClose={() => setResult(null)} /> : null}
      {loaded.isError ? <ErrorBox title={errorText(loaded.error)} /> : null}
      {loaded.data === undefined && !loaded.isError ? (
        <p role="status" className="m-0 text-text-muted">
          Carregando a agenda…
        </p>
      ) : null}

      {loaded.data === undefined ? null : (
        <>
          {sideView ? null : <StatusCards days={shown} scope={view === 'week' ? 'na semana' : 'no dia'} filter={filter} onFilter={setFilter} />}
          {visibleToday ? <NextUp day={shown.find((day) => day.date === today) as AgendaDay} nowMinutes={now.minutes} canManage={canManage} onSelect={setSelected} /> : null}
          <div className="flex flex-wrap items-start gap-[18px]">
            <Card aria-label="Grade da agenda" className="min-w-0 flex-[999_1_560px] overflow-hidden">
              <AgendaGrid
                label={sideView ? 'Agenda do dia por profissional' : `Agenda de ${professional.name}`}
                columns={columns}
                nowMinutes={now.minutes}
                selectedId={selected}
                alerts={sideView ? side.data?.patient_alerts : agenda.data?.patient_alerts}
                highlight={(item) => sideView || filter === 'all' || (item.kind === 'treatment' && FILTERS[filter](item))}
                onPick={(item) => {
                  setSelected(item.id);
                  setReleased(null);
                }}
                onPickTime={
                  canManage
                    ? (column, minutes) => {
                        const start = freeSlotAt(column.day, minutes);
                        if (start === null) return;
                        openEntry({ professionalId: sideView ? column.key : professional.user_id, date: column.day.date, start });
                      }
                    : undefined
                }
                selectedReleased={released?.key ?? null}
                onPickReleased={(column, slot) => {
                  const key = releasedKey(column.key, slot);
                  setSelected(null);
                  setReleased(released?.key === key ? null : { key, professionalId: sideView ? column.key : professional.user_id, date: column.day.date, slot });
                }}
              />
              {sideView ? (
                <div className="flex flex-wrap gap-x-3.5 gap-y-1.5 border-t border-[#EEF2F5] bg-[#FAFCFD] px-4 py-3 text-xs text-text-muted">
                  <span>Cada coluna segue o expediente, os bloqueios e os feriados do próprio profissional.</span>
                  {canManage ? <span className="wide:ml-auto">Clique num horário livre para agendar com o profissional da coluna.</span> : null}
                </div>
              ) : null}
              <AgendaLegend />
            </Card>
            {showPanel || showWaitlist ? (
              <div className="flex min-w-0 flex-[1_1_340px] flex-col gap-[18px] wide:max-w-[420px]">
                {showPanel ? (
                  <AppointmentPanel
                    key={picked.id}
                    id={picked.id}
                    title={appointmentTitle(picked)}
                    professionalName={pickedColumn.professional.name}
                    timeZone={timeZone}
                    today={today}
                    nowMinutes={now.minutes}
                    canManage={canManage}
                    onClose={() => setSelected(null)}
                    onReschedule={setRescheduling}
                  />
                ) : null}
                {showWaitlist ? (
                  <WaitlistPanel
                    professionals={professionals}
                    released={released}
                    canManage={canManage}
                    onSchedule={scheduleFromWaitlist}
                    onMessage={(message) => setResult({ message })}
                    onClose={() => {
                      setWaitlistOpen(false);
                      setReleased(null);
                    }}
                  />
                ) : null}
              </div>
            ) : null}
          </div>
        </>
      )}

      {entry ? (
        <AgendaEntryForm
          key={`${entry.professionalId}-${entry.date}-${entry.start ?? ''}-${entry.waitlistRequestId ?? ''}`}
          professionals={professionals}
          initial={entry}
          canManage={canManage}
          canConfigure={canConfigure}
          onClose={() => setEntry(null)}
          onDone={(done) => {
            setEntry(null);
            setReleased(null);
            setResult(done);
          }}
        />
      ) : null}
      {rescheduling && picked && pickedColumn ? (
        <RescheduleDialog
          appointment={rescheduling}
          title={appointmentTitle(picked)}
          professionalName={pickedColumn.professional.name}
          professionals={professionals}
          onClose={() => setRescheduling(null)}
          onDone={(done) => {
            setRescheduling(null);
            setResult(done);
          }}
        />
      ) : null}
    </>
  );
}

/** What the last save did; a new block lists the appointments under it, to reschedule or cancel (RN-AGE-023). */
function EntryNotice({ result, professionals, onClose }: { result: EntryResult; professionals: Professional[]; onClose: () => void }) {
  const affected = result.affected ?? [];

  return (
    <Notice tone={affected.length > 0 ? 'neutral' : 'success'} live>
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
          <strong className="font-semibold">{result.message}</strong>
          {affected.length > 0 ? (
            <>
              <span>{affected.length === 1 ? 'Um agendamento ficou sob o bloqueio. Remarque ou cancele:' : `${affected.length} agendamentos ficaram sob o bloqueio. Remarque ou cancele:`}</span>
              <AffectedList affected={affected} professionals={professionals} />
            </>
          ) : null}
        </div>
        <button type="button" onClick={onClose} aria-label="Fechar o aviso" className="flex size-8 shrink-0 items-center justify-center rounded-control hover:bg-surface/60">
          <Icon path="M6 6l12 12M18 6 6 18" />
        </button>
      </div>
    </Notice>
  );
}

/** The cards of the prototype: how many treatments in each status; a click highlights them on the grid. */
function StatusCards({ days, scope, filter, onFilter }: { days: AgendaDay[]; scope: string; filter: Filter; onFilter: (filter: Filter) => void }) {
  const items = treatments(days);
  const count = (key: Filter) => items.filter(FILTERS[key]).length;
  const cards: { key: Filter; label: string; sub: string; mark: string }[] = [
    { key: 'all', label: 'Todos os atendimentos', sub: scope, mark: '#0B6E7F' },
    { key: 'scheduled', label: 'A confirmar', sub: `Agendados ${scope}`, mark: '#7D8FA0' },
    { key: 'confirmed', label: 'Confirmados', sub: 'Paciente confirmou', mark: '#2F7CC0' },
    { key: 'attended', label: 'Atendidos', sub: 'Compareceram', mark: '#2E9455' },
    { key: 'lost', label: 'Faltas e cancelamentos', sub: 'Não ocupam horário', mark: '#D9731F' },
  ];

  return (
    <div role="group" aria-label="Destacar na agenda por situação" className="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3">
      {cards.map((card) => {
        const on = filter === card.key;
        const total = count(card.key);

        return (
          <button
            key={card.key}
            type="button"
            aria-pressed={on}
            aria-label={`${card.label}: ${total} · ${card.sub}`}
            onClick={() => onFilter(on && card.key !== 'all' ? 'all' : card.key)}
            className={`flex flex-col gap-1 rounded-card bg-surface px-4 py-3.5 text-left ${on ? 'border-2 border-primary shadow-[0_4px_16px_rgba(11,110,127,.14)]' : 'border border-[#E3EAEE] shadow-soft'}`}
          >
            <span className="flex items-center gap-2 text-[13px] font-semibold">
              <span aria-hidden="true" className="size-2 rounded-full" style={{ background: card.mark }} />
              {card.label}
            </span>
            <span className="text-2xl font-bold tracking-[-0.02em] tabular-nums">{total}</span>
            <span className="text-[12.5px] text-text-muted">{card.sub}</span>
          </button>
        );
      })}
    </div>
  );
}

/** "Em atendimento agora" or "Próximo" of today (D-066), with the shortcut to mark attended. */
function NextUp({ day, nowMinutes, canManage, onSelect }: { day: AgendaDay; nowMinutes: number; canManage: boolean; onSelect: (id: string) => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const attend = useMutation({
    mutationFn: async (item: AgendaAppointment) => {
      await api.PUT('/appointments/{appointment}/status', { params: { path: { appointment: item.id } }, body: { version: item.version, status: 'attended' } });
    },
    onSuccess: (_, item) => onSelect(item.id),
    onSettled: () => queryClient.invalidateQueries({ queryKey: AGENDA_KEY }),
  });
  const active = day.appointments.filter((item) => item.kind === 'treatment' && isActive(item.status));
  const current = active.find((item) => minutesOf(item.start) <= nowMinutes && nowMinutes < minutesOf(item.end));
  const next = active.filter((item) => minutesOf(item.start) > nowMinutes).sort((a, b) => minutesOf(a.start) - minutesOf(b.start))[0];

  let body;
  if (current) {
    body = (
      <>
        <div className="flex flex-[1_1_260px] flex-col gap-0.5">
          <span className="text-[15px] font-semibold text-primary-strong">
            Em atendimento agora: {current.patient_name}, {current.start}–{current.end}
          </span>
          <span className="text-[13px] text-text-muted">
            {STATUS_LABELS[current.status]}. Quando terminar, marque como atendido.{next ? ` Depois: ${next.patient_name} às ${next.start}.` : ''}
          </span>
        </div>
        {canManage ? (
          <Button busy={attend.isPending} onClick={() => attend.mutate(current)}>
            Marcar atendido
          </Button>
        ) : null}
      </>
    );
  } else if (next) {
    body = (
      <>
        <div className="flex flex-[1_1_260px] flex-col gap-0.5">
          <span className="text-[15px] font-semibold">
            Próximo: {next.patient_name} às {next.start}
          </span>
          <span className="text-[13px] text-text-muted">
            {STATUS_LABELS[next.status]} · {next.reminder_done ? 'lembrete feito' : 'lembrete ainda não feito'}
          </span>
        </div>
        <Button variant="secondary" onClick={() => onSelect(next.id)}>
          Ver detalhes
        </Button>
      </>
    );
  } else {
    body = (
      <div className="flex flex-[1_1_260px] flex-col gap-0.5">
        <span className="text-[15px] font-semibold">Nenhum outro atendimento hoje</span>
        <span className="text-[13px] text-text-muted">Os horários livres aparecem em branco na grade.</span>
      </div>
    );
  }

  return (
    <div role="status" className={`flex flex-wrap items-center gap-x-4 gap-y-3 rounded-[14px] border px-[18px] py-3.5 ${current ? 'border-[#BFDDE2] bg-primary-soft' : 'border-[#E3EAEE] bg-surface'}`}>
      {body}
      {attend.isError ? <ErrorBox title={errorText(attend.error)} /> : null}
    </div>
  );
}
