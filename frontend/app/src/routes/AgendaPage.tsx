import type { AgendaAppointment, AgendaDay, AgendaPreferences, Appointment, Professional } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  addDays,
  AGENDA_KEY,
  clinicNow,
  CONFIGURE,
  dayLabel,
  isActive,
  MANAGE,
  minutesOf,
  mondayOf,
  shortDate,
  SHORT_WEEKDAYS,
  STATUS_LABELS,
  startingProfessional,
  useAgendaDays,
  useAgendaPreferences,
  useNow,
  useSavePreferences,
  weekdayOf,
  weekLabel,
} from '../agenda';
import { freeSlotAt } from '../agendaTimes';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { useMyPermissions, useProfessionals } from '../patients';
import { AgendaEntryForm, RescheduleDialog, type EntryResult } from './AgendaEntryForm';
import { AgendaGrid, AgendaLegend, appointmentTitle, type GridColumn } from './AgendaGrid';
import { AppointmentPanel } from './AppointmentPanel';
import { errorText } from './PatientsPage';
import { Icon } from './brand';

type View = 'week' | 'day';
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

  return <AgendaScreen userId={me.data.user.id} timeZone={me.data.timeZone} professionals={professionals.data} saved={preferences.data} />;
}

function AgendaScreen({ userId, timeZone, professionals, saved }: { userId: string; timeZone: string; professionals: Professional[]; saved: AgendaPreferences }) {
  const now = clinicNow(timeZone, useNow());
  const [view, setView] = useState<View>(saved.view === 'day' ? 'day' : 'week');
  const [date, setDate] = useState(saved.date ?? now.date);
  const [professionalId, setProfessionalId] = useState(() => startingProfessional(professionals, saved.professional_id, userId));
  const [filter, setFilter] = useState<Filter>('all');
  const [selected, setSelected] = useState<string | null>(null);
  const save = useSavePreferences();
  const permissions = useMyPermissions();
  const canManage = (permissions.data ?? []).includes(MANAGE);
  const canConfigure = (permissions.data ?? []).includes(CONFIGURE);
  const [entry, setEntry] = useState<{ date: string; start: number | null } | null>(null);
  const [rescheduling, setRescheduling] = useState<Appointment | null>(null);
  const [result, setResult] = useState<EntryResult | null>(null);

  const from = view === 'week' ? mondayOf(date) : date;
  const to = view === 'week' ? addDays(from, 6) : date;
  const agenda = useAgendaDays(professionalId, from, to);
  const professional = professionals.find((item) => item.user_id === professionalId);

  const remember = (next: { view?: View; date?: string; professionalId?: string | null }) => {
    const state = { view: next.view ?? view, date: next.date ?? date, professionalId: next.professionalId === undefined ? professionalId : next.professionalId };
    if (next.view) setView(next.view);
    if (next.date) setDate(next.date);
    if (next.professionalId !== undefined) setProfessionalId(next.professionalId);
    setSelected(null);
    save.mutate({ view: state.view, date: state.date, professional_id: state.professionalId, side_by_side: saved.side_by_side });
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

  const today = agenda.data?.today ?? now.date;
  const shown = agenda.data === undefined ? [] : view === 'week' ? weekDays(agenda.data.days) : agenda.data.days;
  const columns: GridColumn[] = shown.map((day) => ({
    key: day.date,
    today: day.date === today,
    context: dayLabel(day.date),
    day,
    header: (
      <>
        <span className={`text-[11.5px] font-semibold uppercase tracking-[.05em] ${day.date === today ? 'text-primary-strong' : 'text-text-muted'}`}>
          {SHORT_WEEKDAYS[weekdayOf(day.date) - 1]}
          {day.date === today ? ' · hoje' : ''}
        </span>
        <span className={`flex h-7 min-w-8 items-center justify-center rounded-full px-1.5 text-base font-bold ${day.date === today ? 'bg-primary text-surface' : ''}`}>{day.date.slice(8, 10)}</span>
      </>
    ),
  }));
  const pickedDay = shown.find((day) => day.appointments.some((item) => item.id === selected));
  const picked = pickedDay?.appointments.find((item) => item.id === selected);

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Agenda</h1>
          <span className="text-sm text-text-muted">
            {professional.name} · {view === 'week' ? `semana de ${weekLabel(from)}` : dayLabel(date)}
          </span>
        </div>
        {canManage || canConfigure ? (
          <Button
            onClick={() => {
              setResult(null);
              setEntry({ date: view === 'day' ? date : from <= today && today <= to ? today : from, start: null });
            }}
          >
            <Icon path="M12 5v14M5 12h14" />
            Novo agendamento
          </Button>
        ) : null}
      </div>

      <Card className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5 px-4 py-3">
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
          {(['week', 'day'] as const).map((option) => (
            <button
              key={option}
              type="button"
              aria-pressed={view === option}
              onClick={() => remember({ view: option, date: option === 'day' && view === 'week' ? (from <= today && today <= to ? today : from) : date })}
              className={`h-9 px-4 text-sm font-medium ${option === 'day' ? 'border-l border-border-input' : ''} ${view === option ? 'bg-primary text-surface' : 'bg-surface text-text'}`}
            >
              {option === 'week' ? 'Semana' : 'Dia'}
            </button>
          ))}
        </div>
      </Card>

      {result ? <EntryNotice result={result} days={shown} onClose={() => setResult(null)} /> : null}
      {agenda.isError ? <ErrorBox title={errorText(agenda.error)} /> : null}
      {agenda.data === undefined && !agenda.isError ? (
        <p role="status" className="m-0 text-text-muted">
          Carregando a agenda…
        </p>
      ) : null}

      {agenda.data === undefined ? null : (
        <>
          <StatusCards days={shown} scope={view === 'week' ? 'na semana' : 'no dia'} filter={filter} onFilter={setFilter} />
          {shown.some((day) => day.date === today) ? (
            <NextUp day={shown.find((day) => day.date === today) as AgendaDay} nowMinutes={now.minutes} canManage={canManage} onSelect={setSelected} />
          ) : null}
          <div className="flex flex-wrap items-start gap-[18px]">
            <Card aria-label="Grade da agenda" className="min-w-0 flex-[999_1_560px] overflow-hidden">
              <AgendaGrid
                label={`Agenda de ${professional.name}`}
                columns={columns}
                nowMinutes={now.minutes}
                selectedId={selected}
                highlight={(item) => filter === 'all' || (item.kind === 'treatment' && FILTERS[filter](item))}
                onPick={(item) => setSelected(item.id)}
                onPickTime={
                  canManage
                    ? (column, minutes) => {
                        const start = freeSlotAt(column.day, minutes);
                        if (start === null) return;
                        setResult(null);
                        setEntry({ date: column.day.date, start });
                      }
                    : undefined
                }
              />
              <AgendaLegend />
            </Card>
            {picked ? (
              <AppointmentPanel
                key={picked.id}
                id={picked.id}
                title={appointmentTitle(picked)}
                professionalName={professional.name}
                timeZone={timeZone}
                today={today}
                nowMinutes={now.minutes}
                canManage={canManage}
                onClose={() => setSelected(null)}
                onReschedule={setRescheduling}
              />
            ) : null}
          </div>
        </>
      )}

      {entry ? (
        <AgendaEntryForm
          professionals={professionals}
          initial={{ professionalId: professional.user_id, ...entry }}
          canManage={canManage}
          canConfigure={canConfigure}
          onClose={() => setEntry(null)}
          onDone={(done) => {
            setEntry(null);
            setResult(done);
          }}
        />
      ) : null}
      {rescheduling && picked ? (
        <RescheduleDialog
          appointment={rescheduling}
          title={appointmentTitle(picked)}
          professionalName={professional.name}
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
function EntryNotice({ result, days, onClose }: { result: EntryResult; days: AgendaDay[]; onClose: () => void }) {
  const name = (id: string) => days.flatMap((day) => day.appointments).find((item) => item.id === id);
  const affected = result.affected ?? [];

  return (
    <Notice tone={affected.length > 0 ? 'neutral' : 'success'} live>
      <div className="flex items-start justify-between gap-3">
        <div className="flex flex-col gap-1.5">
          <strong className="font-semibold">{result.message}</strong>
          {affected.length > 0 ? (
            <>
              <span>{affected.length === 1 ? 'Um agendamento ficou sob o bloqueio. Remarque ou cancele:' : `${affected.length} agendamentos ficaram sob o bloqueio. Remarque ou cancele:`}</span>
              <ul className="m-0 list-disc pl-5">
                {affected.map((item) => {
                  const known = name(item.id);

                  return (
                    <li key={item.id}>
                      {shortDate(item.date)}, {item.start}–{item.end} · {known ? appointmentTitle(known) : item.kind === 'commitment' ? (item.description ?? 'Compromisso') : 'Atendimento'} ({STATUS_LABELS[item.status]})
                    </li>
                  );
                })}
              </ul>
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
