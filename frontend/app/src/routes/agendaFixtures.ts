import type { AgendaAppointment, AgendaDay, Appointment, Professional } from '@odontoapp/api-client';
import { MARIA } from '../fakeApi';

/** Fictitious agenda of the prototypes: week of 07/12/2026; today is Wednesday 09/12, 10:15 in São Paulo. */
export const NOW = new Date('2026-12-09T13:15:00Z');
export const TODAY = '2026-12-09';

export const MARIA_AGENDA: Professional = { user_id: MARIA.id, name: 'Dra. Maria Teles', agenda_color: 'dark_green' };
export const RAFAEL_AGENDA: Professional = { user_id: '0193b4c2-0000-7000-8000-000000000002', name: 'Dr. Rafael Couto', agenda_color: 'red' };

let sequence = 0;

export function treatment(overrides: Partial<AgendaAppointment> = {}): AgendaAppointment {
  sequence += 1;

  return {
    id: `0193b4c2-0000-7000-8000-0000000a${String(sequence).padStart(4, '0')}`,
    kind: 'treatment',
    status: 'scheduled',
    start: '09:00',
    end: '09:30',
    patient_id: '0193b4c2-0000-7000-8000-0000000000p1',
    patient_name: 'Mariana Lopes',
    description: null,
    reminder_done: false,
    version: 1,
    ...overrides,
  };
}

export function day(date: string, overrides: Partial<AgendaDay> = {}): AgendaDay {
  const weekday = new Date(`${date}T00:00:00Z`).getUTCDay() || 7;
  const working = weekday <= 5;

  return {
    date,
    weekday,
    working,
    hours: working ? { start: '08:00', end: '19:00' } : null,
    slot_minutes: 30,
    closed: false,
    holidays: [],
    weekly_blocks: working ? [{ start: '12:00', end: '13:00' }] : [],
    blocks: [],
    appointments: [],
    released: [],
    ...overrides,
  };
}

export const MARIANA_NOW = treatment({ status: 'confirmed', start: '10:00', end: '11:00', reminder_done: true });
export const CARLOS_LATER = treatment({ start: '13:00', end: '14:00', patient_name: 'Carlos Eduardo Nunes', patient_id: '0193b4c2-0000-7000-8000-0000000000p2' });
export const ELISA_CANCELLED = treatment({ status: 'cancelled', start: '08:00', end: '09:00', patient_name: 'Elisa Prado', patient_id: '0193b4c2-0000-7000-8000-0000000000p3' });
export const ANA_ATTENDED = treatment({ status: 'attended', start: '08:00', end: '09:00', patient_name: 'Ana Souza', patient_id: '0193b4c2-0000-7000-8000-0000000000p4' });
export const MEETING = treatment({ kind: 'commitment', start: '11:00', end: '12:00', patient_id: null, patient_name: null, description: 'Reunião da equipe' });

/** Monday 07 to Sunday 13: Saturday works in the morning; Thursday has a one-off block. */
export function week(): AgendaDay[] {
  return [
    day('2026-12-07', { appointments: [ANA_ATTENDED] }),
    day('2026-12-08', { appointments: [MEETING] }),
    day(TODAY, { appointments: [ELISA_CANCELLED, MARIANA_NOW, CARLOS_LATER] }),
    day('2026-12-10', { blocks: [{ id: '0193b4c2-0000-7000-8000-0000000000b1', start: '14:00', end: '17:00', reason: 'Curso de implante' }] }),
    day('2026-12-11'),
    day('2026-12-12', { working: true, hours: { start: '08:00', end: '12:00' } }),
    day('2026-12-13'),
  ];
}

export function appointmentOf(item: AgendaAppointment, date: string, overrides: Partial<Appointment> = {}): Appointment {
  return {
    id: item.id,
    professional_id: MARIA.id,
    kind: item.kind,
    patient_id: item.patient_id,
    description: item.description,
    note: null,
    date,
    start: item.start,
    end: item.end,
    status: item.status,
    reminder: null,
    status_history: [],
    version: item.version,
    people: {},
    ...overrides,
  };
}
