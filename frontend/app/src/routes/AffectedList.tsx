import type { AffectedAppointment, Professional } from '@odontoapp/api-client';
import { SHORT_WEEKDAYS, shortDate, STATUS_LABELS, weekdayOf } from '../agenda';

/** What the appointment is: the patient, the commitment's description, or "Paciente removido". */
export function affectedTitle(item: Pick<AffectedAppointment, 'kind' | 'patient_name' | 'description'>): string {
  if (item.kind === 'commitment') return item.description ?? 'Compromisso';

  return item.patient_name ?? 'Paciente removido';
}

/**
 * Active appointments a change left in the way (RN-AGE-007, 023, 040, T-193):
 * day, times, patient and, when the change touches every agenda, the professional.
 * They stay booked; the reception reschedules or cancels them.
 */
export function AffectedList({ affected, professionals, withProfessional = false }: { affected: AffectedAppointment[]; professionals: Professional[]; withProfessional?: boolean }) {
  const name = (id: string) => professionals.find((item) => item.user_id === id)?.name ?? 'Profissional sem agenda';

  return (
    <ul aria-label="Agendamentos afetados" className="m-0 flex list-none flex-col gap-1.5 p-0">
      {affected.map((item) => (
        <li key={item.id} className="flex flex-wrap items-center gap-x-3 gap-y-0.5 rounded-[10px] border border-[#E3EAEE] bg-surface px-3 py-2 text-[13px] text-text">
          <span className="w-[150px] shrink-0 font-semibold">
            {SHORT_WEEKDAYS[weekdayOf(item.date) - 1]} {shortDate(item.date)} · {item.start}–{item.end}
          </span>
          <span className="min-w-0 flex-1">
            {affectedTitle(item)} ({STATUS_LABELS[item.status]})
          </span>
          {withProfessional ? <span className="text-[12.5px] text-text-muted">{name(item.professional_id)}</span> : null}
        </li>
      ))}
    </ul>
  );
}
