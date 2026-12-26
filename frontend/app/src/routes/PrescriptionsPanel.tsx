import { isApiError, type Prescription, type PrescriptionItem, type PrescriptionUse } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag, type Tone } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi } from '../api';
import { folded } from '../catalog';
import { openPdf, prescriptionsKey, usePrescriptionTemplates } from '../documents';
import { fieldErrors } from '../forms';
import { useProfessionals } from '../patients';
import { TextAreaField, USE_LABELS, UseTag } from './documentParts';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

/** Limits of the server (RN-PRO-042): 30 items; medicine 150, lines 250, posology 1,000, guidance 2,000. */
export const MAX_ITEMS = 30;
const GUIDANCE_MAX = 2000;
const TEMPLATE_CHIPS = 8;
const USES: PrescriptionUse[] = ['internal', 'external'];
const SECTION_TITLES: Record<PrescriptionUse, string> = { internal: 'Uso interno', external: 'Uso externo' };

const STATUS: Record<Prescription['status'], { label: string; tone: Tone }> = {
  draft: { label: 'Rascunho', tone: 'warning' },
  issued: { label: 'Emitida', tone: 'success' },
  annulled: { label: 'Anulada', tone: 'neutral' },
};

/** An item being typed: the texts as typed, with a key that survives reordering. */
interface ItemDraft {
  key: number;
  medication: string;
  concentration: string;
  presentation: string;
  posology: string;
  use: PrescriptionUse;
}

/** Keys of the items being typed: unique in the page, so React keeps each field with its item. */
let lastItemKey = 0;
const keyed = (item: PrescriptionItem): ItemDraft => ({
  key: ++lastItemKey,
  medication: item.medication,
  concentration: item.concentration ?? '',
  presentation: item.presentation ?? '',
  posology: item.posology ?? '',
  use: item.use,
});

const orNull = (value: string) => (value.trim() === '' ? null : value);

/** The date a prescription shows: the date kept when issued, else the day it was drafted (clinic time). */
export const prescriptionDate = (prescription: Prescription) => prescription.issued?.document_date ?? prescription.created_at.slice(0, 10);

/** The line of an item as it prints (T-225): medicine, concentration and, after a comma, presentation. */
export function itemLine(item: PrescriptionItem): string {
  return `${item.medication}${item.concentration ? ` ${item.concentration}` : ''}${item.presentation ? `, ${item.presentation}` : ''}`;
}

/**
 * A prescription in draft, new or edited (RN-PRO-042; prototype
 * ReceitaEditor). Items come from a template (a copy: editing it here does
 * not change the template) or blank, and show under the section of their use,
 * numbered from 1 in each, as they print. Every broken field shows at once.
 */
function PrescriptionForm({ patientId, prescription, start, defaultProfessional, onDone }: { patientId: string; prescription: Prescription | null; start: Prescription | null; defaultProfessional: string; onDone: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const id = useId();
  const professionals = useProfessionals();
  const templates = usePrescriptionTemplates();
  const source = prescription ?? start;
  const [professionalId, setProfessionalId] = useState(prescription?.professional_id ?? defaultProfessional);
  const [items, setItems] = useState<ItemDraft[]>(() => (source?.items ?? []).map(keyed));
  const [guidance, setGuidance] = useState(source?.guidance ?? '');
  const [search, setSearch] = useState('');
  const full = items.length >= MAX_ITEMS;
  const add = (item: PrescriptionItem) => {
    if (!full) setItems([...items, keyed(item)]);
  };
  const change = (key: number, patch: Partial<ItemDraft>) => setItems(items.map((item) => (item.key === key ? { ...item, ...patch } : item)));
  const save = useMutation({
    mutationFn: async () => {
      const body = {
        professional_id: orNull(professionalId),
        items: items.map((item) => ({
          medication: item.medication,
          concentration: orNull(item.concentration),
          presentation: orNull(item.presentation),
          posology: orNull(item.posology),
          use: item.use,
        })),
        guidance: orNull(guidance),
      };

      if (prescription === null) {
        await api.POST('/patients/{patient}/prescriptions', { params: { path: { patient: patientId } }, body });
      } else {
        await api.PUT('/prescriptions/{prescription}', { params: { path: { prescription: prescription.id } }, body: { ...body, version: prescription.version } });
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: prescriptionsKey(patientId) });
      onDone();
    },
  });
  const errors = fieldErrors(save.error);
  const general = save.isError && !(isApiError(save.error) && save.error.violations.length > 0) ? errorText(save.error) : null;
  const found = (templates.data ?? []).filter((template) => folded(template.name).includes(folded(search.trim()))).slice(0, TEMPLATE_CHIPS);
  const title = prescription === null ? 'Nova receita' : 'Editar receita';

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
        {title}
      </h2>
      {general === null ? null : <ErrorBox title={general} />}
      <SelectField label="Profissional" value={professionalId} onChange={setProfessionalId} error={errors['professional_id']} className="max-w-[420px]">
        <option value="">Escolha o profissional</option>
        {(professionals.data ?? []).map((professional) => (
          <option key={professional.user_id} value={professional.user_id}>
            {professional.name}
          </option>
        ))}
      </SelectField>

      <section aria-label="Modelos de receita" className="flex flex-col gap-3 rounded-2xl border border-[#E3EAEE] bg-surface px-5 py-[18px]">
        <span className="flex flex-wrap items-end gap-2">
          <Field
            label="Adicionar item a partir dos modelos"
            type="search"
            placeholder="Buscar modelo de receita"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            className="min-w-[240px] flex-1"
          />
          <Button variant="secondary" disabled={full} onClick={() => add({ medication: '', concentration: null, presentation: null, posology: null, use: 'internal' })}>
            Item em branco
          </Button>
        </span>
        {templates.isError ? (
          <span className="text-[13px] text-danger">{errorText(templates.error)}</span>
        ) : templates.data !== undefined && templates.data.length === 0 ? (
          <span className="text-[13px] text-text-muted">A clínica ainda não tem modelos de receita. Cadastre em Configurações › Modelos do prontuário.</span>
        ) : found.length === 0 && templates.data !== undefined ? (
          <span className="text-[13px] text-text-muted">Nenhum modelo com esse nome.</span>
        ) : (
          <span className="flex flex-wrap gap-1.5">
            {found.map((template) => (
              <button
                key={template.id}
                type="button"
                disabled={full}
                onClick={() => add(template.as_item)}
                className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-[#CFE3E7] bg-[#F2F8F9] px-3 text-[13px] font-medium text-primary-strong hover:bg-primary-soft disabled:cursor-default disabled:opacity-50"
              >
                + {template.name}
              </button>
            ))}
          </span>
        )}
        <span className="text-[12.5px] text-text-muted">
          {full ? `A receita chegou ao limite de ${MAX_ITEMS} itens.` : 'O item copia o modelo e pode ser editado aqui sem mudar o modelo. Cada item vai para a seção do seu tipo de uso.'}
        </span>
      </section>

      {errors['items'] ? <ErrorBox title={errors['items']} /> : null}
      {items.length === 0 ? <p className="m-0 text-sm text-text-muted">Acrescente pelo menos um item, a partir de um modelo ou em branco.</p> : null}
      {USES.map((use) => {
        const section = items.map((item, index) => ({ item, index })).filter(({ item }) => item.use === use);
        if (section.length === 0) return null;

        return (
          <section key={use} aria-labelledby={`${id}-${use}`} className="overflow-hidden rounded-2xl border border-[#E3EAEE] bg-surface">
            <div className="flex items-center gap-3 border-b border-[#EEF2F5] px-5 py-3.5">
              <h3 id={`${id}-${use}`} className="m-0 flex-1 text-[15px] font-semibold">
                {SECTION_TITLES[use]}
              </h3>
              <span className="text-[13px] text-text-muted">{section.length === 1 ? '1 item' : `${section.length} itens`}</span>
            </div>
            {section.map(({ item, index }, position) => {
              const at = `items.${index}`;
              const label = `${SECTION_TITLES[use]}, item ${position + 1}`;

              return (
                <fieldset key={item.key} aria-label={label} className="m-0 flex gap-3.5 border-0 border-b border-[#EEF2F5] px-5 py-4 last:border-b-0">
                  <span aria-hidden="true" className="mt-[26px] flex size-7 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-[13px] font-bold text-primary-strong">
                    {position + 1}
                  </span>
                  <div className="grid min-w-0 flex-1 grid-cols-2 gap-x-3 gap-y-2.5 md:grid-cols-4">
                    <Field label="Medicamento" value={item.medication} maxLength={150} onChange={(event) => change(item.key, { medication: event.target.value })} error={errors[`${at}.medication`]} className="col-span-2" />
                    <Field label="Concentração" value={item.concentration} maxLength={250} onChange={(event) => change(item.key, { concentration: event.target.value })} error={errors[`${at}.concentration`]} />
                    <Field label="Apresentação" value={item.presentation} maxLength={250} onChange={(event) => change(item.key, { presentation: event.target.value })} error={errors[`${at}.presentation`]} />
                    <div className="col-span-2 md:col-span-4">
                      <TextAreaField label="Posologia" optional rows={2} max={1000} value={item.posology} onChange={(posology) => change(item.key, { posology })} error={errors[`${at}.posology`]} />
                    </div>
                    <span className="col-span-2 flex flex-wrap items-end justify-between gap-2 md:col-span-4">
                      <SelectField label="Uso" value={item.use} onChange={(value) => change(item.key, { use: value as PrescriptionUse })} error={errors[`${at}.use`]} className="w-[180px]">
                        {USES.map((option) => (
                          <option key={option} value={option}>
                            {USE_LABELS[option]}
                          </option>
                        ))}
                      </SelectField>
                      <Button variant="secondary" className={dangerSmall} onClick={() => setItems(items.filter((other) => other.key !== item.key))}>
                        Remover item
                      </Button>
                    </span>
                  </div>
                </fieldset>
              );
            })}
          </section>
        );
      })}

      <TextAreaField label="Orientações gerais" optional rows={2} max={GUIDANCE_MAX} value={guidance} onChange={setGuidance} error={errors['guidance']} />
      <span className="text-[12.5px] text-text-muted">A receita sai para assinar à mão. Salve o rascunho, confira e emita: só imprime depois de emitida.</span>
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

/** A confirmation with an action on the server; a refusal shows inside it. */
function ActionDialog({
  title,
  alert = false,
  text,
  action,
  danger = false,
  run,
  onClose,
  children,
}: {
  title: string;
  alert?: boolean;
  text: string;
  action: string;
  danger?: boolean;
  run: () => Promise<void>;
  onClose: () => void;
  children?: (errors: Record<string, string>) => ReactNode;
}) {
  const mutation = useMutation({ mutationFn: run, onSuccess: onClose });
  const errors = fieldErrors(mutation.error);
  const general = mutation.isError && !(isApiError(mutation.error) && mutation.error.violations.length > 0) ? errorText(mutation.error) : null;

  return (
    <Modal
      alert={alert}
      title={title}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} busy={mutation.isPending} onClick={() => mutation.mutate()}>
            {action}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">{text}</p>
        {children?.(errors)}
        {general === null ? null : <ErrorBox title={general} />}
      </div>
    </Modal>
  );
}

function PrescriptionDialogs({ prescription, dialog, onClose }: { prescription: Prescription; dialog: 'issue' | 'annul' | 'remove'; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');
  const path = { params: { path: { prescription: prescription.id } } };
  const refresh = () => queryClient.invalidateQueries({ queryKey: prescriptionsKey(prescription.patient_id) });

  if (dialog === 'issue') {
    return (
      <ActionDialog
        title="Emitir a receita?"
        text="Depois de emitida, a receita não se edita: para corrigir, anule com motivo e emita outra. Ela guarda os dados do paciente, do profissional e da clínica de hoje."
        action="Emitir"
        run={async () => {
          await api.POST('/prescriptions/{prescription}/issue', { ...path, body: { version: prescription.version } });
          await refresh();
        }}
        onClose={onClose}
      />
    );
  }

  if (dialog === 'remove') {
    return (
      <ActionDialog
        alert
        danger
        title="Excluir este rascunho?"
        text="O rascunho nunca foi emitido e sai da ficha."
        action="Excluir rascunho"
        run={async () => {
          await api.DELETE('/prescriptions/{prescription}', { ...path, body: { version: prescription.version } });
          await refresh();
        }}
        onClose={onClose}
      />
    );
  }

  return (
    <ActionDialog
      alert
      danger
      title="Anular esta receita?"
      text='Ela continua na ficha como "anulada", com o motivo, e não imprime mais.'
      action="Anular receita"
      run={async () => {
        await api.POST('/prescriptions/{prescription}/annul', { ...path, body: { version: prescription.version, reason } });
        await refresh();
      }}
      onClose={onClose}
    >
      {(errors) => <Field label="Motivo" value={reason} onChange={(event) => setReason(event.target.value)} error={errors['reason']} />}
    </ActionDialog>
  );
}

/** The items and guidance as they print (prototype ReceitaImpressao): a section per use, numbered from 1 in each. */
function PrescriptionSheet({ prescription }: { prescription: Prescription }) {
  const annulled = prescription.status === 'annulled';

  return (
    <div className={`flex flex-col gap-3 rounded-xl px-3.5 py-3 text-sm leading-relaxed ${annulled ? 'bg-[#F4F5F6] text-text-muted line-through' : 'bg-background text-text'}`}>
      {USES.map((use) => {
        const items = prescription.items.filter((item) => item.use === use);
        if (items.length === 0) return null;

        return (
          <div key={use} className="flex flex-col gap-1.5">
            <span>
              <UseTag use={use} />
            </span>
            <ol className="m-0 flex list-decimal flex-col gap-1.5 pl-5">
              {items.map((item, index) => (
                <li key={index}>
                  <span className="font-semibold">{itemLine(item)}</span>
                  {item.posology ? <span className="block whitespace-pre-line">{item.posology}</span> : null}
                </li>
              ))}
            </ol>
          </div>
        );
      })}
      {prescription.guidance ? (
        <p className="m-0 whitespace-pre-line">
          <span className="font-semibold">Orientações: </span>
          {prescription.guidance}
        </p>
      ) : null}
    </div>
  );
}

function PrescriptionCard({ prescription, canDraft, timeZone, onEdit, onCopy }: { prescription: Prescription; canDraft: boolean; timeZone: string; onEdit: () => void; onCopy: () => void }) {
  const api = useApi();
  const [dialog, setDialog] = useState<'issue' | 'annul' | 'remove' | null>(null);
  const print = useMutation({
    mutationFn: () =>
      openPdf(async () => {
        const { data } = await api.GET('/prescriptions/{prescription}/pdf', { params: { path: { prescription: prescription.id } }, parseAs: 'blob' });

        return data;
      }),
  });
  const status = STATUS[prescription.status];
  const headingId = `receita-${prescription.id}`;
  const professional = prescription.issued?.professional_name ?? prescription.professional_name ?? 'profissional que não atende mais';

  return (
    <li aria-labelledby={headingId} className="flex flex-col gap-2.5 border-b border-[#EEF2F5] px-5 py-4 last:border-b-0">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
          <span className="flex flex-wrap items-center gap-2">
            <h3 id={headingId} className="m-0 text-base font-semibold">
              Receita de {shortDate(prescriptionDate(prescription))}
            </h3>
            <Tag tone={status.tone}>{status.label}</Tag>
          </span>
          <span className="text-[13px] text-text-muted">
            {professional}
            {prescription.issued ? ` · emitida em ${instantText(prescription.issued.at, timeZone)}` : ''}
          </span>
        </div>
        <span className="flex flex-wrap gap-2">
          {prescription.status === 'issued' ? (
            <Button variant="secondary" className={small} busy={print.isPending} onClick={() => print.mutate()}>
              Imprimir (PDF)
            </Button>
          ) : null}
          {canDraft && prescription.may_edit ? (
            <Button variant="secondary" className={small} onClick={onEdit}>
              Editar
            </Button>
          ) : null}
          {canDraft && prescription.may_issue ? (
            <Button className={small} onClick={() => setDialog('issue')}>
              Emitir
            </Button>
          ) : null}
          {canDraft && prescription.may_edit ? (
            <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('remove')}>
              Excluir
            </Button>
          ) : null}
          {canDraft && prescription.may_annul ? (
            <Button variant="secondary" className={dangerSmall} onClick={() => setDialog('annul')}>
              Anular
            </Button>
          ) : null}
          {canDraft && prescription.status === 'annulled' ? (
            <Button variant="secondary" className={small} onClick={onCopy}>
              Nova receita a partir desta
            </Button>
          ) : null}
        </span>
      </div>
      <PrescriptionSheet prescription={prescription} />
      {prescription.status === 'draft' && !prescription.may_issue && canDraft ? <span className="text-[12.5px] text-text-muted">Só {prescription.professional_name ?? 'o profissional da receita'} pode emiti-la.</span> : null}
      {prescription.annulled ? (
        <span className="text-[13px] text-danger-strong">
          Anulada em {instantText(prescription.annulled.at, timeZone)}
          {prescription.annulled.by_name ? ` por ${prescription.annulled.by_name}` : ''}. Motivo: {prescription.annulled.reason}
        </span>
      ) : null}
      {print.isError ? <ErrorBox title={errorText(print.error)} /> : null}
      {dialog === null ? null : <PrescriptionDialogs prescription={prescription} dialog={dialog} onClose={() => setDialog(null)} />}
    </li>
  );
}

/** What the prescription part of the tab is editing: a new one (maybe copied from an annulled one) or a draft. */
export type PrescriptionEditing = { kind: 'new'; from: Prescription | null } | { kind: 'edit'; prescription: Prescription };

export function PrescriptionEditor({ patientId, editing, defaultProfessional, onDone }: { patientId: string; editing: PrescriptionEditing; defaultProfessional: string; onDone: () => void }) {
  return (
    <PrescriptionForm
      patientId={patientId}
      prescription={editing.kind === 'edit' ? editing.prescription : null}
      start={editing.kind === 'new' ? editing.from : null}
      defaultProfessional={defaultProfessional}
      onDone={onDone}
    />
  );
}

/** The list of prescriptions of the patient, newest first (RN-PRO-042, 046, 049). */
export function PrescriptionList({ prescriptions, canDraft, timeZone, onEdit }: { prescriptions: Prescription[]; canDraft: boolean; timeZone: string; onEdit: (editing: PrescriptionEditing) => void }) {
  return (
    <ul aria-label="Receitas" className="m-0 list-none p-0">
      {prescriptions.map((prescription) => (
        <PrescriptionCard
          key={prescription.id}
          prescription={prescription}
          canDraft={canDraft}
          timeZone={timeZone}
          onEdit={() => onEdit({ kind: 'edit', prescription })}
          onCopy={() => onEdit({ kind: 'new', from: prescription })}
        />
      ))}
    </ul>
  );
}
