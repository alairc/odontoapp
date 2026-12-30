import type { AgendaDays, AgendaPreferences, AgendasSideBySide, Appointment, AppointmentStatus, Professional, WaitlistRequest, WaitlistShift } from '@odontoapp/api-client';
import type { AppointmentStatusTone } from '@odontoapp/ui';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useApi } from './api';

/** Paths of the agenda screens (PRD-003). */
export const AGENDA_PATH = '/agenda' as const;

/** Every answer of the agenda starts with this key, so one change refreshes them all. */
export const AGENDA_KEY = ['agenda'] as const;
export const agendaDaysKey = (professionalId: string, from: string, to: string) => ['agenda', 'days', professionalId, from, to] as const;
export const appointmentKey = (id: string) => ['agenda', 'appointment', id] as const;
export const PREFERENCES_KEY = ['agenda-preferences'] as const;
export const WAITLIST_KEY = ['agenda', 'waitlist'] as const;

/** At most 10 professionals side by side (RN-AGE-046, ViewAgendasSideBySide::MAX_PROFESSIONALS). */
export const MAX_SIDE_BY_SIDE = 10;

export const MANAGE = 'schedule.manage';
export const CONFIGURE = 'schedule.configure';

/* Calendar days as ISO text (yyyy-mm-dd), computed in UTC so the browser's zone never moves them. */

const toDate = (iso: string) => new Date(`${iso}T00:00:00Z`);
const toIso = (date: Date) => date.toISOString().slice(0, 10);

export function addDays(iso: string, days: number): string {
  const date = toDate(iso);
  date.setUTCDate(date.getUTCDate() + days);

  return toIso(date);
}

/** ISO weekday: 1 is Monday, 7 is Sunday. */
export function weekdayOf(iso: string): number {
  return toDate(iso).getUTCDay() || 7;
}

/** The Monday of the week of the day (RN-AGE-041: the week starts on Monday). */
export function mondayOf(iso: string): string {
  return addDays(iso, 1 - weekdayOf(iso));
}

/** Minutes since midnight of "HH:MM". */
export function minutesOf(time: string): number {
  const [hours, minutes] = time.split(':').map(Number) as [number, number];

  return hours * 60 + minutes;
}

/** "HH:MM" of minutes since midnight. */
export function timeOf(minutes: number): string {
  return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

/** The clinic's day and minute now (RN-GER-002): the agenda follows the clinic's zone, not the browser's. */
export function clinicNow(timeZone: string, instant: Date): { date: string; minutes: number } {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
      .formatToParts(instant)
      .map((part) => [part.type, part.value]),
  );

  return { date: `${parts.year}-${parts.month}-${parts.day}`, minutes: Number(parts.hour) * 60 + Number(parts.minute) };
}

/** The current instant, refreshed every minute: moves the line of "now" and the notice of the next patient. */
export function useNow(): Date {
  const [now, setNow] = useState(() => new Date());

  useEffect(() => {
    const timer = setInterval(() => setNow(new Date()), 60_000);

    return () => clearInterval(timer);
  }, []);

  return now;
}

const WEEKDAYS = ['Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado', 'Domingo'] as const;
export const SHORT_WEEKDAYS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as const;
const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'] as const;

/** "Seg", "Seg, Qua" of ISO weekdays. */
export const weekdaysText = (weekdays: number[]) => weekdays.map((day) => SHORT_WEEKDAYS[day - 1]).join(', ');

export const SHIFT_LABELS: Record<WaitlistShift, string> = { any: 'Qualquer horário', morning: 'Manhã', afternoon: 'Tarde' };

const [y, m, d] = [(iso: string) => iso.slice(0, 4), (iso: string) => iso.slice(5, 7), (iso: string) => iso.slice(8, 10)];

/** "09/12/2026" (RN-GER-003). */
export function shortDate(iso: string): string {
  return `${d(iso)}/${m(iso)}/${y(iso)}`;
}

/** "Quarta-feira, 09/12/2026" */
export function longDate(iso: string): string {
  return `${WEEKDAYS[weekdayOf(iso) - 1]}, ${shortDate(iso)}`;
}

/** "Qua, 09 de dezembro" */
export function dayLabel(iso: string): string {
  return `${SHORT_WEEKDAYS[weekdayOf(iso) - 1]}, ${d(iso)} de ${MONTHS[Number(m(iso)) - 1]}`;
}

/** "07 a 13 de dezembro de 2026", "28/12/2026 a 03/01/2027" */
export function weekLabel(monday: string): string {
  const sunday = addDays(monday, 6);

  if (y(monday) !== y(sunday)) return `${shortDate(monday)} a ${shortDate(sunday)}`;
  if (m(monday) !== m(sunday)) return `${d(monday)}/${m(monday)} a ${d(sunday)}/${m(sunday)}/${y(sunday)}`;

  return `${d(monday)} a ${d(sunday)} de ${MONTHS[Number(m(monday)) - 1]} de ${y(monday)}`;
}

/** "09/12/2026 às 10:20" of an instant, on the clinic's clock. */
export function instantText(iso: string, timeZone: string): string {
  const instant = new Date(iso);
  const day = new Intl.DateTimeFormat('pt-BR', { timeZone, day: '2-digit', month: '2-digit', year: 'numeric' }).format(instant);
  const time = new Intl.DateTimeFormat('pt-BR', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(instant);

  return `${day} às ${time}`;
}

/** Status of RN-AGE-030, as the prototypes name them. */
export const STATUS_LABELS: Record<AppointmentStatus, string> = {
  scheduled: 'Agendado',
  confirmed: 'Confirmado',
  attended: 'Atendido',
  missed: 'Faltou',
  cancelled: 'Cancelado',
};

export const STATUS_TONES: Record<AppointmentStatus, AppointmentStatusTone> = {
  scheduled: 'scheduled',
  confirmed: 'confirmed',
  attended: 'attended',
  missed: 'no-show',
  cancelled: 'canceled',
};

/** Active status take the time (RN-AGE-032). */
export const isActive = (status: AppointmentStatus) => status === 'scheduled' || status === 'confirmed';

/**
 * The changes the table of RN-AGE-030 allows from each status. Attended goes
 * back to Confirmed only on the same day and with a reason; the server checks.
 */
export const TRANSITIONS: Record<AppointmentStatus, AppointmentStatus[]> = {
  scheduled: ['confirmed', 'attended', 'missed', 'cancelled'],
  confirmed: ['attended', 'scheduled', 'missed', 'cancelled'],
  cancelled: ['scheduled'],
  missed: ['scheduled'],
  attended: ['confirmed'],
};

export const STATUS_VERBS: Record<AppointmentStatus, string> = {
  confirmed: 'Confirmar',
  cancelled: 'Cancelar',
  missed: 'Marcar falta',
  attended: 'Marcar atendido',
  scheduled: 'Voltar para Agendado',
};

/** What a link may open the agenda with, as the dashboard does: today, and the agenda of one professional. */
export interface AgendaLink {
  dia?: 'hoje';
  profissional?: string;
}

export const agendaLink = (search: Record<string, unknown>): AgendaLink => ({
  ...(search.dia === 'hoje' ? { dia: 'hoje' as const } : {}),
  ...(typeof search.profissional === 'string' && search.profissional !== '' ? { profissional: search.profissional } : {}),
});

/** The saved choices with the ones of the link over them: one professional opens on the day, for the side by side has no single agenda. */
export function linkedPreferences(saved: AgendaPreferences, link: AgendaLink): AgendaPreferences {
  return {
    ...saved,
    ...(link.dia === 'hoje' ? { date: null } : {}),
    ...(link.profissional === undefined ? {} : { view: 'day' as const, professional_id: link.profissional }),
  };
}

/** The agenda the screen opens on: the saved one, else the user's own, else the first (RN-AGE-042). */
export function startingProfessional(professionals: Professional[], saved: string | null, userId: string): string | null {
  const ids = professionals.map((professional) => professional.user_id);

  if (saved !== null && ids.includes(saved)) return saved;
  if (ids.includes(userId)) return userId;

  return ids[0] ?? null;
}

export function useAgendaPreferences() {
  const api = useApi();

  return useQuery({
    queryKey: PREFERENCES_KEY,
    staleTime: Infinity,
    queryFn: async (): Promise<AgendaPreferences> => {
      const { data } = await api.GET('/agenda-preferences');

      if (data === undefined) throw new Error('Resposta vazia de /agenda-preferences.');

      return data.data;
    },
  });
}

/** Keeps the choices on the server (T-154); a failure only costs the memory of the choice. */
export function useSavePreferences() {
  const api = useApi();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (preferences: AgendaPreferences) => {
      const { data } = await api.PUT('/agenda-preferences', { body: preferences });

      return data?.data ?? preferences;
    },
    onSuccess: (saved) => queryClient.setQueryData(PREFERENCES_KEY, saved),
  });
}

export function useAgendaDays(professionalId: string | null, from: string, to: string) {
  const api = useApi();

  return useQuery({
    queryKey: agendaDaysKey(professionalId ?? '', from, to),
    enabled: professionalId !== null,
    placeholderData: keepPreviousData,
    queryFn: async (): Promise<AgendaDays> => {
      const { data } = await api.GET('/agendas/{professional}/days', { params: { path: { professional: professionalId ?? '' }, query: { from, to } } });

      if (data === undefined) throw new Error('Resposta vazia da agenda.');

      return data.data;
    },
  });
}

export function useAppointment(id: string | null) {
  const api = useApi();

  return useQuery({
    queryKey: appointmentKey(id ?? ''),
    enabled: id !== null,
    queryFn: async (): Promise<Appointment> => {
      const { data } = await api.GET('/appointments/{appointment}', { params: { path: { appointment: id ?? '' } } });

      if (data === undefined) throw new Error('Resposta vazia do agendamento.');

      return data.data;
    },
  });
}

/** The professionals the side-by-side view opens with: the saved ones still with an agenda, else the first ten (RN-AGE-046). */
export function startingSideBySide(professionals: Professional[], saved: string[]): string[] {
  const ids = professionals.map((professional) => professional.user_id);
  const kept = saved.filter((id) => ids.includes(id));

  return kept.length > 0 ? kept : ids.slice(0, MAX_SIDE_BY_SIDE);
}

export function useAgendasSideBySide(date: string, professionalIds: string[], enabled: boolean) {
  const api = useApi();

  return useQuery({
    queryKey: ['agenda', 'side-by-side', date, professionalIds],
    enabled: enabled && professionalIds.length > 0,
    placeholderData: keepPreviousData,
    queryFn: async (): Promise<AgendasSideBySide> => {
      const { data } = await api.GET('/agendas', { params: { query: { date, 'professionals[]': professionalIds } } });

      if (data === undefined) throw new Error('Resposta vazia da agenda.');

      return data.data;
    },
  });
}

/** The requests on the waitlist, oldest first (RN-AGE-051, T-183). */
export function useWaitlist() {
  const api = useApi();

  return useQuery({
    queryKey: WAITLIST_KEY,
    queryFn: async (): Promise<WaitlistRequest[]> => {
      const { data } = await api.GET('/waitlist');

      if (data === undefined) throw new Error('Resposta vazia da lista de espera.');

      return data.data;
    },
  });
}

/** The message "Lembrar pelo WhatsApp" opens with (RN-AGE-031, D-093): never the procedure, the note or any health data. */
export function reminderText({ patientName, clinicName, professionalName, date, start }: { patientName: string; clinicName: string; professionalName: string; date: string; start: string }): string {
  const first = patientName.trim().split(/\s+/)[0] ?? patientName;

  return `Olá, ${first}. Aqui é da equipe ${clinicName}. Lembramos da sua consulta em ${shortDate(date)}, às ${start}, com ${professionalName}. Podemos confirmar?`;
}
