import { isApiError, type AffectedAppointment, type AgendaDay, type Appointment, type AppointmentSeriesInput, type PatientSummary, type Professional, type Reason, type RepeatEvery, type SeriesDate } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { addDays, AGENDA_KEY, dayLabel, longDate, minutesOf, SHORT_WEEKDAYS, shortDate, timeOf, useAgendaDays, weekdayOf } from '../agenda';
import { busyOf, dayIsOpen, endOptions, freeOf, intervalText, startOptions } from '../agendaTimes';
import { useApi } from '../api';
import { PATIENTS_KEY, useMyPermissions } from '../patients';
import { MIN_SEARCH } from './GlobalSearch';
import { QuickPatientForm } from './QuickPatientForm';
import { errorText, useDebounced } from './PatientsPage';

type Kind = 'treatment' | 'commitment' | 'block';

/** The patient chosen in the form: from the autocomplete, or already known (waitlist). */
export type ChosenPatient = Pick<PatientSummary, 'patient_id' | 'name'> & { birth_date?: string | null };

/** What the agenda shows after saving: a short message and, for a block, the appointments under it (RN-AGE-023). */
export interface EntryResult {
  message: string;
  affected?: AffectedAppointment[];
}

const KINDS: { kind: Kind; label: string; description: string; icon: string }[] = [
  { kind: 'treatment', label: 'Atendimento', description: 'Com paciente', icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM5 21c0-3.9 3.1-7 7-7s7 3.1 7 7' },
  { kind: 'commitment', label: 'Compromisso', description: 'Sem paciente, com descrição', icon: 'M4 5h16v16H4zM4 9h16M8 3v4M16 3v4' },
  { kind: 'block', label: 'Bloquear horário', description: 'Fecha o horário para agendar', icon: 'M5 11h14v10H5zM8 11V8a4 4 0 0 1 8 0v3' },
];

const EVERY: { value: RepeatEvery; label: string }[] = [
  { value: 'week', label: 'Toda semana' },
  { value: '2_weeks', label: 'A cada 2 semanas' },
  { value: '4_weeks', label: 'A cada 4 semanas' },
  { value: 'month', label: 'Todo mês, no mesmo dia' },
];

const TIMES = Array.from({ length: 11 }, (_, index) => index + 2);

/** "qui 10/12" */
const dayShort = (iso: string) => `${(SHORT_WEEKDAYS[weekdayOf(iso) - 1] ?? '').toLowerCase()} ${iso.slice(8, 10)}/${iso.slice(5, 7)}`;

/** Days from one date to another, both counted. */
const daysBetween = (from: string, to: string) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000) + 1;

const firstViolation = (error: unknown, field: string) => (isApiError(error) ? error.violationsOf(field)[0]?.message : undefined);

/** A refusal or warning with its day and times, and the professional when it is another agenda. */
function reasonText(reason: Reason, professionals: Professional[]): string {
  const where = reason.date ? ` ${shortDate(reason.date)}${reason.start ? `, ${reason.start}–${reason.end}` : ''}` : '';
  const other = reason.professional_id ? professionals.find((item) => item.user_id === reason.professional_id) : undefined;

  return `${reason.message}${where ? ` (${where.trim()}${other ? `, com ${other.name}` : ''})` : ''}`;
}

/** The problem of a refused save: its title and every reason or violation, so nothing is left unsaid. */
function SaveError({ error, professionals }: { error: unknown; professionals: Professional[] }) {
  if (!isApiError(error)) return <ErrorBox title={errorText(error)} />;

  return <ErrorBox title={errorText(error)} messages={error.reasons.map((reason) => reasonText(reason, professionals))} />;
}

/**
 * The warnings the user must confirm before saving (RN-AGE-014, RN-AGE-016,
 * T-164): a time already past and the patient booked on another agenda.
 */
function Warnings({ warnings, patientName, professionals }: { warnings: Reason[]; patientName: string | null; professionals: Professional[] }) {
  return (
    <>
      {warnings.map((warning) => {
        const other = professionals.find((item) => item.user_id === warning.professional_id);
        const [title, text] =
          warning.code === 'APPOINTMENT_IN_PAST'
            ? ['Este horário já passou', `${shortDate(warning.date ?? '')}, ${warning.start ?? ''} é antes de agora. Confira a data. Se for um registro retroativo, confirme.`]
            : [
                `${patientName ?? 'O paciente'} já tem atendimento nesse horário`,
                `Com ${other?.name ?? 'outro profissional'}, ${shortDate(warning.date ?? '')}, ${warning.start ?? ''}–${warning.end ?? ''}. Se for um atendimento conjunto, confirme.`,
              ];

        return (
          <div key={`${warning.code}${warning.appointment_id ?? ''}`} role="alert" className="flex flex-col gap-1 rounded-[14px] border border-[#F3CFAE] bg-[#FDEFE3] px-4 py-3.5 text-[#8F420A]">
            <strong className="text-[15px] font-semibold">{title}</strong>
            <span className="text-sm leading-normal">{text}</span>
          </div>
        );
      })}
    </>
  );
}

function Switch({ label, hint, checked, onChange }: { label: string; hint?: string; checked: boolean; onChange: (checked: boolean) => void }) {
  const id = useId();

  return (
    <div className="flex items-center gap-3">
      <button
        type="button"
        role="switch"
        aria-checked={checked}
        aria-labelledby={id}
        onClick={() => onChange(!checked)}
        className={`inline-flex h-[26px] w-11 shrink-0 rounded-full p-[3px] ${checked ? 'justify-end bg-primary' : 'justify-start bg-[#7D8FA0]'}`}
      >
        <span className="size-5 rounded-full bg-surface shadow-[0_1px_3px_rgba(0,0,0,.25)]" />
      </button>
      <span className="flex flex-col gap-px">
        <span id={id} className="text-[14.5px] font-semibold">
          {label}
        </span>
        {hint ? <span className="text-[12.5px] text-text-muted">{hint}</span> : null}
      </span>
    </div>
  );
}

const Box = ({ children }: { children: ReactNode }) => <div className="flex flex-col gap-3 rounded-xl border border-[#E3EAEE] bg-[#FAFCFD] px-4 py-3.5">{children}</div>;
const Help = ({ children }: { children: ReactNode }) => <span className="text-[12.5px] leading-[1.45] text-text-muted">{children}</span>;
const SELECT = 'h-11 w-full rounded-control border border-border-input bg-surface px-3 text-[15px] disabled:bg-background disabled:text-text-muted wide:h-10';

function Select({ label, value, onChange, children, disabled = false, className = '' }: { label: string; value: string; onChange: (value: string) => void; children: ReactNode; disabled?: boolean; className?: string }) {
  const id = useId();

  return (
    <div className={`flex flex-col gap-1 ${className}`}>
      <label htmlFor={id} className="text-[13px] font-medium">
        {label}
      </label>
      <select id={id} value={value} disabled={disabled} onChange={(event) => onChange(event.target.value)} className={SELECT}>
        {children}
      </select>
    </div>
  );
}

/** The day of the agenda beside the form: what is taken and what is free (prototype NovoAgendamento). */
function DayPanel({ date, professionalName, day, ignore }: { date: string; professionalName: string; day: AgendaDay | undefined; ignore: string | null }) {
  const id = useId();
  const closedBy = day?.holidays.find((holiday) => holiday.blocks_agenda);
  const sub =
    day === undefined
      ? 'Carregando o dia…'
      : closedBy
        ? `${professionalName} · agenda fechada: ${closedBy.name}`
        : !dayIsOpen(day) || day.hours === null
          ? `${professionalName} · sem atendimento neste dia`
          : `${professionalName} · expediente ${day.hours.start}–${day.hours.end}`;
  const busy = day === undefined ? [] : busyOf(day, ignore);
  const free = day === undefined ? [] : freeOf(day, ignore);

  return (
    <aside aria-labelledby={id} className="flex min-w-0 flex-[2_1_260px] flex-col gap-3.5 rounded-xl bg-[#F5F8FA] px-5 py-4">
      <div className="flex flex-col gap-0.5">
        <h3 id={id} className="m-0 text-base font-semibold">
          {dayLabel(date)}
        </h3>
        <span className="text-[12.5px] text-text-muted">{sub}</span>
      </div>
      {day?.holidays
        .filter((holiday) => !holiday.blocks_agenda)
        .map((holiday) => (
          <Tag key={holiday.name} tone="warning">
            Feriado: {holiday.name}
          </Tag>
        ))}
      <div className="flex flex-col gap-2">
        <span className="text-xs font-semibold uppercase tracking-[.05em] text-text-muted">Ocupado</span>
        {busy.length === 0 ? <span className="text-[13px] text-text-muted">Nada marcado.</span> : null}
        <ul aria-label="Ocupado" className="m-0 flex list-none flex-col gap-2 p-0">
          {busy.map((item) => (
            <li key={`${item.start}-${item.text}`} className="flex items-center gap-2.5 rounded-xl border border-[#E3EAEE] bg-surface px-3 py-2.5 text-[13px]">
              <span className="w-[88px] shrink-0 font-semibold">{intervalText(item)}</span>
              <span className="min-w-0 flex-1 text-text-muted">{item.text}</span>
            </li>
          ))}
        </ul>
      </div>
      <div className="flex flex-col gap-2">
        <span className="text-xs font-semibold uppercase tracking-[.05em] text-text-muted">Livre</span>
        {day !== undefined && free.length === 0 ? <span className="text-[13px] text-text-muted">Nenhum horário livre.</span> : null}
        <ul aria-label="Livre" className="m-0 flex list-none flex-wrap gap-1.5 p-0">
          {free.map((item) => (
            <li key={item.start} className="inline-flex h-7 items-center rounded-full bg-success-soft px-2.5 text-[12.5px] font-semibold text-success-strong">
              {intervalText(item)}
            </li>
          ))}
        </ul>
      </div>
      <Help>Horários ocupados ou bloqueados não aparecem na lista de início e fim.</Help>
    </aside>
  );
}

/** Date, start and end on the slots of the day; the times follow the day as it changes. */
function When({
  professionals,
  professionalId,
  onProfessional,
  date,
  onDate,
  starts,
  ends,
  start,
  end,
  onStart,
  onEnd,
  error,
  loading,
  wholeDay = false,
}: {
  professionals: Professional[] | null;
  professionalId: string;
  onProfessional: (id: string) => void;
  date: string;
  onDate: (date: string) => void;
  starts: number[];
  ends: number[];
  start: number | null;
  end: number | null;
  onStart: (minutes: number) => void;
  onEnd: (minutes: number) => void;
  error: unknown;
  /** The day is still loading: no time to offer yet, but not "no free time". */
  loading: boolean;
  /** A whole-day block has no start nor end (RN-AGE-022). */
  wholeDay?: boolean;
}) {
  const noTime = starts.length === 0;
  const empty = loading ? 'Carregando…' : 'Sem horário livre';

  return (
    <div className="flex flex-col gap-2.5">
      <h3 className="m-0 text-[15px] font-semibold">Quando</h3>
      <div className="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-3">
        {professionals === null ? null : (
          <Select label="Profissional" value={professionalId} onChange={onProfessional} className="col-span-2">
            {professionals.map((item) => (
              <option key={item.user_id} value={item.user_id}>
                {item.name}
              </option>
            ))}
          </Select>
        )}
        <Field label="Data" type="date" value={date} required onChange={(event) => event.target.value && onDate(event.target.value)} error={firstViolation(error, 'date') ?? firstViolation(error, 'from')} />
        {wholeDay ? null : (
          <>
        <Select label="Início" value={start === null ? '' : String(start)} disabled={noTime} onChange={(value) => onStart(Number(value))}>
          {noTime ? <option value="">{empty}</option> : starts.map((minutes) => <option key={minutes} value={minutes}>{timeOf(minutes)}</option>)}
        </Select>
        <Select label="Fim" value={end === null ? '' : String(end)} disabled={noTime} onChange={(value) => onEnd(Number(value))}>
          {noTime ? <option value="">—</option> : ends.map((minutes) => <option key={minutes} value={minutes}>{timeOf(minutes)}</option>)}
        </Select>
          </>
        )}
      </div>
    </div>
  );
}

/**
 * The patient of a treatment (RN-PAC-021 autocomplete): at least 3 characters, at most 10 patients. Locked when it comes from a waitlist request.
 * With patients.manage, a name typed can be registered on the spot in a short form (prototype CadastroRapido, RN-PAC-002); the rest of the record is filled later (T-194).
 */
export function PatientPicker({
  patient,
  onPatient,
  error,
  locked = false,
}: {
  patient: ChosenPatient | null;
  onPatient: (patient: ChosenPatient | null) => void;
  error: string | undefined;
  locked?: boolean;
}) {
  const api = useApi();
  const inputId = useId();
  const listId = useId();
  const permissions = useMyPermissions();
  const [typed, setTyped] = useState('');
  const [quickName, setQuickName] = useState<string | null>(null);
  const [registered, setRegistered] = useState(false);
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
  const choose = (chosen: ChosenPatient, created: boolean) => {
    setQuickName(null);
    setRegistered(created);
    onPatient(chosen);
  };

  if (patient !== null) {
    return (
      <div className="flex flex-col gap-2.5">
        <h3 className="m-0 text-[15px] font-semibold">Paciente</h3>
        <div className="flex items-center gap-2.5 rounded-xl border border-primary bg-primary-soft px-3 py-2.5 text-sm">
          <span className="flex min-w-0 flex-1 flex-col">
            <span className="font-semibold">{patient.name}</span>
            {patient.birth_date ? <span className="text-[12.5px] text-text-muted">nasc. {shortDate(patient.birth_date)}</span> : null}
          </span>
          {locked ? null : (
            <Button
              variant="secondary"
              onClick={() => {
                setRegistered(false);
                onPatient(null);
              }}
            >
              Trocar paciente
            </Button>
          )}
        </div>
        {registered ? (
          <span role="status" className="text-[13.5px] text-success-strong">
            Paciente cadastrado. O resto da ficha pode ser completado depois.
          </span>
        ) : null}
        {error ? <span className="text-[13px] font-medium text-danger">{error}</span> : null}
      </div>
    );
  }

  if (quickName !== null) {
    return <QuickPatientForm initialName={quickName} onCreated={(created) => choose(created, true)} onUse={(existing) => choose(existing, false)} onBack={() => setQuickName(null)} />;
  }

  const results = term.length >= MIN_SEARCH && term === typed.trim() ? (found.data ?? []) : [];
  const selected = Math.min(active, Math.max(results.length - 1, 0));
  const optionId = (index: number) => `${listId}-${index}`;
  const newName = typed.trim().replace(/\s+/g, ' ');
  const canRegister = (permissions.data ?? []).includes('patients.manage') && found.isSuccess && term === typed.trim() && newName.length >= MIN_SEARCH && /\p{L}/u.test(newName);

  return (
    <div className="flex flex-col gap-2.5">
      <h3 className="m-0 text-[15px] font-semibold">
        <label htmlFor={inputId}>Paciente</label>
      </h3>
      <input
        id={inputId}
        type="search"
        autoComplete="off"
        role="combobox"
        aria-expanded={results.length > 0}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={results.length > 0 ? optionId(selected) : undefined}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${inputId}-error` : `${inputId}-hint`}
        placeholder="Nome, CPF ou celular"
        value={typed}
        onChange={(event) => {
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
          } else if (event.key === 'Enter' && results[selected]) {
            event.preventDefault();
            onPatient(results[selected]);
          }
        }}
        className={`h-11 w-full rounded-[10px] border bg-surface px-3 text-[15px] wide:h-10 ${error ? 'border-danger' : 'border-border-input'}`}
      />
      {error ? (
        <span id={`${inputId}-error`} className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : (
        <span id={`${inputId}-hint`} className="text-xs text-text-muted">
          {typed.trim().length < MIN_SEARCH ? 'Digite pelo menos 3 caracteres.' : found.isError ? errorText(found.error) : found.isSuccess && term === typed.trim() && results.length === 0 ? 'Nenhum paciente encontrado.' : ' '}
        </span>
      )}
      {results.length > 0 ? (
        <ul id={listId} role="listbox" aria-label="Pacientes encontrados" className="m-0 flex list-none flex-col overflow-hidden rounded-xl border border-[#E3EAEE] p-0">
          {results.map((item, index) => (
            <li
              key={item.patient_id}
              id={optionId(index)}
              role="option"
              aria-selected={index === selected}
              onMouseEnter={() => setActive(index)}
              onClick={() => onPatient(item)}
              className={`flex cursor-pointer flex-col px-3 py-2.5 text-sm ${index > 0 ? 'border-t border-[#EEF2F5]' : ''} ${index === selected ? 'bg-primary-soft' : ''}`}
            >
              <span className="font-semibold">{item.name}</span>
              {item.birth_date ? <span className="text-[12.5px] text-text-muted">nasc. {shortDate(item.birth_date)}</span> : null}
            </li>
          ))}
        </ul>
      ) : null}
      {canRegister ? (
        <div className="flex flex-col gap-1.5">
          <Button variant="secondary" onClick={() => setQuickName(newName)}>
            Cadastrar “{newName}” como novo paciente
          </Button>
          <span className="text-xs text-text-muted">Cadastro rápido, sem sair do agendamento.</span>
        </div>
      ) : null}
    </div>
  );
}

/** One date of the preview: why it goes in or stays out (T-177). */
function previewNote(item: SeriesDate): string {
  return [...item.reasons, ...item.warnings].map((reason) => reason.message).concat(item.holidays.map((holiday) => `Feriado: ${holiday.name}`)).join(' ');
}

function previewDate(item: SeriesDate): string {
  return item.date === null ? `${item.month.slice(5, 7)}/${item.month.slice(0, 4)}` : `${SHORT_WEEKDAYS[weekdayOf(item.date) - 1]} ${shortDate(item.date)}`;
}

/**
 * New entry on the agenda (prototype NovoAgendamento): a treatment with a
 * patient, a commitment with a description or a block (RN-AGE-010, 011, 022).
 * A treatment may repeat with a preview of the dates (RN-AGE-017); a
 * commitment repeats every day up to a date, all or nothing (RN-AGE-012); a
 * block may take several days. Treatments and commitments ask schedule.manage;
 * blocks ask schedule.configure (RN-AGE-048).
 */
export function AgendaEntryForm({
  professionals,
  initial,
  canManage,
  canConfigure,
  onClose,
  onDone,
}: {
  professionals: Professional[];
  /** A waitlist request books only a treatment of its patient, without repetition, and leaves the list as fitted (T-185). */
  initial: { professionalId: string; date: string; start: number | null; end?: number | null; patient?: ChosenPatient | null; waitlistRequestId?: string | null };
  canManage: boolean;
  canConfigure: boolean;
  onClose: () => void;
  onDone: (result: EntryResult) => void;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const fromWaitlist = (initial.waitlistRequestId ?? null) !== null;
  const kinds = KINDS.filter((item) => (fromWaitlist ? item.kind === 'treatment' : item.kind === 'block' ? canConfigure : canManage));
  const [kind, setKindState] = useState<Kind>(kinds[0]?.kind ?? 'treatment');
  const [professionalId, setProfessionalId] = useState(initial.professionalId);
  const [date, setDate] = useState(initial.date);
  const [start, setStart] = useState<number | null>(initial.start);
  const [end, setEnd] = useState<number | null>(initial.end ?? null);
  const [patient, setPatient] = useState<ChosenPatient | null>(initial.patient ?? null);
  const [description, setDescription] = useState('');
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [repeat, setRepeat] = useState(false);
  const [every, setEvery] = useState<RepeatEvery>('week');
  const [times, setTimes] = useState(4);
  const [unchecked, setUnchecked] = useState<string[]>([]);
  const [daily, setDaily] = useState(false);
  const [wholeDay, setWholeDay] = useState(false);
  const [until, setUntil] = useState(addDays(initial.date, 1));
  const [pending, setPending] = useState<Reason[]>([]);

  const professional = professionals.find((item) => item.user_id === professionalId) ?? professionals[0];
  const agenda = useAgendaDays(professionalId, date, date);
  const day = agenda.data?.days.find((item) => item.date === date);
  const onlyFree = kind !== 'block';
  const starts = day === undefined ? [] : startOptions(day, onlyFree);
  const chosenStart = start !== null && starts.includes(start) ? start : (starts[0] ?? null);
  const ends = day === undefined || chosenStart === null ? [] : endOptions(day, chosenStart, onlyFree);
  const chosenEnd = end !== null && ends.includes(end) ? end : (ends[0] ?? null);
  const time = chosenStart === null || chosenEnd === null ? null : { date, start: timeOf(chosenStart), end: timeOf(chosenEnd) };
  const blockWholeDay = kind === 'block' && wholeDay;

  /** Any change asks the warnings again: a confirmation is for what the user saw (T-164). */
  const touch = <T,>(set: (value: T) => void) => (value: T) => {
    set(value);
    setPending([]);
  };
  const setKind = (next: Kind) => {
    setKindState(next);
    setPending([]);
    save.reset();
  };

  const seriesBody = (): AppointmentSeriesInput | null =>
    time === null || patient === null ? null : { kind: 'treatment', ...time, patient_id: patient.patient_id, note: note.trim() || null, repeat: { every, times } };
  const previewBody = kind === 'treatment' && repeat ? seriesBody() : null;
  const preview = useQuery({
    queryKey: [...AGENDA_KEY, 'series-preview', professionalId, previewBody],
    enabled: previewBody !== null,
    queryFn: async () => {
      const { data } = await api.POST('/agendas/{professional}/appointment-series/preview', { params: { path: { professional: professionalId } }, body: previewBody as AppointmentSeriesInput });
      if (data === undefined) throw new Error('Resposta vazia da prévia.');

      return data.data;
    },
  });
  const freeDates = (preview.data?.dates ?? []).filter((item) => item.status === 'free' && item.date !== null).map((item) => item.date as string);
  const toBook = freeDates.filter((value) => !unchecked.includes(value)).length;

  const save = useMutation({
    mutationFn: async (): Promise<EntryResult> => {
      const path = { params: { path: { professional: professionalId } } };
      const confirmations = pending.map((warning) => warning.code);

      if (kind === 'block') {
        const { data } = await api.POST('/agendas/{professional}/blocks', {
          ...path,
          body: { from: date, to: daily ? until : null, start: blockWholeDay ? null : (time?.start ?? null), end: blockWholeDay ? null : (time?.end ?? null), reason: reason.trim() || null },
        });
        if (data === undefined) throw new Error('Resposta vazia do bloqueio.');

        return { message: blockWholeDay ? (daily ? 'Dias bloqueados.' : 'Dia bloqueado.') : 'Horário bloqueado.', affected: data.affected };
      }

      const base = { ...(time ?? { date, start: '', end: '' }), note: kind === 'treatment' ? note.trim() || null : null, confirmations };

      if (kind === 'commitment') {
        const body = { ...base, kind, description: description.trim() || null };
        if (daily) {
          const { data } = await api.POST('/agendas/{professional}/appointment-series', { ...path, body: { ...body, repeat: { until } } });
          if (data === undefined) throw new Error('Resposta vazia do compromisso.');

          return { message: `${data.data.length} compromissos criados.` };
        }
        await api.POST('/agendas/{professional}/appointments', { ...path, body });

        return { message: 'Compromisso criado.' };
      }

      const body = { ...base, kind, patient_id: patient?.patient_id ?? null };
      if (fromWaitlist) {
        await api.POST('/agendas/{professional}/appointments', { ...path, body: { ...body, waitlist_request_id: initial.waitlistRequestId ?? null } });

        return { message: `${patient?.name ?? 'Paciente'}: atendimento agendado. O pedido saiu da lista de espera como Encaixado.` };
      }
      if (repeat) {
        const { data } = await api.POST('/agendas/{professional}/appointment-series', { ...path, body: { ...body, repeat: { every, times, except: unchecked } } });
        if (data === undefined) throw new Error('Resposta vazia da repetição.');

        return { message: data.data.length === 1 ? '1 atendimento agendado.' : `${data.data.length} atendimentos agendados.` };
      }
      await api.POST('/agendas/{professional}/appointments', { ...path, body });

      return { message: 'Atendimento agendado.' };
    },
    onSuccess: async (result) => {
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
      onDone(result);
    },
    onError: (error) => {
      if (isApiError(error) && error.code === 'CONFIRMATION_REQUIRED') setPending(error.reasons.filter((item) => item.code === 'APPOINTMENT_IN_PAST' || item.code === 'PATIENT_DOUBLE_BOOKED'));
    },
  });
  const refused = save.isError && !(isApiError(save.error) && save.error.code === 'CONFIRMATION_REQUIRED');

  const timeText = blockWholeDay ? 'dia inteiro' : time === null ? 'sem horário' : `${time.start}–${time.end}`;
  const summary =
    kind === 'treatment'
      ? `${patient?.name ?? 'Escolha o paciente'} · ${dayShort(date)} · ${timeText}${repeat ? ` · repete ${times} vezes` : ''}`
      : kind === 'commitment'
        ? `${description.trim() || 'Compromisso'} · ${daily ? `${date.slice(8, 10)}/${date.slice(5, 7)} a ${until.slice(8, 10)}/${until.slice(5, 7)}` : dayShort(date)} · ${timeText}`
        : `Bloqueio${reason.trim() ? `: ${reason.trim()}` : ''} · ${daily ? `${date.slice(8, 10)}/${date.slice(5, 7)} a ${until.slice(8, 10)}/${until.slice(5, 7)}` : dayShort(date)} · ${timeText}`;
  const saveLabel = pending.some((item) => item.code === 'APPOINTMENT_IN_PAST')
    ? 'Registrar mesmo assim'
    : pending.length > 0
      ? 'Agendar mesmo assim'
      : kind === 'treatment'
        ? repeat && preview.data
          ? toBook === 1
            ? 'Agendar 1 data'
            : `Agendar ${toBook} datas`
          : 'Agendar'
        : kind === 'commitment'
          ? 'Criar compromisso'
          : 'Bloquear horário';
  const blocked = (time === null && !blockWholeDay) || (kind === 'treatment' && repeat && (preview.data === undefined || toBook === 0));

  return (
    <Modal
      wide
      title={fromWaitlist ? 'Agendar da lista de espera' : 'Novo registro na agenda'}
      subtitle={`${professional?.name ?? ''} · ${longDate(date).replace(/^./, (letter) => letter.toLowerCase())}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={save.isPending} disabled={blocked} onClick={() => save.mutate()}>
            {saveLabel}
          </Button>
        </>
      }
    >
      <div className="flex flex-wrap gap-5">
        <div className="flex min-w-0 flex-[3_1_420px] flex-col gap-5">
          {kinds.length > 1 ? (
            <div role="radiogroup" aria-label="Tipo de registro" className="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-2.5">
              {kinds.map((item) => (
                <button
                  key={item.kind}
                  type="button"
                  role="radio"
                  aria-checked={kind === item.kind}
                  onClick={() => setKind(item.kind)}
                  className={`flex items-start gap-2.5 rounded-[14px] px-3.5 py-3 text-left ${kind === item.kind ? 'border-2 border-primary bg-[#F2F8F9]' : 'border border-[#E3EAEE] bg-surface'}`}
                >
                  <span aria-hidden="true" className={`flex size-[34px] shrink-0 items-center justify-center rounded-[10px] ${kind === item.kind ? 'bg-primary text-surface' : 'bg-primary-soft text-primary-strong'}`}>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                      <path d={item.icon} />
                    </svg>
                  </span>
                  <span className="flex flex-col gap-0.5">
                    <span className="text-[14.5px] font-semibold text-text">{item.label}</span>
                    <span className="text-[12.5px] leading-[1.35] text-text-muted">{item.description}</span>
                  </span>
                </button>
              ))}
            </div>
          ) : null}

          <Warnings warnings={pending} patientName={patient?.name ?? null} professionals={professionals} />
          {refused ? <SaveError error={save.error} professionals={professionals} /> : null}

          {kind === 'treatment' ? <PatientPicker patient={patient} onPatient={touch(setPatient)} locked={fromWaitlist} error={firstViolation(save.error, 'patient_id') ?? firstViolation(save.error, 'waitlist_request_id')} /> : null}
          {kind === 'commitment' ? (
            <Field label="Descrição" value={description} maxLength={300} onChange={(event) => setDescription(event.target.value)} hint="Aparece na grade no lugar do nome do paciente. Até 300 caracteres." error={firstViolation(save.error, 'description')} />
          ) : null}
          {kind === 'block' ? <Field label="Motivo (opcional)" value={reason} maxLength={300} onChange={(event) => setReason(event.target.value)} error={firstViolation(save.error, 'reason')} /> : null}

          <When
            professionals={professionals}
            professionalId={professionalId}
            onProfessional={touch(setProfessionalId)}
            date={date}
            onDate={touch((value: string) => {
              setDate(value);
              if (until <= value) setUntil(addDays(value, 1));
            })}
            starts={starts}
            ends={ends}
            start={chosenStart}
            end={chosenEnd}
            onStart={touch(setStart)}
            onEnd={touch(setEnd)}
            error={save.error}
            loading={day === undefined}
            wholeDay={blockWholeDay}
          />

          {kind === 'commitment' ? (
            <Box>
              <Switch label="Repetir todos os dias, no mesmo horário" checked={daily} onChange={setDaily} />
              {daily ? (
                <div className="flex flex-wrap items-end gap-2.5">
                  <Field label="Até" type="date" value={until} min={addDays(date, 1)} onChange={(event) => event.target.value && setUntil(event.target.value)} error={firstViolation(save.error, 'repeat') ?? firstViolation(save.error, 'repeat.until')} />
                  <Tag tone="primary">{daysBetween(date, until)} dias</Tag>
                </div>
              ) : null}
              <Help>Tudo ou nada: se algum dia tiver conflito, nenhum compromisso é criado e mostramos quais dias conflitam.</Help>
            </Box>
          ) : null}

          {kind === 'block' ? (
            <Box>
              <Switch label="Dia inteiro" hint="Fecha o expediente todo, sem escolher início e fim." checked={wholeDay} onChange={setWholeDay} />
              <Switch label="Bloquear vários dias seguidos" checked={daily} onChange={setDaily} />
              {daily ? <Field label="Até" type="date" value={until} min={addDays(date, 1)} onChange={(event) => event.target.value && setUntil(event.target.value)} error={firstViolation(save.error, 'to')} /> : null}
              <Help>Se já houver agendamentos nesse horário, o bloqueio é criado e mostramos a lista para remarcar.</Help>
            </Box>
          ) : null}

          {kind === 'treatment' && fromWaitlist ? <Help>Ao agendar, o pedido sai da lista de espera como Encaixado. Ninguém é avisado automaticamente: combine com o paciente antes.</Help> : null}
          {kind === 'treatment' && !fromWaitlist ? (
            <Box>
              <Switch label="Repetir este atendimento" hint="Toda semana, a cada 2 ou 4 semanas, ou todo mês. Até 12 vezes." checked={repeat} onChange={touch(setRepeat)} />
              {repeat ? (
                <div className="flex flex-col gap-3">
                  <div className="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-3">
                    <Select label="Frequência" value={every} onChange={(value) => touch(setEvery)(value as RepeatEvery)}>
                      {EVERY.map((item) => (
                        <option key={item.value} value={item.value}>
                          {item.label}
                        </option>
                      ))}
                    </Select>
                    <Select label="Quantas vezes, contando esta" value={String(times)} onChange={(value) => touch(setTimes)(Number(value))}>
                      {TIMES.map((value) => (
                        <option key={value} value={value}>
                          {value}
                        </option>
                      ))}
                    </Select>
                  </div>
                  {previewBody === null ? <Help>Escolha o paciente e o horário para ver as datas.</Help> : null}
                  {preview.isError ? <ErrorBox title={errorText(preview.error)} /> : null}
                  {previewBody !== null && preview.isPending ? (
                    <p role="status" className="m-0 text-sm text-text-muted">
                      Calculando as datas…
                    </p>
                  ) : null}
                  {preview.data ? (
                    <>
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm font-semibold">Prévia das datas</span>
                        <Tag tone="primary">
                          {toBook} de {preview.data.dates.length} serão agendadas
                        </Tag>
                      </div>
                      <ul aria-label="Datas da repetição" className="m-0 flex list-none flex-col overflow-hidden rounded-xl border border-[#E3EAEE] bg-surface p-0">
                        {preview.data.dates.map((item, index) => {
                          const free = item.status === 'free' && item.date !== null;
                          const on = free && !unchecked.includes(item.date as string);

                          return (
                            <li key={item.position} className={index > 0 ? 'border-t border-[#EEF2F5]' : ''}>
                              <label className="flex min-h-11 items-center gap-3 px-3 py-1.5 text-sm">
                                <input
                                  type="checkbox"
                                  checked={on}
                                  disabled={!free}
                                  onChange={() => {
                                    const value = item.date as string;
                                    setUnchecked(on ? [...unchecked, value] : unchecked.filter((other) => other !== value));
                                    setPending([]);
                                  }}
                                  className="size-[18px] accent-primary"
                                />
                                <b className="w-[130px] shrink-0 font-semibold">{previewDate(item)}</b>
                                <span className="min-w-0 flex-1 text-[13px] text-text-muted">{previewNote(item)}</span>
                                <Tag tone={on ? 'success' : free ? 'neutral' : 'danger'}>{on ? 'Livre' : free ? 'Desmarcada' : 'Pulada'}</Tag>
                              </label>
                            </li>
                          );
                        })}
                      </ul>
                      <Help>Data com conflito, bloqueio ou fora do expediente é pulada; feriado só avisa. Cada data vira um agendamento independente.</Help>
                    </>
                  ) : null}
                </div>
              ) : null}
            </Box>
          ) : null}

          {kind === 'treatment' ? (
            <NoteField value={note} onChange={setNote} error={firstViolation(save.error, 'note')} />
          ) : null}
        </div>
        <DayPanel date={date} professionalName={professional?.name ?? ''} day={day} ignore={null} />
      </div>
      <p className="m-0 mt-4 text-sm text-text-muted">{summary}</p>
    </Modal>
  );
}

export function NoteField({ value, onChange, error }: { value: string; onChange: (value: string) => void; error: string | undefined }) {
  const id = useId();

  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-[15px] font-semibold">
        Observação <span className="font-normal text-text-muted">(opcional)</span>
      </label>
      <textarea id={id} rows={2} maxLength={300} value={value} onChange={(event) => onChange(event.target.value)} aria-invalid={error ? true : undefined} className="resize-y rounded-control border border-border-input px-3 py-2.5 text-sm" />
      {error ? <span className="text-[13px] font-medium text-danger">{error}</span> : null}
    </div>
  );
}

/**
 * Reschedule on the same agenda (RN-AGE-013, T-170): another day or time,
 * through the same checks as a new appointment, with the version seen.
 */
export function RescheduleDialog({
  appointment,
  title,
  professionalName,
  professionals,
  onClose,
  onDone,
}: {
  appointment: Appointment;
  title: string;
  professionalName: string;
  professionals: Professional[];
  onClose: () => void;
  onDone: (result: EntryResult) => void;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [date, setDate] = useState(appointment.date);
  const [start, setStart] = useState<number | null>(minutesOf(appointment.start));
  const [end, setEnd] = useState<number | null>(minutesOf(appointment.end));
  const [pending, setPending] = useState<Reason[]>([]);
  const agenda = useAgendaDays(appointment.professional_id, date, date);
  const day = agenda.data?.days.find((item) => item.date === date);
  const starts = day === undefined ? [] : startOptions(day, true, appointment.id);
  const chosenStart = start !== null && starts.includes(start) ? start : (starts[0] ?? null);
  const ends = day === undefined || chosenStart === null ? [] : endOptions(day, chosenStart, true, appointment.id);
  const chosenEnd = end !== null && ends.includes(end) ? end : (ends[0] ?? null);
  const unchanged = date === appointment.date && chosenStart === minutesOf(appointment.start) && chosenEnd === minutesOf(appointment.end);
  const touch = <T,>(set: (value: T) => void) => (value: T) => {
    set(value);
    setPending([]);
  };

  const save = useMutation({
    mutationFn: async () => {
      await api.PUT('/appointments/{appointment}/time', {
        params: { path: { appointment: appointment.id } },
        body: { version: appointment.version, date, start: timeOf(chosenStart ?? 0), end: timeOf(chosenEnd ?? 0), confirmations: pending.map((warning) => warning.code) },
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
      onDone({ message: `Remarcado para ${shortDate(date)}, ${timeOf(chosenStart ?? 0)}–${timeOf(chosenEnd ?? 0)}.` });
    },
    onError: (error) => {
      if (isApiError(error) && error.code === 'CONFIRMATION_REQUIRED') setPending(error.reasons.filter((item) => item.code === 'APPOINTMENT_IN_PAST' || item.code === 'PATIENT_DOUBLE_BOOKED'));
    },
  });
  const refused = save.isError && !(isApiError(save.error) && save.error.code === 'CONFIRMATION_REQUIRED');

  return (
    <Modal
      wide
      title={`Remarcar ${title}`}
      subtitle={`${professionalName} · hoje marcado para ${shortDate(appointment.date)}, ${appointment.start}–${appointment.end}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={save.isPending} disabled={chosenStart === null || chosenEnd === null || unchanged} onClick={() => save.mutate()}>
            {pending.some((item) => item.code === 'APPOINTMENT_IN_PAST') ? 'Registrar mesmo assim' : pending.length > 0 ? 'Remarcar mesmo assim' : 'Remarcar'}
          </Button>
        </>
      }
    >
      <div className="flex flex-wrap gap-5">
        <div className="flex min-w-0 flex-[3_1_420px] flex-col gap-5">
          <Warnings warnings={pending} patientName={title} professionals={professionals} />
          {refused ? <SaveError error={save.error} professionals={professionals} /> : null}
          <When
            professionals={null}
            professionalId={appointment.professional_id}
            onProfessional={() => undefined}
            date={date}
            onDate={touch(setDate)}
            starts={starts}
            ends={ends}
            start={chosenStart}
            end={chosenEnd}
            onStart={touch(setStart)}
            onEnd={touch(setEnd)}
            error={save.error}
            loading={day === undefined}
          />
          <Help>A remarcação fica na mesma agenda. Para outro profissional, agende com ele e cancele este.</Help>
        </div>
        <DayPanel date={date} professionalName={professionalName} day={day} ignore={appointment.id} />
      </div>
    </Modal>
  );
}
