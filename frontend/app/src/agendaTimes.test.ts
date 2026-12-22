import { describe, expect, it } from 'vitest';
import { busyOf, dayIsOpen, endOptions, freeOf, freeSlotAt, intervalText, startOptions } from './agendaTimes';
import { day, treatment } from './routes/agendaFixtures';
import { timeOf } from './agenda';

const times = (minutes: number[]) => minutes.map(timeOf);

/** Thursday 10/12 of the prototype: Joana 08:30–09:00, lunch 12:00–13:00, course 14:00–17:00, a cancelled one at 09:00. */
const thursday = () =>
  day('2026-12-10', {
    hours: { start: '08:00', end: '19:00' },
    appointments: [
      treatment({ id: 'joana', start: '08:30', end: '09:00', patient_name: 'Joana Ribeiro' }),
      treatment({ id: 'gone', status: 'cancelled', start: '09:00', end: '09:30', patient_name: 'Elisa Prado' }),
    ],
    blocks: [{ id: 'b1', start: '14:00', end: '17:00', reason: 'Curso de implante' }],
  });

describe('RN-AGE-010: free and taken times of a day', () => {
  it('RN-AGE-010: lists what takes the day; cancelled and missed free their time', () => {
    expect(busyOf(thursday()).map((item) => [intervalText(item), item.text])).toEqual([
      ['08:30–09:00', 'Joana Ribeiro · Agendado'],
      ['12:00–13:00', 'Bloqueio semanal'],
      ['14:00–17:00', 'Curso de implante (bloqueio)'],
    ]);
    expect(freeOf(thursday()).map(intervalText)).toEqual(['08:00–08:30', '09:00–12:00', '13:00–14:00', '17:00–19:00']);
  });

  it('RN-AGE-003: an appointment starts and ends on free slots; a block may cover appointments (RN-AGE-023)', () => {
    const free = startOptions(thursday(), true);
    expect(times(free).slice(0, 4)).toEqual(['08:00', '09:00', '09:30', '10:00']);
    expect(times(free)).not.toContain('12:00');
    expect(times(free)).not.toContain('14:30');
    expect(times(endOptions(thursday(), 9 * 60, true))).toEqual(['09:30', '10:00', '10:30', '11:00', '11:30', '12:00']);
    expect(times(startOptions(thursday(), false))).toContain('14:30');
    expect(times(endOptions(thursday(), 18 * 60, false))).toEqual(['18:30', '19:00']);
  });

  it('RN-AGE-013: rescheduling ignores the appointment being moved', () => {
    expect(times(startOptions(thursday(), true, 'joana')).slice(0, 3)).toEqual(['08:00', '08:30', '09:00']);
    expect(times(endOptions(thursday(), 8 * 60, true, 'joana'))).toContain('12:00');
  });

  it('RN-AGE-040: a closed day, a day off or a whole-day block has no time to offer', () => {
    expect(dayIsOpen(day('2026-12-12'))).toBe(false);
    expect(startOptions(day('2026-12-10', { closed: true }), true)).toEqual([]);
    expect(freeOf(day('2026-12-10', { blocks: [{ id: 'b', start: null, end: null, reason: 'Férias' }] }))).toEqual([]);
  });

  it('RN-AGE-003: a click on the grid falls on the slot under it, only when free', () => {
    expect(freeSlotAt(thursday(), 9 * 60 + 40)).toBe(9 * 60 + 30);
    expect(freeSlotAt(thursday(), 8 * 60 + 40)).toBeNull();
    expect(freeSlotAt(thursday(), 12 * 60 + 10)).toBeNull();
  });
});
