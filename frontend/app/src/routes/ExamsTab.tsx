import type { ExamFile, ExamRequest, Patient } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type DragEvent } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi, type AppApi } from '../api';
import { EXAM_STORAGE_KEY, examRequestsKey, useExamGroups, useExamStorage } from '../clinical';
import { openPdf } from '../documents';
import { fileForm, formatBytes, uploadError } from '../files';
import { fieldErrors } from '../forms';
import { useProfessionals } from '../patients';
import { errorText } from './PatientsPage';
import { Icon } from './brand';
import { SelectField } from './userParts';

/** 50 MB per file (RN-PRO-031): checked here too, so a big file is not sent in vain. */
export const EXAM_FILE_MAX_BYTES = 50 * 1024 * 1024;

const NOTE_MAX = 1000;
const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;
const textArea = 'w-full resize-y rounded-[10px] border bg-surface px-3 py-2.5 text-sm leading-normal text-text outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

const TILES: Record<ExamFile['type'], { label: string; name: string; className: string }> = {
  jpeg: { label: 'JPEG', name: 'JPEG', className: 'bg-primary-soft text-primary-strong' },
  png: { label: 'PNG', name: 'PNG', className: 'bg-primary-soft text-primary-strong' },
  heic: { label: 'HEIC', name: 'HEIC', className: 'bg-primary-soft text-primary-strong' },
  pdf: { label: 'PDF', name: 'PDF', className: 'bg-[#FDF1E6] text-[#8A4B0F]' },
  dicom: { label: 'DCM', name: 'DICOM', className: 'bg-[#EEF0FA] text-[#3A3F8F]' },
};

/** Opens a file by a fresh link of 5 minutes (ADR-0017 §3): JPEG, PNG and PDF show in a tab; HEIC and DICOM download. */
async function openFile(api: AppApi, file: ExamFile): Promise<void> {
  const target = window.open('about:blank', '_blank');

  try {
    const { data } = await api.GET('/exam-files/{file}/link', { params: { path: { file: file.id } } });
    if (data === undefined) throw new Error('Resposta vazia do link do arquivo.');

    if (target === null) {
      window.location.assign(data.data.url);
    } else {
      target.location.href = data.data.url;
    }
  } catch (error) {
    target?.close();
    throw error;
  }
}

/** The miniature of a JPEG or PNG is the original itself, shown small (D-078). */
function Thumbnail({ file }: { file: ExamFile }) {
  const api = useApi();
  const link = useQuery({
    queryKey: ['exam-file-link', file.id],
    staleTime: 4 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.GET('/exam-files/{file}/link', { params: { path: { file: file.id } } });
      if (data === undefined) throw new Error('Resposta vazia do link do arquivo.');

      return data.data.url;
    },
  });

  return link.data === undefined ? (
    <span aria-hidden="true" className={`flex size-[42px] shrink-0 items-center justify-center rounded-[10px] text-[10.5px] font-bold tracking-[0.04em] ${TILES[file.type].className}`}>
      {TILES[file.type].label}
    </span>
  ) : (
    <img src={link.data} alt="" className="size-[42px] shrink-0 rounded-[10px] border border-[#E3EAEE] object-cover" />
  );
}

/** "Armazenamento da clínica: 1,2 GB de 5 GB", with the bar (RN-PRO-034); only what is used when the plan has no limit (RN-ASS-004). */
function StorageMeter() {
  const storage = useExamStorage();

  if (storage.data === undefined) return null;

  const { used_bytes: used, limit_bytes: limit } = storage.data;

  if (limit === null) {
    return (
      <span className="flex min-w-[220px] justify-between gap-2.5 text-[12.5px] text-text-muted">
        Armazenamento da clínica
        <b className="text-text">{formatBytes(used)}, sem limite</b>
      </span>
    );
  }

  const percent = Math.min(100, Math.round((used / limit) * 100));
  const full = used >= limit;

  return (
    <div className="flex min-w-[220px] flex-col gap-1">
      <span className="flex justify-between gap-2.5 text-[12.5px] text-text-muted">
        <span id="ex-cota">Armazenamento da clínica</span>
        <b className={full ? 'text-danger' : 'text-text'}>
          {formatBytes(used)} de {storage.data.limit}
          {full ? ' · limite atingido' : ''}
        </b>
      </span>
      <span role="progressbar" aria-labelledby="ex-cota" aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent} className="block h-2 overflow-hidden rounded-full bg-[#EEF2F5]">
        <i className={`block h-full rounded-full ${full ? 'bg-danger' : 'bg-primary'}`} style={{ width: `${percent}%` }} />
      </span>
    </div>
  );
}

/** A new exam request (prototype Exames, "Nova solicitação"; RN-PRO-021, D-074). */
function NewRequestForm({ patientId, today, defaultRequester, onDone }: { patientId: string; today: string; defaultRequester: string; onDone: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const groups = useExamGroups();
  const professionals = useProfessionals();
  const [requester, setRequester] = useState(defaultRequester);
  const [date, setDate] = useState(today);
  const [chosen, setChosen] = useState<string[]>([]);
  const [note, setNote] = useState('');
  const save = useMutation({
    mutationFn: async () => {
      await api.POST('/patients/{patient}/exam-requests', {
        params: { path: { patient: patientId } },
        body: { requester_id: requester === '' ? null : requester, date, exam_ids: chosen, note: note.trim() === '' ? null : note },
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: examRequestsKey(patientId) });
      onDone();
    },
  });
  const errors = fieldErrors(save.error);
  const examError = Object.entries(errors)
    .filter(([field]) => field === 'exam_ids' || field.startsWith('exam_ids.'))
    .map(([, message]) => message)[0];
  const activeGroups = (groups.data ?? []).map((group) => ({ ...group, exams: group.exams.filter((exam) => exam.active) })).filter((group) => group.exams.length > 0);
  const toggle = (examId: string) => setChosen(chosen.includes(examId) ? chosen.filter((other) => other !== examId) : [...chosen, examId]);

  return (
    <form
      aria-labelledby={`${id}-title`}
      onSubmit={(event) => {
        event.preventDefault();
        save.mutate();
      }}
      className="flex flex-col gap-4 border-b border-[#EEF2F5] bg-[#FAFCFD] px-5 py-[18px]"
    >
      <h2 id={`${id}-title`} className="m-0 text-base font-semibold">
        Nova solicitação de exames
      </h2>
      {save.isError && Object.keys(errors).length === 0 ? <ErrorBox title={errorText(save.error)} /> : null}
      <div className="flex flex-wrap gap-3">
        <SelectField label="Profissional solicitante" value={requester} onChange={setRequester} error={errors['requester_id']} className="min-w-[240px] flex-[1_1_300px]">
          <option value="">Escolha o profissional</option>
          {(professionals.data ?? []).map((professional) => (
            <option key={professional.user_id} value={professional.user_id}>
              {professional.name}
            </option>
          ))}
        </SelectField>
        <Field label="Data" type="date" max={today} value={date} onChange={(event) => setDate(event.target.value)} error={errors['date']} className="w-[190px]" />
      </div>
      <fieldset className="m-0 flex flex-col gap-3 border-0 p-0" aria-describedby={examError ? `${id}-exams-error` : undefined}>
        <legend className="mb-2 flex items-center gap-2 p-0 text-[13px] font-medium">
          Exames
          <Tag tone={chosen.length > 0 ? 'primary' : examError ? 'danger' : 'neutral'}>{chosen.length === 0 ? 'Nenhum escolhido' : chosen.length === 1 ? '1 escolhido' : `${chosen.length} escolhidos`}</Tag>
        </legend>
        {groups.isPending ? (
          <p role="status" className="m-0 text-sm text-text-muted">
            Carregando…
          </p>
        ) : activeGroups.length === 0 ? (
          <p className="m-0 text-sm text-text-muted">Nenhum exame ativo no catálogo. Cadastre os exames em Configurações › Modelos do prontuário.</p>
        ) : (
          <div className="flex flex-wrap gap-[18px]">
            {activeGroups.map((group) => (
              <div key={group.id} role="group" aria-label={group.name} className="flex flex-[1_1_260px] flex-col gap-2">
                <span className="text-xs font-semibold uppercase tracking-[0.06em] text-text-muted">{group.name}</span>
                {group.exams.map((exam) => {
                  const on = chosen.includes(exam.id);

                  return (
                    <label key={exam.id} className={`flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-3 text-sm focus-within:outline focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary ${on ? 'border-2 border-primary bg-[#F2F8F9] font-semibold' : `border ${examError ? 'border-danger' : 'border-[#D9E1E6]'} bg-surface`}`}>
                      <input type="checkbox" checked={on} onChange={() => toggle(exam.id)} className="size-4 accent-primary" />
                      {exam.name}
                    </label>
                  );
                })}
              </div>
            ))}
          </div>
        )}
        {examError ? (
          <span id={`${id}-exams-error`} className="text-[13px] text-danger">
            {examError}
          </span>
        ) : null}
        <span className="text-[12.5px] text-text-muted">Exames inativos no catálogo não aparecem aqui. O nome do exame fica guardado como está hoje, mesmo que o catálogo mude depois.</span>
      </fieldset>
      <div className="flex flex-col gap-1">
        <label htmlFor={`${id}-note`} className="text-[13px] font-medium">
          Observação <span className="font-normal text-text-muted">(opcional)</span>
        </label>
        <textarea
          id={`${id}-note`}
          rows={3}
          value={note}
          onChange={(event) => setNote(event.target.value)}
          aria-invalid={errors['note'] ? true : undefined}
          aria-describedby={`${id}-note-hint`}
          className={`${textArea} ${errors['note'] ? 'border-danger' : 'border-border-input'}`}
        />
        <span id={`${id}-note-hint`} className="text-xs text-text-muted">
          {note.length.toLocaleString('pt-BR')} / {NOTE_MAX.toLocaleString('pt-BR')} caracteres
        </span>
        {errors['note'] ? <span className="text-[13px] text-danger">{errors['note']}</span> : null}
      </div>
      <div className="flex flex-wrap items-center justify-end gap-2">
        <Button variant="secondary" onClick={onDone}>
          Cancelar
        </Button>
        <Button type="submit" busy={save.isPending}>
          Salvar solicitação
        </Button>
      </div>
    </form>
  );
}

interface Refusal {
  name: string;
  size: number;
  message: string;
}

/**
 * Sends result files one by one (ADR-0017 §2): each has its own answer, and a
 * refusal does not stop the others. Over 50 MB is refused here, unsent.
 */
function UploadArea({ request, patientId }: { request: ExamRequest; patientId: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const [busy, setBusy] = useState(false);
  const [refusals, setRefusals] = useState<Refusal[]>([]);
  const [dragging, setDragging] = useState(false);

  const send = async (files: File[]) => {
    if (files.length === 0 || busy) return;
    setBusy(true);
    const refused: Refusal[] = [];

    for (const file of files) {
      if (file.size > EXAM_FILE_MAX_BYTES) {
        refused.push({ name: file.name, size: file.size, message: 'passa do limite de 50 MB por arquivo.' });
        continue;
      }

      try {
        await api.POST('/exam-requests/{request}/files', { params: { path: { request: request.id } }, body: fileForm(file) });
      } catch (error) {
        refused.push({ name: file.name, size: file.size, message: uploadError(error) });
      }
    }

    setRefusals(refused);
    setBusy(false);
    await Promise.all([queryClient.invalidateQueries({ queryKey: examRequestsKey(patientId) }), queryClient.invalidateQueries({ queryKey: EXAM_STORAGE_KEY })]);
  };

  return (
    <div className="flex flex-col gap-2 px-5 pb-4">
      {refusals.length > 0 ? (
        <div role="alert" className="flex flex-col gap-2.5 rounded-xl border border-danger-soft bg-danger-soft px-3.5 py-3 text-sm text-danger-strong">
          <b className="font-semibold">{refusals.length === 1 ? '1 arquivo não foi enviado.' : `${refusals.length} arquivos não foram enviados.`}</b>
          <ul className="m-0 flex list-none flex-col gap-2 p-0">
            {refusals.map((refusal) => (
              <li key={refusal.name} className="rounded-[10px] border border-[#F3B8B2] bg-surface px-3 py-2.5 text-[13.5px] leading-normal">
                <b>{refusal.name}</b> ({formatBytes(refusal.size)}): {refusal.message}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
      <label
        htmlFor={id}
        onDragOver={(event: DragEvent) => {
          event.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event: DragEvent) => {
          event.preventDefault();
          setDragging(false);
          void send(Array.from(event.dataTransfer.files));
        }}
        className={`flex cursor-pointer flex-col items-center gap-1.5 rounded-[14px] border-2 border-dashed px-4 py-5 text-center ${dragging ? 'border-primary bg-primary-soft' : 'border-[#9CC9D1] bg-[#F7FBFC]'}`}
      >
        <span className="text-[15px] font-semibold text-primary-strong">{busy ? 'Enviando…' : 'Enviar arquivos de resultado'}</span>
        <span className="text-[13px] text-text-muted">Arraste aqui ou clique para escolher. JPEG, PNG, HEIC, PDF ou DICOM, até 50 MB cada. O original é guardado sem perda.</span>
      </label>
      <input
        id={id}
        type="file"
        multiple
        disabled={busy}
        accept="image/jpeg,image/png,image/heic,.heic,application/pdf,application/dicom,.dcm"
        className="sr-only"
        onChange={(event) => {
          const files = Array.from(event.target.files ?? []);
          event.target.value = '';
          void send(files);
        }}
      />
    </div>
  );
}

function FileRow({ file, canWrite, timeZone, onRemove }: { file: ExamFile; canWrite: boolean; timeZone: string; onRemove: () => void }) {
  const api = useApi();
  const open = useMutation({ mutationFn: () => openFile(api, file) });
  const tile = TILES[file.type];
  const inline = file.previewable || file.type === 'pdf';

  return (
    <li className="flex flex-col gap-2 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2.5">
        {file.previewable ? (
          <Thumbnail file={file} />
        ) : (
          <span aria-hidden="true" className={`flex size-[42px] shrink-0 items-center justify-center rounded-[10px] text-[10.5px] font-bold tracking-[0.04em] ${tile.className}`}>
            {tile.label}
          </span>
        )}
        <div className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
          <b className="break-all text-[14.5px] font-semibold">{file.name}</b>
          <span className="text-[13px] text-text-muted">
            {tile.name} · {formatBytes(file.size_bytes)} · enviado em {instantText(file.uploaded_at, timeZone)}
            {file.uploaded_by_name ? ` por ${file.uploaded_by_name}` : ''}
          </span>
        </div>
        <span className="flex gap-2">
          <Button variant="secondary" className={small} aria-label={`${inline ? 'Abrir' : 'Baixar'} ${file.name}`} busy={open.isPending} onClick={() => open.mutate()}>
            {inline ? 'Abrir' : 'Baixar'}
          </Button>
          {canWrite && file.may_remove ? (
            <Button variant="secondary" className={dangerSmall} aria-label={`Remover ${file.name}`} onClick={onRemove}>
              Remover
            </Button>
          ) : null}
        </span>
      </div>
      {open.isError ? <ErrorBox title={errorText(open.error)} /> : null}
    </li>
  );
}

function RemoveFileDialog({ file, patientId, onClose }: { file: ExamFile; patientId: string; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/exam-files/{file}', { params: { path: { file: file.id } } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: examRequestsKey(patientId) });
      onClose();
    },
  });

  return (
    <Modal
      alert
      title={`Remover ${file.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Manter
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Remover
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">O arquivo sai da lista, mas fica guardado pelo prazo legal e a remoção fica na auditoria.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

function RemoveRequestDialog({ request, onClose }: { request: ExamRequest; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/exam-requests/{request}', { params: { path: { request: request.id } }, body: { version: request.version } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: examRequestsKey(request.patient_id) });
      onClose();
    },
  });

  return (
    <Modal
      alert
      title="Excluir esta solicitação?"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Excluir solicitação
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Ela ainda não tem resultados e sai da ficha. A exclusão fica na auditoria.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

function AnnulRequestDialog({ request, onClose }: { request: ExamRequest; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');
  const annul = useMutation({
    mutationFn: async () => {
      await api.POST('/exam-requests/{request}/annul', { params: { path: { request: request.id } }, body: { version: request.version, reason } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: examRequestsKey(request.patient_id) });
      onClose();
    },
  });
  const errors = fieldErrors(annul.error);

  return (
    <Modal
      alert
      title="Anular esta solicitação?"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={annul.isPending} onClick={() => annul.mutate()}>
            Anular solicitação
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Ela já tem resultados, então não é apagada: fica como "anulada" na ficha, com os arquivos e o motivo.</p>
        <Field label="Motivo" value={reason} onChange={(event) => setReason(event.target.value)} error={errors['reason']} />
        {annul.isError && errors['reason'] === undefined ? <ErrorBox title={errorText(annul.error)} /> : null}
      </div>
    </Modal>
  );
}

function RequestCard({ request, canWrite, timeZone }: { request: ExamRequest; canWrite: boolean; timeZone: string }) {
  const [dialog, setDialog] = useState<'remove' | 'annul' | null>(null);
  const [removingFile, setRemovingFile] = useState<ExamFile | null>(null);
  const api = useApi();
  const print = useMutation({
    mutationFn: () =>
      openPdf(async () => {
        const { data } = await api.GET('/exam-requests/{request}/pdf', { params: { path: { request: request.id } }, parseAs: 'blob' });

        return data;
      }),
  });
  const annulled = request.annulled;
  const headingId = `sol-${request.id}`;
  const results = request.files.length;

  return (
    <li aria-labelledby={headingId} className="flex flex-col border-b border-[#EEF2F5] last:border-b-0">
      <div className="flex flex-wrap items-start justify-between gap-3 px-5 pb-3 pt-4">
        <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
          <span className="flex flex-wrap items-center gap-2">
            <h3 id={headingId} className="m-0 text-base font-semibold">
              Solicitação de {shortDate(request.date)}
            </h3>
            {annulled ? <Tag tone="danger">Anulada</Tag> : <Tag tone={results > 0 ? 'primary' : 'neutral'}>{results === 0 ? 'Sem resultados' : results === 1 ? '1 resultado' : `${results} resultados`}</Tag>}
          </span>
          <span className="text-[13px] text-text-muted">Solicitada por {request.requester_name ?? 'profissional que não atende mais'}</span>
          <ul aria-label="Exames pedidos" className="m-0 flex list-none flex-wrap gap-2 p-0">
            {request.exams.map((exam) => (
              <li key={exam.id} className="inline-flex min-h-[30px] items-center rounded-full border border-[#CFE3E7] bg-[#F2F8F9] px-3 text-[13.5px] font-medium text-primary-strong">
                {exam.name}
              </li>
            ))}
          </ul>
          {request.note ? <span className="whitespace-pre-line text-[13.5px] text-neutral-strong">Observação: {request.note}</span> : null}
          {annulled ? (
            <span className="text-[13px] text-danger-strong">
              Anulada em {instantText(annulled.at, timeZone)}
              {annulled.by_name ? ` por ${annulled.by_name}` : ''}. Motivo: {annulled.reason}
            </span>
          ) : null}
        </div>
        {annulled === null || (canWrite && (request.may_remove || request.may_annul)) ? (
          <span className="flex flex-wrap gap-2">
            {annulled === null ? (
              <Button variant="secondary" className={small} busy={print.isPending} onClick={() => print.mutate()}>
                Imprimir (PDF)
              </Button>
            ) : null}
            {canWrite && request.may_remove ? (
              <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('remove')}>
                Excluir
              </Button>
            ) : null}
            {canWrite && request.may_annul ? (
              <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('annul')}>
                Anular
              </Button>
            ) : null}
          </span>
        ) : null}
      </div>
      {print.isError ? (
        <div className="px-5 pb-3">
          <ErrorBox title={errorText(print.error)} />
        </div>
      ) : null}
      {results > 0 ? (
        <ul aria-label={`Resultados da solicitação de ${shortDate(request.date)}`} className="m-0 list-none border-t border-[#EEF2F5] p-0">
          {request.files.map((file) => (
            <FileRow key={file.id} file={file} canWrite={canWrite} timeZone={timeZone} onRemove={() => setRemovingFile(file)} />
          ))}
        </ul>
      ) : null}
      {canWrite && annulled === null ? <UploadArea request={request} patientId={request.patient_id} /> : null}
      {dialog === 'remove' ? <RemoveRequestDialog request={request} onClose={() => setDialog(null)} /> : null}
      {dialog === 'annul' ? <AnnulRequestDialog request={request} onClose={() => setDialog(null)} /> : null}
      {removingFile ? <RemoveFileDialog file={removingFile} patientId={request.patient_id} onClose={() => setRemovingFile(null)} /> : null}
    </li>
  );
}

/**
 * The tab Exames of the patient record (prototypes FichaPaciente and Exames;
 * RN-PRO-021 to 034, D-082): the requests with their result files, newest
 * first, the clinic's storage, a new request and the sending of results, with
 * clinical.write. Files open by a link of 5 minutes.
 */
export function ExamsTab({ patient, canWrite, timeZone, today, defaultRequester }: { patient: Patient; canWrite: boolean; timeZone: string; today: string; defaultRequester: string }) {
  const api = useApi();
  const [creating, setCreating] = useState(false);
  const requests = useQuery({
    queryKey: examRequestsKey(patient.patient_id),
    queryFn: async (): Promise<ExamRequest[]> => {
      const { data } = await api.GET('/patients/{patient}/exam-requests', { params: { path: { patient: patient.patient_id } } });
      if (data === undefined) throw new Error('Resposta vazia das solicitações.');

      return data.data;
    },
  });

  return (
    <div className="flex flex-col">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-4">
        <StorageMeter />
        {canWrite && !creating ? (
          <Button onClick={() => setCreating(true)}>
            <Icon path="M12 5v14M5 12h14" size={16} />
            Nova solicitação
          </Button>
        ) : null}
      </div>
      {creating ? <NewRequestForm patientId={patient.patient_id} today={today} defaultRequester={defaultRequester} onDone={() => setCreating(false)} /> : null}
      {requests.isPending ? (
        <p role="status" className="m-0 px-5 py-[18px] text-text-muted">
          Carregando…
        </p>
      ) : requests.isError ? (
        <div className="px-5 py-[18px]">
          <ErrorBox title={errorText(requests.error)} />
        </div>
      ) : requests.data.length === 0 ? (
        <p className="m-0 px-5 py-7 text-center text-sm text-text-muted">Nenhuma solicitação de exames ainda.</p>
      ) : (
        <ul aria-label="Solicitações de exames" className="m-0 list-none p-0">
          {requests.data.map((request) => (
            <RequestCard key={request.id} request={request} canWrite={canWrite} timeZone={timeZone} />
          ))}
        </ul>
      )}
      <span className="flex items-center gap-2 border-t border-[#EEF2F5] bg-[#FAFCFD] px-5 py-3 text-[12.5px] text-text-muted">
        Os arquivos abrem por um link temporário, válido por 5 minutos, só para quem pode ver o prontuário.
      </span>
    </div>
  );
}
