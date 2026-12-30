import type { Appointment, AppointmentStatus } from '@odontoapp/api-client';
import { Button, ErrorBox, statusColors, Tag } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link } from '@tanstack/react-router';
import { useId, useState } from 'react';
import { AGENDA_KEY, instantText, isActive, longDate, minutesOf, reminderText, shortDate, STATUS_LABELS, STATUS_TONES, STATUS_VERBS, TRANSITIONS, useAppointment } from '../agenda';
import { occupiesTime } from '../agendaTimes';
import { useApi } from '../api';
import { initials, useCurrentUser } from '../currentUser';
import { fieldErrors } from '../forms';
import { whatsappNumber } from './AnamnesisTab';
import { usePatient } from './PatientFormPage';
import { errorText } from './PatientsPage';

const NOTE_MAX = 300;

type Change = { kind: 'status'; to: AppointmentStatus; reason?: string } | { kind: 'reminder'; done: boolean } | { kind: 'note'; note: string | null };

function historyLine(change: Appointment['status_history'][number], people: Record<string, string>, timeZone: string): string {
  const who = people[change.changed_by];

  return `${STATUS_LABELS[change.to]}${who ? ` por ${who}` : ''} em ${instantText(change.changed_at, timeZone)}${change.reason ? `. Motivo: ${change.reason}` : ''}`;
}

/**
 * "Lembrar pelo WhatsApp" (RN-AGE-031, D-093): opens the conversation with the
 * text ready. It never sets the reminder mark: the system cannot know whether
 * the message was sent. Without a mobile in the record there is no button.
 */
function WhatsappReminder({ appointment, patientId, professionalName }: { appointment: Appointment; patientId: string; professionalName: string }) {
  const patient = usePatient(patientId);
  const me = useCurrentUser();

  if (!patient.data?.mobile || me.data === undefined) return null;

  const text = reminderText({ patientName: patient.data.name, clinicName: me.data.user.clinic.name, professionalName, date: appointment.date, start: appointment.start });

  return (
    <a
      href={`https://wa.me/${whatsappNumber(patient.data.mobile)}?text=${encodeURIComponent(text)}`}
      target="_blank"
      rel="noreferrer"
      className="inline-flex h-11 items-center justify-center rounded-control border border-border-input bg-surface px-4 text-sm font-medium text-text no-underline hover:bg-background wide:h-10"
    >
      Lembrar pelo WhatsApp
    </a>
  );
}

/**
 * The details of an appointment beside the grid (prototype "Agenda semanal"):
 * the status with the changes RN-AGE-030 allows, the reminder mark
 * (RN-AGE-031), the note (RN-AGE-015) and the history (RN-AGE-034). Without
 * schedule.manage everything is read only (RN-AGE-048). Every change sends the
 * version the screen saw; a conflict shows the server's message and reloads.
 */
export function AppointmentPanel({
  id,
  title,
  professionalName,
  timeZone,
  today,
  nowMinutes,
  canManage,
  onClose,
  onReschedule,
}: {
  id: string;
  title: string;
  professionalName: string;
  timeZone: string;
  today: string;
  nowMinutes: number;
  canManage: boolean;
  onClose: () => void;
  /** Opens the rescheduling (RN-AGE-013) with the appointment as loaded, version included. */
  onReschedule: (appointment: Appointment) => void;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const appointment = useAppointment(id);
  const [note, setNote] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const noteId = useId();
  const reasonId = useId();
  const reminderId = useId();
  const change = useMutation({
    mutationFn: async (input: Change) => {
      const current = appointment.data;
      if (current === undefined) return;
      const path = { params: { path: { appointment: id } } };

      if (input.kind === 'status') {
        await api.PUT('/appointments/{appointment}/status', { ...path, body: { version: current.version, status: input.to, reason: input.reason ?? null } });
      } else if (input.kind === 'reminder') {
        await api.PUT('/appointments/{appointment}/reminder', { ...path, body: { version: current.version, done: input.done } });
      } else {
        await api.PUT('/appointments/{appointment}/note', { ...path, body: { version: current.version, note: input.note } });
      }
    },
    onSuccess: (_, input) => {
      if (input.kind === 'note') setNote(null);
      if (input.kind === 'status') setReason('');
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: AGENDA_KEY }),
  });

  const header = (
    <div className="flex items-center justify-between border-b border-[#EEF2F5] px-5 py-3.5">
      <span className="text-[11.5px] font-semibold tracking-[0.06em] text-text-muted">{appointment.data?.kind === 'commitment' ? 'COMPROMISSO' : 'ATENDIMENTO'}</span>
      <button type="button" onClick={onClose} aria-label="Fechar detalhes" className="flex size-9 items-center justify-center rounded-lg text-text-muted hover:bg-background">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
          <path d="M6 6l12 12M18 6 6 18" />
        </svg>
      </button>
    </div>
  );

  if (appointment.isPending || appointment.isError) {
    return (
      <aside aria-label="Detalhes do agendamento" className="flex flex-[1_1_320px] flex-col overflow-hidden rounded-card border border-border bg-surface shadow-soft wide:max-w-[420px]">
        {header}
        <div className="px-5 py-4">
          {appointment.isError ? (
            <ErrorBox title={errorText(appointment.error)} />
          ) : (
            <p role="status" className="m-0 text-text-muted">
              Carregando…
            </p>
          )}
        </div>
      </aside>
    );
  }

  const data = appointment.data;
  const people = data.people ?? {};
  const isTreatment = data.kind === 'treatment';
  const tone = statusColors[STATUS_TONES[data.status]];
  const started = data.date < today || (data.date === today && minutesOf(data.start) <= nowMinutes);
  const moves = TRANSITIONS[data.status]
    .filter((to) => !(data.status === 'attended' && to === 'confirmed'))
    .map((to) => ({ to, label: STATUS_VERBS[to], disabled: !started && (to === 'missed' || to === 'attended') }));
  const primary = moves.find((move) => !move.disabled && (move.to === 'confirmed' || move.to === 'attended')) ?? (data.status === 'cancelled' || data.status === 'missed' ? moves[0] : undefined);
  const others = moves.filter((move) => move !== primary);
  const canRevert = data.status === 'attended' && data.date === today;
  const hint =
    isActive(data.status) && !started
      ? `Marcar falta e Marcar atendido ficam disponíveis a partir das ${data.start} de ${shortDate(data.date)}.`
      : data.status === 'cancelled'
        ? 'Só volta para Agendado se o horário continuar livre.'
        : data.status === 'attended' && data.date < today
          ? 'Atendido em dia anterior é definitivo.'
          : data.status === 'attended'
            ? 'Compareceu. Conta nos relatórios de atendidos.'
            : '';
  const noteText = note ?? data.note ?? '';
  const noteChanged = note !== null && (note.trim() === '' ? null : note) !== data.note;
  const errors = fieldErrors(change.error);
  const reminder = data.reminder;
  const reminderWho = reminder === null ? '' : people[reminder.done_by];
  const busy = change.isPending;

  return (
    <aside aria-label="Detalhes do agendamento" className="flex flex-[1_1_320px] flex-col overflow-hidden rounded-card border border-border bg-surface shadow-soft wide:max-w-[420px]">
      {header}
      <div className="flex flex-col gap-4 px-5 py-[18px]">
        <div className="flex items-start gap-3">
          <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-xl text-[15px] font-bold" style={isTreatment ? { background: '#E6F2F4', color: '#08525F' } : { background: statusColors.commitment.bg, color: statusColors.commitment.text }}>
            {isTreatment ? initials(title) : 'CP'}
          </span>
          <div className="flex min-w-0 flex-col gap-0.5">
            <h2 className="m-0 text-xl font-bold leading-tight">{title}</h2>
            <span className="text-[13.5px] text-text-muted">
              {longDate(data.date)} · {data.start}–{data.end}
            </span>
            <span className="text-[13.5px] text-text-muted">{professionalName}</span>
          </div>
        </div>

        {data.patient_alerts && data.patient_alerts.length > 0 ? (
          <div className="flex flex-col gap-1.5 rounded-xl border border-[#F3C8C2] bg-danger-soft px-3.5 py-3">
            <span className="text-[13px] font-semibold text-danger-strong">Alertas da anamnese</span>
            <ul aria-label="Alertas da anamnese" className="m-0 flex list-none flex-wrap gap-1.5 p-0">
              {data.patient_alerts.map((alert) => (
                <li key={alert}>
                  <Tag tone="danger">{alert}</Tag>
                </li>
              ))}
            </ul>
          </div>
        ) : null}

        {change.isError ? <ErrorBox title={errorText(change.error)} messages={Object.values(errors)} /> : null}

        <div className="flex flex-col gap-2.5 rounded-xl bg-background p-3.5">
          <div className="flex items-center justify-between gap-2">
            <span className="text-[13px] font-semibold">Situação</span>
            <span className="inline-flex h-[26px] items-center gap-1.5 whitespace-nowrap rounded-tag px-2.5 text-[12.5px] font-semibold" style={{ background: tone.bg, color: tone.text }}>
              <span aria-hidden="true" className="size-[7px] rounded-full" style={{ background: tone.mark }} />
              {STATUS_LABELS[data.status]}
            </span>
          </div>
          {canManage && primary ? (
            <Button className="w-full" busy={busy} disabled={primary.disabled} onClick={() => change.mutate({ kind: 'status', to: primary.to })}>
              {primary.label}
            </Button>
          ) : null}
          {canManage && others.length > 0 ? (
            <div className="flex flex-wrap gap-2">
              {others.map((move) => (
                <Button
                  key={move.to}
                  variant="secondary"
                  disabled={move.disabled || busy}
                  className={`flex-[1_1_120px] ${move.to === 'cancelled' ? 'border-[#E9B9B4] text-danger' : ''}`}
                  onClick={() => change.mutate({ kind: 'status', to: move.to })}
                >
                  {move.label}
                </Button>
              ))}
            </div>
          ) : null}
          {hint ? <span className="text-[12.5px] leading-normal text-text-muted">{hint}</span> : null}
        </div>

        {canManage && canRevert ? (
          <div className="flex flex-col gap-2 rounded-xl border border-[#E3EAEE] p-3.5">
            <label htmlFor={reasonId} className="text-[13px] font-semibold">
              Marcou Atendido por engano? Informe o motivo
            </label>
            <textarea id={reasonId} rows={2} value={reason} onChange={(event) => setReason(event.target.value)} className="rounded-control border border-border-input px-2.5 py-2 text-[13px]" />
            <Button variant="secondary" className="self-start" disabled={reason.trim() === '' || busy} onClick={() => change.mutate({ kind: 'status', to: 'confirmed', reason: reason.trim() })}>
              Voltar para Confirmado
            </Button>
            <span className="text-xs text-text-muted">Só hoje. A partir de amanhã, Atendido é definitivo.</span>
          </div>
        ) : null}

        {isTreatment && isActive(data.status) ? (
          <div className="flex flex-col gap-3 rounded-xl border border-[#E3EAEE] px-3.5 py-3">
            <div className="flex items-center gap-3">
              <div className="flex flex-1 flex-col gap-0.5">
                <span id={reminderId} className="text-[13.5px] font-semibold">
                  Lembrete feito
                </span>
                <span className="text-[12.5px] leading-snug text-text-muted">
                  {reminder === null ? 'Ainda não feito. Marcar não muda a situação.' : `Feito${reminderWho ? ` por ${reminderWho}` : ''} em ${instantText(reminder.done_at, timeZone)}. Não muda a situação.`}
                </span>
              </div>
              <button
                type="button"
                role="switch"
                aria-checked={reminder !== null}
                aria-labelledby={reminderId}
                disabled={!canManage || busy}
                onClick={() => change.mutate({ kind: 'reminder', done: reminder === null })}
                className={`inline-flex h-[26px] w-11 shrink-0 rounded-full p-[3px] disabled:cursor-not-allowed disabled:opacity-55 ${reminder === null ? 'justify-start bg-[#7D8FA0]' : 'justify-end bg-primary'}`}
              >
                <span className="size-5 rounded-full bg-surface shadow-[0_1px_3px_rgba(0,0,0,.25)]" />
              </button>
            </div>
            {canManage && !started && data.patient_id !== null ? <WhatsappReminder appointment={data} patientId={data.patient_id} professionalName={professionalName} /> : null}
          </div>
        ) : null}

        <div className="flex flex-col gap-1.5">
          <label htmlFor={noteId} className="text-[13px] font-semibold">
            Observação
          </label>
          <textarea
            id={noteId}
            rows={3}
            maxLength={NOTE_MAX}
            readOnly={!canManage}
            value={noteText}
            aria-invalid={errors.note ? true : undefined}
            onChange={(event) => setNote(event.target.value)}
            className="rounded-control border border-border-input px-2.5 py-2 text-sm read-only:bg-background"
          />
          <div className="flex items-center justify-between gap-2">
            {canManage && noteChanged ? (
              <Button variant="secondary" busy={busy} onClick={() => change.mutate({ kind: 'note', note: noteText.trim() === '' ? null : noteText })}>
                Salvar observação
              </Button>
            ) : (
              <span />
            )}
            <span className="text-xs text-text-muted">
              {noteText.length}/{NOTE_MAX}
            </span>
          </div>
        </div>

        {(isTreatment && data.patient_id !== null) || (canManage && occupiesTime(data.status)) ? (
          <div className="flex flex-wrap items-center gap-2">
            {isTreatment && data.patient_id !== null ? (
              <Link
                to="/pacientes/$patientId"
                params={{ patientId: data.patient_id }}
                className="inline-flex h-11 items-center rounded-control bg-primary px-4 text-sm font-semibold text-surface no-underline hover:bg-primary-strong hover:text-surface wide:h-[38px]"
              >
                Abrir ficha
              </Link>
            ) : null}
            {canManage && occupiesTime(data.status) ? (
              <Button variant="secondary" onClick={() => onReschedule(data)}>
                Remarcar
              </Button>
            ) : null}
          </div>
        ) : null}

        <div className="flex flex-col gap-2.5 border-t border-[#EEF2F5] pt-3.5">
          <span className="text-[13px] font-semibold">Histórico</span>
          {data.status_history.length === 0 ? (
            <span className="text-[12.5px] text-text-muted">Sem mudanças de situação.</span>
          ) : (
            <ol className="m-0 flex list-none flex-col gap-2.5 p-0">
              {data.status_history.map((item) => (
                <li key={`${item.changed_at}-${item.to}`} className="flex items-start gap-2.5">
                  <span aria-hidden="true" className="mt-[5px] size-2 shrink-0 rounded-full bg-primary" />
                  <span className="text-[12.5px] leading-normal text-text-muted">{historyLine(item, people, timeZone)}</span>
                </li>
              ))}
            </ol>
          )}
        </div>
      </div>
    </aside>
  );
}
