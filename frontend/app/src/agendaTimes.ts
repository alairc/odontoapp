import type { AgendaDay, AppointmentStatus } from '@odontoapp/api-client';
import { minutesOf, STATUS_LABELS, timeOf } from './agenda';

/** A stretch of the day in minutes since midnight, end not included. */
export interface Interval {
  start: number;
  end: number;
}

/** Something that takes a stretch of the day: an appointment, a commitment or a block. */
export interface Busy extends Interval {
  kind: 'treatment' | 'commitment' | 'block';
  text: string;
}

/** Cancelled and missed appointments free their time (RN-AGE-010); every other status keeps it. */
export const occupiesTime = (status: AppointmentStatus) => status !== 'cancelled' && status !== 'missed';

/** Whether the day takes appointments at all: a working day, not closed by a holiday, without a whole-day block. */
export function dayIsOpen(day: AgendaDay): boolean {
  return day.working && !day.closed && day.hours !== null && !day.blocks.some((block) => block.start === null || block.end === null);
}

/**
 * What takes the day (the "Ocupado" list of the prototype), in order: the
 * appointments that keep their time, the weekly blocks and the one-off blocks.
 * `ignore` leaves one appointment out, the one being rescheduled.
 */
export function busyOf(day: AgendaDay, ignore: string | null = null): Busy[] {
  const items: Busy[] = [];

  for (const item of day.appointments) {
    if (item.id === ignore || !occupiesTime(item.status)) continue;
    items.push({
      kind: item.kind,
      start: minutesOf(item.start),
      end: minutesOf(item.end),
      text: item.kind === 'commitment' ? `${item.description ?? 'Compromisso'} (compromisso)` : `${item.patient_name ?? 'Paciente'} · ${STATUS_LABELS[item.status]}`,
    });
  }
  for (const block of day.weekly_blocks) {
    items.push({ kind: 'block', start: minutesOf(block.start), end: minutesOf(block.end), text: 'Bloqueio semanal' });
  }
  for (const block of day.blocks) {
    if (block.start === null || block.end === null) continue;
    items.push({ kind: 'block', start: minutesOf(block.start), end: minutesOf(block.end), text: block.reason === null ? 'Bloqueio' : `${block.reason} (bloqueio)` });
  }

  return items.sort((a, b) => a.start - b.start || a.end - b.end);
}

/** The free stretches inside the hours of the day (the "Livre" list), merged. */
export function freeOf(day: AgendaDay, ignore: string | null = null): Interval[] {
  if (!dayIsOpen(day) || day.hours === null) return [];

  const free: Interval[] = [];
  let cursor = minutesOf(day.hours.start);
  const end = minutesOf(day.hours.end);

  for (const item of busyOf(day, ignore)) {
    if (item.start > cursor) free.push({ start: cursor, end: Math.min(item.start, end) });
    cursor = Math.max(cursor, item.end);
  }
  if (cursor < end) free.push({ start: cursor, end });

  return free.filter((item) => item.end > item.start);
}

/**
 * The times a new entry may start: every slot of the hours (RN-AGE-003).
 * For an appointment, only the free ones (taken or blocked times do not show,
 * as in the prototype); a block may cover appointments (RN-AGE-023).
 */
export function startOptions(day: AgendaDay, onlyFree: boolean, ignore: string | null = null): number[] {
  if (!dayIsOpen(day) || day.hours === null) return [];

  const slot = day.slot_minutes;
  const free = freeOf(day, ignore);
  const options: number[] = [];

  for (let start = minutesOf(day.hours.start); start + slot <= minutesOf(day.hours.end); start += slot) {
    if (!onlyFree || free.some((item) => item.start <= start && start + slot <= item.end)) options.push(start);
  }

  return options;
}

/** The times it may end, given the start: slot by slot, up to the end of the hours or, for an appointment, of the free stretch. */
export function endOptions(day: AgendaDay, start: number, onlyFree: boolean, ignore: string | null = null): number[] {
  if (!dayIsOpen(day) || day.hours === null) return [];

  const slot = day.slot_minutes;
  const limit = onlyFree ? freeOf(day, ignore).find((item) => item.start <= start && start < item.end)?.end : minutesOf(day.hours.end);
  if (limit === undefined) return [];

  const options: number[] = [];
  for (let end = start + slot; end <= limit; end += slot) options.push(end);

  return options;
}

/** The slot under a point of the grid, if a new appointment fits there. */
export function freeSlotAt(day: AgendaDay, minutes: number): number | null {
  const start = Math.floor(minutes / day.slot_minutes) * day.slot_minutes;

  return startOptions(day, true).includes(start) ? start : null;
}

export const intervalText = (item: Interval) => `${timeOf(item.start)}–${timeOf(item.end)}`;
