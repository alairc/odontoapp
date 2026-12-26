import { isApiError, type Certificate, type CertificatePurpose } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag, type Tone } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi } from '../api';
import { certificatesKey, openPdf, useCertificates, usePrescriptions } from '../documents';
import { fieldErrors } from '../forms';
import { useProfessionals } from '../patients';
import { errorText } from './PatientsPage';
import { PrescriptionEditor, PrescriptionList, type PrescriptionEditing } from './PrescriptionsPanel';
import { SelectField } from './userParts';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

const PURPOSES: { value: CertificatePurpose; label: string }[] = [
  { value: 'work', label: 'Trabalho' },
  { value: 'school', label: 'Escola' },
  { value: 'other', label: 'Outra' },
];

const STATUS: Record<Certificate['status'], { label: string; tone: Tone }> = {
  draft: { label: 'Rascunho', tone: 'warning' },
  issued: { label: 'Emitido', tone: 'success' },
  annulled: { label: 'Anulado', tone: 'neutral' },
};

interface Draft {
  professional_id: string;
  date: string;
  start_time: string;
  end_time: string;
  leave_days: string;
  purpose: CertificatePurpose;
  other_purpose: string;
  cid: string;
  cid_consent: boolean;
}

function draftOf(certificate: Certificate): Draft {
  return {
    professional_id: certificate.professional_id,
    date: certificate.date,
    start_time: certificate.start_time ?? '',
    end_time: certificate.end_time ?? '',
    leave_days: String(certificate.leave_days),
    purpose: certificate.purpose,
    other_purpose: certificate.other_purpose ?? '',
    cid: certificate.cid ?? '',
    cid_consent: certificate.cid_consent !== null,
  };
}

const orNull = (value: string) => (value.trim() === '' ? null : value);

/**
 * A certificate in draft, new or edited (RN-PRO-043, D-085). No prototype for
 * the form: it follows "Nova solicitação de exames", as proposed and accepted
 * on 2026-12-25 (T-236). The text is fixed and comes from the server.
 */
function CertificateForm({ patientId, certificate, today, defaultProfessional, onDone }: { patientId: string; certificate: Certificate | null; today: string; defaultProfessional: string; onDone: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const professionals = useProfessionals();
  const [draft, setDraft] = useState<Draft>(
    certificate === null
      ? { professional_id: defaultProfessional, date: today, start_time: '', end_time: '', leave_days: '0', purpose: 'work', other_purpose: '', cid: '', cid_consent: false }
      : draftOf(certificate),
  );
  const set = (change: Partial<Draft>) => setDraft({ ...draft, ...change });
  const save = useMutation({
    mutationFn: async () => {
      const hasCid = draft.cid.trim() !== '';
      const days = Number.parseInt(draft.leave_days, 10);
      const body = {
        professional_id: orNull(draft.professional_id),
        date: draft.date,
        start_time: orNull(draft.start_time),
        end_time: orNull(draft.end_time),
        leave_days: Number.isNaN(days) ? 0 : days,
        purpose: draft.purpose,
        other_purpose: draft.purpose === 'other' ? orNull(draft.other_purpose) : null,
        cid: hasCid ? draft.cid.trim() : null,
        cid_consent: hasCid ? draft.cid_consent : null,
      };

      if (certificate === null) {
        await api.POST('/patients/{patient}/certificates', { params: { path: { patient: patientId } }, body });
      } else {
        await api.PUT('/certificates/{certificate}', { params: { path: { certificate: certificate.id } }, body: { ...body, version: certificate.version } });
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: certificatesKey(patientId) });
      onDone();
    },
  });
  const errors = fieldErrors(save.error);
  const general = save.isError && !(isApiError(save.error) && save.error.violations.length > 0) ? errorText(save.error) : null;
  const hasCid = draft.cid.trim() !== '';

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
        {certificate === null ? 'Novo atestado' : 'Editar atestado'}
      </h2>
      {general === null ? null : <ErrorBox title={general} />}
      <div className="flex flex-wrap gap-3">
        <SelectField label="Profissional" value={draft.professional_id} onChange={(professional_id) => set({ professional_id })} error={errors['professional_id']} className="min-w-[240px] flex-[1_1_300px]">
          <option value="">Escolha o profissional</option>
          {(professionals.data ?? []).map((professional) => (
            <option key={professional.user_id} value={professional.user_id}>
              {professional.name}
            </option>
          ))}
        </SelectField>
        <Field label="Data do atendimento" type="date" max={today} value={draft.date} onChange={(event) => set({ date: event.target.value })} error={errors['date']} className="w-[190px]" />
      </div>
      <div className="flex flex-wrap gap-3">
        <Field label="Início (opcional)" type="time" value={draft.start_time} onChange={(event) => set({ start_time: event.target.value })} error={errors['start_time']} className="w-[150px]" />
        <Field label="Fim (opcional)" type="time" value={draft.end_time} onChange={(event) => set({ end_time: event.target.value })} error={errors['end_time']} className="w-[150px]" />
        <Field
          label="Dias de afastamento"
          type="number"
          min={0}
          max={90}
          value={draft.leave_days}
          hint="De 0 a 90."
          onChange={(event) => set({ leave_days: event.target.value })}
          error={errors['leave_days']}
          className="w-[190px]"
        />
      </div>
      <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
        <legend className="mb-1.5 p-0 text-[13px] font-medium">Finalidade</legend>
        <span className="flex flex-wrap gap-2">
          {PURPOSES.map((purpose) => (
            <label
              key={purpose.value}
              className={`inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-[10px] border px-3.5 text-sm ${draft.purpose === purpose.value ? 'border-primary bg-primary-soft font-semibold text-primary-strong' : 'border-border-input bg-surface'}`}
            >
              <input type="radio" name={`${id}-finalidade`} value={purpose.value} checked={draft.purpose === purpose.value} onChange={() => set({ purpose: purpose.value })} className="accent-primary" />
              {purpose.label}
            </label>
          ))}
        </span>
        {errors['purpose'] ? <span className="text-[13px] font-medium text-danger">{errors['purpose']}</span> : null}
        {draft.purpose === 'other' ? (
          <Field label="Qual finalidade" value={draft.other_purpose} maxLength={100} onChange={(event) => set({ other_purpose: event.target.value })} error={errors['other_purpose']} />
        ) : null}
      </fieldset>
      <div className="flex flex-col gap-2">
        <Field label="CID (opcional)" value={draft.cid} maxLength={10} hint="Uma letra e dois números, como K08 ou K08.1." onChange={(event) => set({ cid: event.target.value })} error={errors['cid']} className="w-[260px]" />
        {hasCid ? (
          <label className="flex items-start gap-2.5 text-sm">
            <input type="checkbox" checked={draft.cid_consent} onChange={(event) => set({ cid_consent: event.target.checked })} className="mt-0.5 size-4 accent-primary" />
            <span className="flex flex-col gap-0.5">
              O paciente autorizou a inclusão do CID.
              <span className="text-[12.5px] text-text-muted">O PDF traz uma linha para o paciente assinar a autorização.</span>
            </span>
          </label>
        ) : null}
        {errors['cid_consent'] ? <span className="text-[13px] font-medium text-danger">{errors['cid_consent']}</span> : null}
      </div>
      <span className="text-[12.5px] text-text-muted">O texto do atestado é fixo e sai com estes dados. Depois de salvar, confira a prévia e emita.</span>
      <span className="flex gap-2">
        <Button type="submit" busy={save.isPending}>
          Salvar rascunho
        </Button>
        <Button variant="secondary" onClick={onDone}>
          Cancelar
        </Button>
      </span>
    </form>
  );
}

function IssueDialog({ certificate, onClose }: { certificate: Certificate; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const issue = useMutation({
    mutationFn: async () => {
      await api.POST('/certificates/{certificate}/issue', { params: { path: { certificate: certificate.id } }, body: { version: certificate.version } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: certificatesKey(certificate.patient_id) });
      onClose();
    },
  });

  return (
    <Modal
      title="Emitir o atestado?"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button busy={issue.isPending} onClick={() => issue.mutate()}>
            Emitir
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Depois de emitido, o atestado não se edita: para corrigir, anule com motivo e emita outro. Ele guarda os dados do paciente, do profissional e da clínica de hoje.</p>
        {issue.isError ? <ErrorBox title={errorText(issue.error)} /> : null}
      </div>
    </Modal>
  );
}

function AnnulDialog({ certificate, onClose }: { certificate: Certificate; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');
  const annul = useMutation({
    mutationFn: async () => {
      await api.POST('/certificates/{certificate}/annul', { params: { path: { certificate: certificate.id } }, body: { version: certificate.version, reason } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: certificatesKey(certificate.patient_id) });
      onClose();
    },
  });
  const errors = fieldErrors(annul.error);

  return (
    <Modal
      alert
      title="Anular este atestado?"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={annul.isPending} onClick={() => annul.mutate()}>
            Anular atestado
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Ele continua na ficha como "anulado", com o motivo, e não imprime mais.</p>
        <Field label="Motivo" value={reason} onChange={(event) => setReason(event.target.value)} error={errors['reason']} />
        {annul.isError && errors['reason'] === undefined ? <ErrorBox title={errorText(annul.error)} /> : null}
      </div>
    </Modal>
  );
}

function RemoveDialog({ certificate, onClose }: { certificate: Certificate; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/certificates/{certificate}', { params: { path: { certificate: certificate.id } }, body: { version: certificate.version } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: certificatesKey(certificate.patient_id) });
      onClose();
    },
  });

  return (
    <Modal
      alert
      title="Excluir este rascunho?"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Excluir rascunho
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">O rascunho nunca foi emitido e sai da ficha.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

function CertificateCard({ certificate, canDraft, timeZone, onEdit }: { certificate: Certificate; canDraft: boolean; timeZone: string; onEdit: () => void }) {
  const api = useApi();
  const [dialog, setDialog] = useState<'issue' | 'annul' | 'remove' | null>(null);
  const print = useMutation({
    mutationFn: () =>
      openPdf(async () => {
        const { data } = await api.GET('/certificates/{certificate}/pdf', { params: { path: { certificate: certificate.id } }, parseAs: 'blob' });

        return data;
      }),
  });
  const status = STATUS[certificate.status];
  const headingId = `atestado-${certificate.id}`;
  const professional = certificate.issued?.professional_name ?? certificate.professional_name ?? 'profissional que não atende mais';

  return (
    <li aria-labelledby={headingId} className="flex flex-col gap-2.5 border-b border-[#EEF2F5] px-5 py-4 last:border-b-0">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
          <span className="flex flex-wrap items-center gap-2">
            <h3 id={headingId} className="m-0 text-base font-semibold">
              Atestado de {shortDate(certificate.date)}
            </h3>
            <Tag tone={status.tone}>{status.label}</Tag>
          </span>
          <span className="text-[13px] text-text-muted">
            {professional}
            {certificate.issued ? ` · emitido em ${instantText(certificate.issued.at, timeZone)}` : ''}
          </span>
        </div>
        <span className="flex flex-wrap gap-2">
          {certificate.status === 'issued' ? (
            <Button variant="secondary" className={small} busy={print.isPending} onClick={() => print.mutate()}>
              Imprimir (PDF)
            </Button>
          ) : null}
          {canDraft && certificate.may_edit ? (
            <Button variant="secondary" className={small} onClick={onEdit}>
              Editar
            </Button>
          ) : null}
          {canDraft && certificate.may_issue ? (
            <Button className={small} onClick={() => setDialog('issue')}>
              Emitir
            </Button>
          ) : null}
          {canDraft && certificate.may_edit ? (
            <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('remove')}>
              Excluir
            </Button>
          ) : null}
          {canDraft && certificate.may_annul ? (
            <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('annul')}>
              Anular
            </Button>
          ) : null}
        </span>
      </div>
      <p className={`m-0 whitespace-pre-line rounded-xl px-3.5 py-3 text-sm leading-relaxed ${certificate.status === 'annulled' ? 'bg-[#F4F5F6] text-text-muted line-through' : 'bg-background text-text'}`}>{certificate.text}</p>
      {certificate.cid_consent ? (
        <span className="text-[12.5px] text-text-muted">
          CID com autorização do paciente, marcada{certificate.cid_consent.by_name ? ` por ${certificate.cid_consent.by_name}` : ''} em {instantText(certificate.cid_consent.at, timeZone)}.
        </span>
      ) : null}
      {certificate.status === 'draft' && !certificate.may_issue && canDraft ? <span className="text-[12.5px] text-text-muted">Só {certificate.professional_name ?? 'o profissional do atestado'} pode emiti-lo.</span> : null}
      {certificate.annulled ? (
        <span className="text-[13px] text-danger-strong">
          Anulado em {instantText(certificate.annulled.at, timeZone)}
          {certificate.annulled.by_name ? ` por ${certificate.annulled.by_name}` : ''}. Motivo: {certificate.annulled.reason}
        </span>
      ) : null}
      {print.isError ? <ErrorBox title={errorText(print.error)} /> : null}
      {dialog === 'issue' ? <IssueDialog certificate={certificate} onClose={() => setDialog(null)} /> : null}
      {dialog === 'annul' ? <AnnulDialog certificate={certificate} onClose={() => setDialog(null)} /> : null}
      {dialog === 'remove' ? <RemoveDialog certificate={certificate} onClose={() => setDialog(null)} /> : null}
    </li>
  );
}

/** The title of a part of the tab, with what it lists. */
function PartTitle({ id, children }: { id: string; children: string }) {
  return (
    <h2 id={id} className="m-0 border-b border-[#EEF2F5] bg-[#FAFCFD] px-5 py-2.5 text-[13px] font-semibold uppercase tracking-[0.06em] text-text-muted">
      {children}
    </h2>
  );
}

/** Loading, failure, empty or the list of a part of the tab. */
function PartBody<T>({ query, empty, children }: { query: { isPending: boolean; isError: boolean; error: unknown; data: T[] | undefined }; empty: string; children: (data: T[]) => ReactNode }) {
  if (query.isPending) {
    return (
      <p role="status" className="m-0 px-5 py-[18px] text-text-muted">
        Carregando…
      </p>
    );
  }

  if (query.isError || query.data === undefined) {
    return (
      <div className="px-5 py-[18px]">
        <ErrorBox title={errorText(query.error)} />
      </div>
    );
  }

  return query.data.length === 0 ? <p className="m-0 px-5 py-7 text-center text-sm text-text-muted">{empty}</p> : children(query.data);
}

type Editing = { kind: 'certificate'; certificate: Certificate | null } | { kind: 'prescription'; prescription: PrescriptionEditing };

/**
 * The tab "Receitas e atestados" of the patient record (prototypes
 * FichaPaciente and ReceitaEditor; RN-PRO-042, 043, 046, 049, D-085):
 * prescriptions first, then certificates, one form open at a time. Everyone
 * with clinical.view reads and prints what was issued; clinical.documents
 * drafts, and the server says who issues and who annuls.
 */
export function CertificatesTab({ patientId, canDraft, timeZone, today, defaultProfessional }: { patientId: string; canDraft: boolean; timeZone: string; today: string; defaultProfessional: string }) {
  const certificates = useCertificates(patientId);
  const prescriptions = usePrescriptions(patientId);
  const [editing, setEditing] = useState<Editing | null>(null);
  const done = () => setEditing(null);

  return (
    <div className="flex flex-col">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-3.5">
        <span className="text-[13px] text-text-muted">Documento emitido não se edita: anule com motivo e emita outro. Só profissional com CRO/UF cadastrado emite.</span>
        {canDraft && editing === null ? (
          <span className="flex flex-wrap gap-2">
            <Button onClick={() => setEditing({ kind: 'prescription', prescription: { kind: 'new', from: null } })}>+ Nova receita</Button>
            <Button variant="secondary" onClick={() => setEditing({ kind: 'certificate', certificate: null })}>
              + Novo atestado
            </Button>
          </span>
        ) : null}
      </div>
      {editing?.kind === 'prescription' ? (
        <PrescriptionEditor
          key={editing.prescription.kind === 'edit' ? editing.prescription.prescription.id : `new-${editing.prescription.from?.id ?? ''}`}
          patientId={patientId}
          editing={editing.prescription}
          defaultProfessional={defaultProfessional}
          onDone={done}
        />
      ) : null}
      {editing?.kind === 'certificate' ? (
        <CertificateForm
          key={editing.certificate?.id ?? 'new'}
          patientId={patientId}
          certificate={editing.certificate}
          today={today}
          defaultProfessional={defaultProfessional}
          onDone={done}
        />
      ) : null}
      <section aria-labelledby="documentos-receitas">
        <PartTitle id="documentos-receitas">Receitas</PartTitle>
        <PartBody query={prescriptions} empty="Nenhuma receita ainda.">
          {(data) => <PrescriptionList prescriptions={data} canDraft={canDraft} timeZone={timeZone} onEdit={(prescription) => setEditing({ kind: 'prescription', prescription })} />}
        </PartBody>
      </section>
      <section aria-labelledby="documentos-atestados">
        <PartTitle id="documentos-atestados">Atestados</PartTitle>
        <PartBody query={certificates} empty="Nenhum atestado ainda.">
          {(data) => (
            <ul aria-label="Atestados" className="m-0 list-none p-0">
              {data.map((certificate) => (
                <CertificateCard key={certificate.id} certificate={certificate} canDraft={canDraft} timeZone={timeZone} onEdit={() => setEditing({ kind: 'certificate', certificate })} />
              ))}
            </ul>
          )}
        </PartBody>
      </section>
    </div>
  );
}
