import { isApiError, type Professional, type WaitlistRequest, type WaitlistRequestInput, type WaitlistShift } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { AGENDA_KEY, dayLabel, SHIFT_LABELS, SHORT_WEEKDAYS, shortDate, useWaitlist, weekdaysText } from '../agenda';
import { useApi } from '../api';
import { NoteField, PatientPicker, type ChosenPatient } from './AgendaEntryForm';
import type { ReleasedTime } from './AgendaGrid';
import { errorText } from './PatientsPage';

/** A released time open in the waitlist: whose agenda, which day (RN-AGE-051). */
export interface OpenReleased {
  key: string;
  professionalId: string;
  date: string;
  slot: ReleasedTime;
}

const SHIFTS: { value: WaitlistShift; label: string }[] = [
  { value: 'any', label: 'Qualquer horário' },
  { value: 'morning', label: 'Manhã (até 12:00)' },
  { value: 'afternoon', label: 'Tarde (a partir de 12:00)' },
];

const firstViolation = (error: unknown, field: string) => (isApiError(error) ? error.violationsOf(field)[0]?.message : undefined);

/** "Qualquer profissional", "Seg, Qua", "Tarde", "até 20/12/2026": what the request asks (prototype AgendaDia). */
function criteria(request: WaitlistRequest, professionals: Professional[]): string[] {
  const professional =
    request.professional_id === null ? 'Qualquer profissional' : (professionals.find((item) => item.user_id === request.professional_id)?.name ?? 'Profissional sem agenda');

  return [professional, request.weekdays.length > 0 ? weekdaysText(request.weekdays) : 'Qualquer dia', SHIFT_LABELS[request.shift], request.until ? `até ${shortDate(request.until)}` : 'sem data limite'];
}

function RequestCard({ request, professionals, match = false, children }: { request: WaitlistRequest; professionals: Professional[]; match?: boolean; children?: ReactNode }) {
  const name = request.patient_name ?? 'Paciente';

  return (
    <li aria-label={name} className={`flex flex-col gap-2 rounded-[14px] border p-3.5 ${match ? 'border-primary bg-[#F7FBFC]' : 'border-[#E3EAEE] bg-surface'}`}>
      <div className="flex items-baseline justify-between gap-2">
        <span className="text-[15px] font-semibold">{name}</span>
        <span className="text-xs text-text-muted">na lista desde {shortDate(request.created_at.slice(0, 10))}</span>
      </div>
      {request.patient_phone ? <span className="text-[13px] text-[#3B4A5A]">{request.patient_phone}</span> : null}
      <ul aria-label="O que o paciente pediu" className="m-0 flex list-none flex-wrap gap-1.5 p-0">
        {criteria(request, professionals).map((item) => (
          <li key={item} className="rounded-full bg-[#EEF2F6] px-2.5 py-0.5 text-xs font-medium text-[#3B4A5A]">
            {item}
          </li>
        ))}
      </ul>
      {request.note ? <span className="text-[13px] text-text-muted">“{request.note}”</span> : null}
      {children}
    </li>
  );
}

/**
 * The waitlist beside the grid (prototype AgendaDia, RN-AGE-050 to 053): the
 * requests from the oldest; with a released time open, those that match it
 * come first, with the shortcut to book. Changing the list asks schedule.manage.
 */
export function WaitlistPanel({
  professionals,
  released,
  canManage,
  onSchedule,
  onMessage,
  onClose,
}: {
  professionals: Professional[];
  released: OpenReleased | null;
  canManage: boolean;
  /** Books the patient of the request; with a released time, on it (T-185). Without a request, any patient on the released time. */
  onSchedule: (request: WaitlistRequest | null, released: OpenReleased | null) => void;
  onMessage: (message: string) => void;
  onClose: () => void;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const list = useWaitlist();
  const [editing, setEditing] = useState<WaitlistRequest | 'new' | null>(null);
  const matches = useQuery({
    queryKey: [...AGENDA_KEY, 'waitlist-matches', released?.professionalId, released?.date, released?.slot.start, released?.slot.end],
    enabled: released !== null,
    queryFn: async (): Promise<WaitlistRequest[]> => {
      const open = released as OpenReleased;
      const { data } = await api.GET('/agendas/{professional}/waitlist-matches', {
        params: { path: { professional: open.professionalId }, query: { date: open.date, start: open.slot.start, end: open.slot.end } },
      });
      if (data === undefined) throw new Error('Resposta vazia da lista de espera.');

      return data.data;
    },
  });
  const close = useMutation({
    mutationFn: async (request: WaitlistRequest) => {
      await api.POST('/waitlist/{waitlistRequest}/close', { params: { path: { waitlistRequest: request.id } }, body: { version: request.version } });
    },
    onSuccess: (_, request) => onMessage(`Pedido de ${request.patient_name ?? 'paciente'} encerrado. Ele continua no histórico do paciente.`),
    onSettled: () => queryClient.invalidateQueries({ queryKey: AGENDA_KEY }),
  });

  const requests = list.data ?? [];
  const matched = released === null ? [] : (matches.data ?? []);
  const others = requests.filter((request) => !matched.some((item) => item.id === request.id));
  const professionalName = (id: string) => professionals.find((item) => item.user_id === id)?.name ?? '';

  return (
    <aside aria-label="Lista de espera" className="flex flex-col overflow-hidden rounded-card border border-border bg-surface shadow-soft">
      <div className="flex items-center gap-2.5 border-b border-[#EEF2F5] px-[18px] py-3.5">
        <h2 className="m-0 text-[17px] font-bold">Lista de espera</h2>
        {list.data ? <Tag tone="primary">{requests.length === 1 ? '1 pedido' : `${requests.length} pedidos`}</Tag> : null}
        <span className="ml-auto flex items-center gap-1">
          {canManage ? (
            <Button variant="secondary" onClick={() => setEditing('new')}>
              + Novo pedido
            </Button>
          ) : null}
          <button type="button" onClick={onClose} aria-label="Fechar a lista de espera" className="flex size-9 items-center justify-center rounded-control text-text-muted hover:bg-[#F5F8FA]">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
              <path d="M6 6l12 12M18 6 6 18" />
            </svg>
          </button>
        </span>
      </div>
      <div className="flex flex-col gap-3 px-[18px] py-4">
        {list.isError ? <ErrorBox title={errorText(list.error)} /> : null}
        {close.isError ? <ErrorBox title={errorText(close.error)} /> : null}
        {list.isPending ? (
          <p role="status" className="m-0 text-sm text-text-muted">
            Carregando a lista de espera…
          </p>
        ) : null}

        {released ? (
          <section aria-label="Horário liberado" className="flex flex-col gap-3">
            <div className="flex flex-col gap-1 rounded-xl border border-[#CFE3E7] bg-[#F2F8F9] px-3.5 py-3">
              <span className="text-[13px] font-semibold text-primary-strong">
                Horário liberado: {dayLabel(released.date)}, {released.slot.start}–{released.slot.end}
              </span>
              <span className="text-[13px] text-[#3B4A5A]">{professionalName(released.professionalId)}</span>
            </div>
            {matches.isError ? <ErrorBox title={errorText(matches.error)} /> : null}
            {matches.data ? (
              <span className="text-[13px] font-semibold">{matched.length === 0 ? 'Nenhum pedido da lista combina com este horário.' : matched.length === 1 ? 'Combina com este horário (1)' : `Combinam com este horário (${matched.length})`}</span>
            ) : null}
            {matched.length > 0 ? (
              <ul aria-label="Pedidos que combinam" className="m-0 flex list-none flex-col gap-3 p-0">
                {matched.map((request) => (
                  <RequestCard key={request.id} request={request} professionals={professionals} match>
                    {canManage ? (
                      <div className="flex flex-wrap gap-2">
                        <Button onClick={() => onSchedule(request, released)}>Agendar às {released.slot.start}</Button>
                      </div>
                    ) : null}
                  </RequestCard>
                ))}
              </ul>
            ) : null}
            <span className="text-[12.5px] leading-[1.45] text-text-muted">Ninguém é avisado automaticamente: ligue para o paciente antes de agendar.</span>
            {canManage ? (
              <Button variant="secondary" onClick={() => onSchedule(null, released)}>
                Agendar outro paciente neste horário
              </Button>
            ) : null}
            {others.length > 0 ? <h3 className="m-0 mt-1.5 text-[13px] font-semibold">Outros pedidos</h3> : null}
          </section>
        ) : null}

        {others.length > 0 ? (
          <ul aria-label={released ? 'Outros pedidos' : 'Pedidos na lista'} className="m-0 flex list-none flex-col gap-3 p-0">
            {others.map((request) => (
              <RequestCard key={request.id} request={request} professionals={professionals}>
                {canManage ? (
                  <div className="flex flex-wrap items-center gap-2">
                    <Button variant="secondary" onClick={() => onSchedule(request, null)}>
                      Agendar
                    </Button>
                    <Button variant="secondary" onClick={() => setEditing(request)}>
                      Editar
                    </Button>
                    <button
                      type="button"
                      disabled={close.isPending}
                      onClick={() => close.mutate(request)}
                      className="ml-auto text-[13px] font-medium text-primary hover:text-primary-strong disabled:opacity-55"
                    >
                      Encerrar pedido
                    </button>
                  </div>
                ) : null}
              </RequestCard>
            ))}
          </ul>
        ) : null}
        {list.data && requests.length === 0 ? <span className="py-3 text-sm text-text-muted">Nenhum pedido na lista.</span> : null}
      </div>

      {editing ? (
        <WaitlistRequestDialog
          professionals={professionals}
          request={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={(message) => {
            setEditing(null);
            onMessage(message);
          }}
        />
      ) : null}
    </aside>
  );
}

/** One chip of a choice; the state is written, not only colored. */
function Chip({ label, pressed, onClick }: { label: string; pressed: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-pressed={pressed}
      onClick={onClick}
      className={`h-8 min-w-11 rounded-full border px-2.5 text-[13px] font-medium ${pressed ? 'border-primary bg-primary-soft text-primary-strong' : 'border-border-input bg-surface text-text'}`}
    >
      {label}
    </button>
  );
}

/** New or edited request (RN-AGE-050): patient, professional or any, days, shift, limit date and note. The patient does not change. */
export function WaitlistRequestDialog({ professionals, request, onClose, onSaved }: { professionals: Professional[]; request: WaitlistRequest | null; onClose: () => void; onSaved: (message: string) => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const daysId = useId();
  const shiftId = useId();
  const [patient, setPatient] = useState<ChosenPatient | null>(null);
  const [professionalId, setProfessionalId] = useState(request?.professional_id ?? '');
  const [weekdays, setWeekdays] = useState<number[]>(request?.weekdays ?? []);
  const [shift, setShift] = useState<WaitlistShift>(request?.shift ?? 'any');
  const [until, setUntil] = useState(request?.until ?? '');
  const [note, setNote] = useState(request?.note ?? '');

  const save = useMutation({
    mutationFn: async () => {
      const body: WaitlistRequestInput = { professional_id: professionalId || null, weekdays: [...weekdays].sort(), shift, until: until || null, note: note.trim() || null };
      if (request === null) {
        await api.POST('/waitlist', { body: { ...body, patient_id: patient?.patient_id ?? null } });

        return `${patient?.name ?? 'O paciente'} entrou na lista de espera.`;
      }
      await api.PUT('/waitlist/{waitlistRequest}', { params: { path: { waitlistRequest: request.id } }, body: { ...body, version: request.version } });

      return `Pedido de ${request.patient_name ?? 'paciente'} atualizado.`;
    },
    onSuccess: async (message) => {
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
      onSaved(message);
    },
  });
  const fieldError = (field: string) => firstViolation(save.error, field);
  const fieldBound = isApiError(save.error) && save.error.violations.length > 0;

  return (
    <Modal
      title={request === null ? 'Novo pedido na lista de espera' : 'Editar pedido da lista de espera'}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={save.isPending} onClick={() => save.mutate()}>
            {request === null ? 'Adicionar à lista' : 'Salvar pedido'}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {save.isError && !fieldBound ? <ErrorBox title={errorText(save.error)} /> : null}
        {request === null ? (
          <PatientPicker patient={patient} onPatient={setPatient} error={fieldError('patient_id')} />
        ) : (
          <div className="flex flex-col gap-1">
            <span className="text-[15px] font-semibold">Paciente</span>
            <span className="text-sm">{request.patient_name}</span>
          </div>
        )}
        <label className="flex flex-col gap-1.5">
          <span className="text-[13px] font-medium">Profissional</span>
          <select value={professionalId} onChange={(event) => setProfessionalId(event.target.value)} aria-invalid={fieldError('professional_id') ? true : undefined} className="h-11 rounded-control border border-border-input bg-surface px-2.5 text-sm wide:h-10">
            <option value="">Qualquer profissional</option>
            {professionals.map((item) => (
              <option key={item.user_id} value={item.user_id}>
                {item.name}
              </option>
            ))}
          </select>
          {fieldError('professional_id') ? <span className="text-[13px] font-medium text-danger">{fieldError('professional_id')}</span> : null}
        </label>
        <div role="group" aria-labelledby={daysId} className="flex flex-col gap-1.5">
          <span id={daysId} className="text-[13px] font-medium">
            Dias preferidos <span className="font-normal text-text-muted">(opcional; nenhum = qualquer dia)</span>
          </span>
          <div className="flex flex-wrap gap-1.5">
            {SHORT_WEEKDAYS.map((label, index) => {
              const value = index + 1;
              const on = weekdays.includes(value);

              return <Chip key={label} label={label} pressed={on} onClick={() => setWeekdays(on ? weekdays.filter((item) => item !== value) : [...weekdays, value])} />;
            })}
          </div>
          {fieldError('weekdays') ? <span className="text-[13px] font-medium text-danger">{fieldError('weekdays')}</span> : null}
        </div>
        <div role="group" aria-labelledby={shiftId} className="flex flex-col gap-1.5">
          <span id={shiftId} className="text-[13px] font-medium">
            Turno
          </span>
          <div className="flex flex-wrap gap-1.5">
            {SHIFTS.map((item) => (
              <Chip key={item.value} label={item.label} pressed={shift === item.value} onClick={() => setShift(item.value)} />
            ))}
          </div>
          {fieldError('shift') ? <span className="text-[13px] font-medium text-danger">{fieldError('shift')}</span> : null}
        </div>
        <Field label="Data limite (opcional)" type="date" value={until} onChange={(event) => setUntil(event.target.value)} hint="Depois dela, o pedido sai da lista." error={fieldError('until')} className="max-w-[220px]" />
        <NoteField value={note} onChange={setNote} error={fieldError('note')} />
      </div>
    </Modal>
  );
}
