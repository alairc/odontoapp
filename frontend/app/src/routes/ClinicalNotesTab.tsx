import type { ClinicalNote, NoteAppointment } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi } from '../api';
import { appendLine, CLINICAL_TEXT_MAX, clinicalNotesKey, count, useNoteTemplates } from '../clinical';
import { fieldErrors } from '../forms';
import { errorText } from './PatientsPage';

const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'] as const;

const textArea = 'w-full resize-y rounded-[10px] border bg-surface px-3 py-2.5 text-sm leading-normal text-text outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

interface Clock {
  timeZone: string;
  now: Date;
}

/** "10:00–11:00" of an appointment, on the clinic's clock. */
function timeRange(appointment: NoteAppointment, timeZone: string): string {
  const time = (iso: string) => new Intl.DateTimeFormat('pt-BR', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(iso));

  return `${time(appointment.starts_at)}–${time(appointment.ends_at)}`;
}

function TextBox({ id, label, value, onChange, error, rows = 4, hint }: { id: string; label: string; value: string; onChange: (value: string) => void; error?: string | undefined; rows?: number; hint?: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-[13px] font-medium">
        {label}
      </label>
      <textarea
        id={id}
        rows={rows}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : `${id}-hint`}
        className={`${textArea} ${error ? 'border-danger' : 'border-border-input'}`}
      />
      <span id={`${id}-hint`} className="text-xs text-text-muted">
        {count(value.length)} / {count(CLINICAL_TEXT_MAX)} caracteres{hint ? <> · {hint}</> : null}
      </span>
      {error ? (
        <span id={`${id}-error`} className="text-[13px] text-danger">
          {error}
        </span>
      ) : null}
    </div>
  );
}

/** Phrases of the clinic's templates: a category opens its phrases; a phrase goes to the end of the text (RN-PRO-003). */
function TemplatePicker({ onPick }: { onPick: (phrase: string) => void }) {
  const templates = useNoteTemplates();
  const [open, setOpen] = useState<string | null>(null);
  const categories = (templates.data ?? []).filter((category) => category.phrases.length > 0);

  if (categories.length === 0) return null;
  const current = categories.find((category) => category.id === open);

  return (
    <div className="flex flex-col gap-2">
      <div role="group" aria-label="Modelos" className="flex flex-wrap items-center gap-1.5">
        <span className="mr-1 text-[13px] font-medium">Modelos:</span>
        {categories.map((category) => (
          <button
            key={category.id}
            type="button"
            aria-pressed={open === category.id}
            onClick={() => setOpen(open === category.id ? null : category.id)}
            className={`h-8 rounded-full border px-3 text-[13px] font-medium ${open === category.id ? 'border-primary bg-primary-soft text-primary-strong' : 'border-border-input bg-surface text-text hover:bg-background'}`}
          >
            {category.name}
          </button>
        ))}
      </div>
      {current ? (
        <ul aria-label={`Frases de ${current.name}`} className="m-0 flex list-none flex-wrap gap-1.5 rounded-xl bg-background p-2.5">
          {current.phrases.map((phrase, index) => (
            <li key={`${index}-${phrase}`}>
              <button type="button" onClick={() => onPick(phrase)} className="rounded-lg border border-[#D9E1E6] bg-surface px-2.5 py-1.5 text-left text-[13px] hover:border-primary">
                + {phrase}
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

/** New evolution (prototype FichaPaciente): day, appointment of the day (RN-PRO-006), templates and text (RN-PRO-001, 002). */
function NewNoteForm({ patientId, clock, today }: { patientId: string; clock: Clock; today: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const [date, setDate] = useState(today);
  const [appointmentId, setAppointmentId] = useState('');
  const [text, setText] = useState('');
  const [saved, setSaved] = useState(false);
  const appointments = useQuery({
    queryKey: [...clinicalNotesKey(patientId), 'appointments', date],
    enabled: /^\d{4}-\d{2}-\d{2}$/.test(date) && date <= today,
    queryFn: async () => {
      const { data } = await api.GET('/patients/{patient}/clinical-notes/appointments', { params: { path: { patient: patientId }, query: { date } } });
      if (data === undefined) throw new Error('Resposta vazia dos agendamentos.');

      return data.data;
    },
  });
  const record = useMutation({
    mutationFn: async () => {
      await api.POST('/patients/{patient}/clinical-notes', { params: { path: { patient: patientId } }, body: { date, text, appointment_id: appointmentId === '' ? null : appointmentId } });
    },
    onSuccess: async () => {
      setText('');
      setAppointmentId('');
      setSaved(true);
      await queryClient.invalidateQueries({ queryKey: clinicalNotesKey(patientId) });
    },
  });
  const errors = fieldErrors(record.error);
  const options = appointments.data ?? [];

  return (
    <form
      aria-labelledby={`${id}-title`}
      onSubmit={(event) => {
        event.preventDefault();
        setSaved(false);
        record.mutate();
      }}
      className="flex flex-col gap-3 border-b border-[#EEF2F5] bg-[#FAFCFD] px-5 py-[18px]"
    >
      <h2 id={`${id}-title`} className="m-0 text-base font-semibold">
        Nova evolução
      </h2>
      <div className="flex flex-wrap gap-3">
        <Field
          label="Data do atendimento"
          type="date"
          max={today}
          value={date}
          onChange={(event) => {
            setDate(event.target.value);
            setAppointmentId('');
          }}
          error={errors['date']}
          className="w-[190px]"
        />
        <div className="flex min-w-[240px] flex-[1_1_260px] flex-col gap-1">
          <label htmlFor={`${id}-appointment`} className="text-[13px] font-medium">
            Agendamento <span className="font-normal text-text-muted">(opcional)</span>
          </label>
          <select
            id={`${id}-appointment`}
            value={appointmentId}
            onChange={(event) => setAppointmentId(event.target.value)}
            aria-invalid={errors['appointment_id'] ? true : undefined}
            className={`h-11 rounded-control border bg-surface px-2.5 text-[15px] wide:h-10 ${errors['appointment_id'] ? 'border-danger' : 'border-border-input'}`}
          >
            <option value="">{options.length === 0 ? 'Nenhum agendamento neste dia' : 'Nenhum'}</option>
            {options.map((appointment) => (
              <option key={appointment.id} value={appointment.id}>
                {timeRange(appointment, clock.timeZone)} · {appointment.professional_name ?? 'Profissional que não atende mais'}
              </option>
            ))}
          </select>
          {errors['appointment_id'] ? <span className="text-[13px] text-danger">{errors['appointment_id']}</span> : null}
        </div>
      </div>
      <TemplatePicker onPick={(phrase) => setText((current) => appendLine(current, phrase))} />
      <TextBox id={`${id}-text`} label="Texto da evolução" value={text} onChange={setText} error={errors['text']} rows={4} hint="você pode corrigir até 24 h depois de salvar" />
      {record.isError && Object.keys(errors).length === 0 ? <ErrorBox title={errorText(record.error)} /> : null}
      <div className="flex flex-wrap items-center justify-end gap-3">
        {saved ? (
          <span role="status" className="mr-auto text-[13px] font-medium text-success-strong">
            Evolução salva.
          </span>
        ) : null}
        <Button type="submit" busy={record.isPending}>
          Salvar evolução
        </Button>
      </div>
    </form>
  );
}

/** What a note says about itself: editable until, closed, corrected, annulled. */
function statusTag(note: ClinicalNote, clock: Clock): ReactNode {
  if (note.annulled) return <Tag tone="neutral">Anulada</Tag>;
  const corrected = note.versions.length === 0 ? '' : note.versions.length === 1 ? ' · corrigida 1 vez' : ` · corrigida ${note.versions.length} vezes`;
  if (new Date(note.editable_until) > clock.now) return <Tag tone="primary">{`Corrigível até ${instantText(note.editable_until, clock.timeZone)}${corrected}`}</Tag>;

  return <Tag tone="neutral">{`Fechada para edição${corrected}`}</Tag>;
}

function Versions({ note, clock }: { note: ClinicalNote; clock: Clock }) {
  return (
    <section aria-label="Versões" className="flex flex-col gap-2 rounded-xl border border-[#E3EAEE] bg-[#FAFCFD] p-3">
      <span className="text-[13px] text-text-muted">Cada correção feita nas primeiras 24 h gerou uma versão. As anteriores ficam guardadas.</span>
      <ol className="m-0 flex list-none flex-col gap-2 p-0">
        <li className="flex flex-col gap-0.5 rounded-lg bg-surface p-2.5">
          <b className="text-[13.5px]">Versão {note.versions.length + 1} (atual)</b>
          <span className="max-w-[90ch] whitespace-pre-line text-sm">{note.text}</span>
        </li>
        {[...note.versions].reverse().map((version) => (
          <li key={version.number} className="flex flex-col gap-0.5 rounded-lg bg-surface p-2.5">
            <b className="text-[13.5px]">
              Versão {version.number}
              {version.date ? ` · atendimento em ${shortDate(version.date)}` : ''}
            </b>
            <span className="text-[12.5px] text-text-muted">
              Substituída em {instantText(version.replaced_at, clock.timeZone)} por {version.replaced_by_name ?? 'usuário removido'} · motivo: {version.reason}
            </span>
            <span className="max-w-[90ch] whitespace-pre-line text-sm text-text-muted">{version.text}</span>
          </li>
        ))}
      </ol>
    </section>
  );
}

/** Correction by the author within 24 hours, with a reason (RN-PRO-004). */
function CorrectForm({ note, onDone, today }: { note: ClinicalNote; onDone: () => void; today: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const [text, setText] = useState(note.text);
  const [date, setDate] = useState(note.date ?? '');
  const [reason, setReason] = useState('');
  const correct = useMutation({
    mutationFn: async () => {
      await api.PUT('/clinical-notes/{note}', { params: { path: { note: note.id } }, body: { version: note.version, date: note.kind === 'evolution' ? date : null, text, reason } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: clinicalNotesKey(note.patient_id) });
      onDone();
    },
  });
  const errors = fieldErrors(correct.error);

  return (
    <form
      aria-label={note.kind === 'evolution' ? 'Corrigir evolução' : 'Corrigir adendo'}
      onSubmit={(event) => {
        event.preventDefault();
        correct.mutate();
      }}
      className="flex flex-col gap-3 rounded-xl border border-[#E3EAEE] p-3"
    >
      <span className="text-[13px] text-text-muted">A correção vira uma nova versão; o texto atual fica guardado, com a data e o motivo.</span>
      {note.kind === 'evolution' ? <Field label="Data do atendimento" type="date" max={today} value={date} onChange={(event) => setDate(event.target.value)} error={errors['date']} className="w-[190px]" /> : null}
      <TextBox id={`${id}-text`} label="Texto" value={text} onChange={setText} error={errors['text']} />
      <Field label="Motivo da correção" value={reason} onChange={(event) => setReason(event.target.value)} error={errors['reason']} placeholder="Ex.: faltou registrar a orientação de higiene" />
      {correct.isError && Object.keys(errors).length === 0 ? <ErrorBox title={errorText(correct.error)} /> : null}
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onDone}>
          Cancelar
        </Button>
        <Button type="submit" busy={correct.isPending}>
          Salvar correção
        </Button>
      </div>
    </form>
  );
}

/** Annulment with a reason, by the author or the titular (RN-PRO-005). */
function AnnulDialog({ note, onClose }: { note: ClinicalNote; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');
  const annul = useMutation({
    mutationFn: async () => {
      await api.POST('/clinical-notes/{note}/annul', { params: { path: { note: note.id } }, body: { version: note.version, reason } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: clinicalNotesKey(note.patient_id) });
      onClose();
    },
  });
  const errors = fieldErrors(annul.error);

  return (
    <Modal
      alert
      title={note.kind === 'evolution' ? 'Anular esta evolução?' : 'Anular este adendo?'}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={annul.isPending} onClick={() => annul.mutate()}>
            {note.kind === 'evolution' ? 'Anular evolução' : 'Anular adendo'}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Nada é apagado: {note.kind === 'evolution' ? 'ela continua' : 'ele continua'} na ficha como anulado, com o motivo, quem anulou e quando.</p>
        <Field label="Motivo" value={reason} onChange={(event) => setReason(event.target.value)} error={errors['reason']} />
        {annul.isError && Object.keys(errors).length === 0 ? <ErrorBox title={errorText(annul.error)} /> : null}
      </div>
    </Modal>
  );
}

/** Addendum under an evolution, by anyone with clinical.write, at any time (RN-PRO-007). */
function AddendumForm({ note, onDone }: { note: ClinicalNote; onDone: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const [text, setText] = useState('');
  const add = useMutation({
    mutationFn: async () => {
      await api.POST('/clinical-notes/{note}/addenda', { params: { path: { note: note.id } }, body: { text } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: clinicalNotesKey(note.patient_id) });
      onDone();
    },
  });
  const errors = fieldErrors(add.error);

  return (
    <form
      aria-label="Novo adendo"
      onSubmit={(event) => {
        event.preventDefault();
        add.mutate();
      }}
      className="flex flex-col gap-3 rounded-xl border border-[#E3EAEE] p-3"
    >
      <TextBox id={`${id}-text`} label="Texto do adendo" value={text} onChange={setText} error={errors['text']} rows={3} hint="o adendo aparece abaixo da evolução, com seu nome e a data" />
      {add.isError && Object.keys(errors).length === 0 ? <ErrorBox title={errorText(add.error)} /> : null}
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onDone}>
          Cancelar
        </Button>
        <Button type="submit" busy={add.isPending}>
          Salvar adendo
        </Button>
      </div>
    </form>
  );
}

type Mode = 'correct' | 'addendum' | 'versions' | null;

/** Text, author, status and the actions the API allows for one note. */
function NoteBody({ note, clock, today, children, onAnnul }: { note: ClinicalNote; clock: Clock; today: string; children?: ReactNode; onAnnul: (note: ClinicalNote) => void }) {
  const [mode, setMode] = useState<Mode>(null);
  const annulled = note.annulled !== null;
  const toggle = (next: Mode) => setMode(mode === next ? null : next);
  const addendum = note.kind === 'addendum';

  return (
    <div className="flex min-w-0 flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <span className={`text-[14.5px] font-semibold ${annulled ? 'text-text-muted' : ''}`}>{addendum ? `Adendo · ${note.author_name ?? 'Usuário removido'}` : (note.author_name ?? 'Usuário removido')}</span>
        {statusTag(note, clock)}
        {note.versions.length > 0 ? (
          <button type="button" aria-expanded={mode === 'versions'} onClick={() => toggle('versions')} className="border-0 bg-transparent p-0 text-[13px] font-medium text-primary">
            Ver versões
          </button>
        ) : null}
      </div>
      <p className={`m-0 max-w-[90ch] whitespace-pre-line text-sm leading-relaxed ${annulled ? 'text-[#666666] line-through' : ''}`}>{note.text}</p>
      <span className="text-[12.5px] text-text-muted">
        Registrada em {instantText(note.recorded_at, clock.timeZone)}
        {note.appointment ? ` · agendamento das ${instantText(note.appointment.starts_at, clock.timeZone).slice(-5)}` : ''}
      </span>
      {note.annulled ? (
        <span className="text-[13px] text-neutral-strong">
          Anulada em {instantText(note.annulled.at, clock.timeZone)} por {note.annulled.by_name ?? 'usuário removido'} · motivo: {note.annulled.reason}
        </span>
      ) : null}
      {mode === 'versions' ? <Versions note={note} clock={clock} /> : null}
      {children}
      {mode === 'correct' ? <CorrectForm note={note} today={today} onDone={() => setMode(null)} /> : null}
      {mode === 'addendum' ? <AddendumForm note={note} onDone={() => setMode(null)} /> : null}
      {note.may_correct || note.may_annul || note.may_add_addendum ? (
        <div className="flex flex-wrap gap-2">
          {note.may_add_addendum && mode !== 'addendum' ? (
            <Button variant="secondary" className="h-9 px-3 text-[13px]" onClick={() => setMode('addendum')}>
              + Adicionar adendo
            </Button>
          ) : null}
          {note.may_correct && mode !== 'correct' ? (
            <Button variant="secondary" className="h-9 px-3 text-[13px]" onClick={() => setMode('correct')}>
              Corrigir
            </Button>
          ) : null}
          {note.may_annul ? (
            <Button variant="secondary" className="h-9 border-[#E9B9B4] px-3 text-[13px] text-danger hover:bg-danger-soft" onClick={() => onAnnul(note)}>
              Anular
            </Button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function DateBadge({ iso, muted }: { iso: string; muted: boolean }) {
  return (
    <span aria-hidden="true" className={`flex w-12 shrink-0 flex-col items-center rounded-[10px] border py-1 ${muted ? 'border-[#E3EAEE] bg-[#F5F5F5] text-[#666666]' : 'border-[#BFDDE2] bg-primary-soft text-primary-strong'}`}>
      <b className="text-lg leading-tight">{iso.slice(8, 10)}</b>
      <span className="text-[11px] uppercase text-text-muted">{MONTHS[Number(iso.slice(5, 7)) - 1]}</span>
    </span>
  );
}

/**
 * Tab Evoluções of the patient record (prototypes FichaPaciente and
 * EvolucaoVersoes): the new evolution form for a Professional with
 * clinical.write (D-073), and the evolutions, newest first, each with its
 * addenda, versions and the actions the API allows (RN-PRO-001 to 007).
 */
export function ClinicalNotesTab({ patientId, canRecord, clock, today }: { patientId: string; canRecord: boolean; clock: Clock; today: string }) {
  const api = useApi();
  const [annulling, setAnnulling] = useState<ClinicalNote | null>(null);
  const notes = useQuery({
    queryKey: clinicalNotesKey(patientId),
    queryFn: async () => {
      const { data } = await api.GET('/patients/{patient}/clinical-notes', { params: { path: { patient: patientId } } });
      if (data === undefined) throw new Error('Resposta vazia das evoluções.');

      return data.data;
    },
  });

  return (
    <div role="tabpanel" aria-label="Evoluções" className="flex flex-col">
      {canRecord ? <NewNoteForm patientId={patientId} clock={clock} today={today} /> : null}
      {notes.isPending ? (
        <p role="status" className="m-0 px-5 py-4 text-text-muted">
          Carregando…
        </p>
      ) : notes.isError ? (
        <div className="p-5">
          <ErrorBox title={errorText(notes.error)} />
        </div>
      ) : notes.data.length === 0 ? (
        <p className="m-0 px-5 py-7 text-center text-sm text-text-muted">Nenhuma evolução registrada ainda.</p>
      ) : (
        <ol aria-label="Evoluções registradas" className="m-0 list-none p-0">
          {notes.data.map((note) => (
            <li key={note.id} aria-label={`Evolução de ${shortDate(note.date ?? '')}`} className="flex items-start gap-3.5 border-b border-[#EEF2F5] px-5 py-4 last:border-b-0">
              <DateBadge iso={note.date ?? ''} muted={note.annulled !== null} />
              <div className="min-w-0 flex-1">
                <NoteBody note={note} clock={clock} today={today} onAnnul={setAnnulling}>
                  {(note.addenda ?? []).length > 0 ? (
                    <ul aria-label="Adendos" className="m-0 flex list-none flex-col gap-2.5 border-l-2 border-[#E3EAEE] py-0 pl-4 pr-0">
                      {(note.addenda ?? []).map((addendum) => (
                        <li key={addendum.id} className="rounded-xl bg-background px-3.5 py-3">
                          <NoteBody note={addendum} clock={clock} today={today} onAnnul={setAnnulling} />
                        </li>
                      ))}
                    </ul>
                  ) : null}
                </NoteBody>
              </div>
            </li>
          ))}
        </ol>
      )}
      {annulling ? <AnnulDialog note={annulling} onClose={() => setAnnulling(null)} /> : null}
    </div>
  );
}
