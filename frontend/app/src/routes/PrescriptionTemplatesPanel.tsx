import type { PrescriptionTemplate, PrescriptionUse } from '@odontoapp/api-client';
import { isApiError } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { PRESCRIPTION_TEMPLATES_KEY, usePrescriptionTemplates } from '../documents';
import { fieldErrors } from '../forms';
import { TextAreaField, USE_LABELS, UseTag } from './documentParts';
import { errorText } from './PatientsPage';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

/** The limits of RN-PRO-040 (D-085). */
export const PRESCRIPTION_LIMITS = { name: 150, line: 250, text: 1000 } as const;

interface Draft {
  name: string;
  use: PrescriptionUse;
  concentration: string;
  presentation: string;
  posology: string;
  description: string;
}

const EMPTY: Draft = { name: '', use: 'internal', concentration: '', presentation: '', posology: '', description: '' };

function draftOf(template: PrescriptionTemplate): Draft {
  return {
    name: template.name,
    use: template.use,
    concentration: template.concentration ?? '',
    presentation: template.presentation ?? '',
    posology: template.posology ?? '',
    description: template.description ?? '',
  };
}

/** Blank optional fields go as null: the server stores them so (T-233). */
const orNull = (value: string) => (value.trim() === '' ? null : value);

/** Creates or edits a template: every field at once, as the server checks them (RN-GER-008). */
function TemplateDialog({ template, onClose }: { template: PrescriptionTemplate | null; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState<Draft>(template === null ? EMPTY : draftOf(template));
  const set = (change: Partial<Draft>) => setDraft({ ...draft, ...change });
  const save = useMutation({
    mutationFn: async () => {
      const body = {
        name: draft.name,
        use: draft.use,
        concentration: orNull(draft.concentration),
        presentation: orNull(draft.presentation),
        posology: orNull(draft.posology),
        description: orNull(draft.description),
      };

      if (template === null) {
        await api.POST('/prescription-templates', { body });
      } else {
        await api.PUT('/prescription-templates/{template}', { params: { path: { template: template.id } }, body: { ...body, version: template.version } });
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: PRESCRIPTION_TEMPLATES_KEY });
      onClose();
    },
  });
  const errors = fieldErrors(save.error);
  const general = save.isError && !(isApiError(save.error) && save.error.violations.length > 0) ? errorText(save.error) : null;

  return (
    <Modal
      title={template === null ? 'Novo modelo de receita' : 'Editar modelo'}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="modelo-receita" busy={save.isPending}>
            Salvar modelo
          </Button>
        </>
      }
    >
      <form
        id="modelo-receita"
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          save.mutate();
        }}
      >
        <Field label="Nome" value={draft.name} maxLength={PRESCRIPTION_LIMITS.name} hint="De 5 a 150 caracteres." error={errors['name']} onChange={(event) => set({ name: event.target.value })} />
        <fieldset className="m-0 flex flex-col gap-1.5 border-0 p-0">
          <legend className="mb-1.5 p-0 text-[13px] font-medium">Tipo de uso</legend>
          <span className="flex gap-2">
            {(['internal', 'external'] as const).map((use) => (
              <label
                key={use}
                className={`inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-[10px] border px-3.5 text-sm ${draft.use === use ? 'border-primary bg-primary-soft font-semibold text-primary-strong' : 'border-border-input bg-surface'}`}
              >
                <input type="radio" name="uso" value={use} checked={draft.use === use} onChange={() => set({ use })} className="accent-primary" />
                {USE_LABELS[use]}
              </label>
            ))}
          </span>
          {errors['use'] ? <span className="text-[13px] font-medium text-danger">{errors['use']}</span> : null}
        </fieldset>
        <div className="grid grid-cols-1 gap-3.5 wide:grid-cols-2">
          <Field label="Concentração (opcional)" value={draft.concentration} maxLength={PRESCRIPTION_LIMITS.line} error={errors['concentration']} onChange={(event) => set({ concentration: event.target.value })} />
          <Field label="Apresentação (opcional)" value={draft.presentation} maxLength={PRESCRIPTION_LIMITS.line} error={errors['presentation']} onChange={(event) => set({ presentation: event.target.value })} />
        </div>
        <TextAreaField label="Posologia" optional value={draft.posology} max={PRESCRIPTION_LIMITS.text} error={errors['posology']} onChange={(posology) => set({ posology })} />
        <TextAreaField label="Descrição" optional value={draft.description} max={PRESCRIPTION_LIMITS.text} error={errors['description']} onChange={(description) => set({ description })} />
        {general === null ? null : <ErrorBox title={general} />}
      </form>
    </Modal>
  );
}

function RemoveTemplateDialog({ template, onClose }: { template: PrescriptionTemplate; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/prescription-templates/{template}', { params: { path: { template: template.id } }, body: { version: template.version } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: PRESCRIPTION_TEMPLATES_KEY });
      onClose();
    },
  });

  return (
    <Modal
      alert
      title={`Remover o modelo ${template.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Remover modelo
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">O modelo sai do catálogo de vez. As receitas que já o usaram não mudam.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

/**
 * The prescription templates (prototype ModelosProntuario, tab Receita;
 * RN-PRO-040, D-085): everyone reads them; catalog.manage creates, edits and
 * removes them for good.
 */
export function PrescriptionTemplatesPanel({ canManage }: { canManage: boolean }) {
  const templates = usePrescriptionTemplates();
  const [editing, setEditing] = useState<PrescriptionTemplate | 'new' | null>(null);
  const [removing, setRemoving] = useState<PrescriptionTemplate | null>(null);

  if (templates.isPending) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando…
      </p>
    );
  }

  if (templates.isError) return <ErrorBox title={errorText(templates.error)} />;

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <span className="text-sm text-text-muted">Na receita, o modelo escolhido vira um item que ainda pode ser editado. Mudar um modelo não altera receitas já feitas.</span>
        {canManage ? <Button onClick={() => setEditing('new')}>+ Novo modelo</Button> : null}
      </div>
      {templates.data.length === 0 ? (
        <Notice tone="neutral">{canManage ? 'Nenhum modelo de receita ainda. Crie o primeiro em "Novo modelo".' : 'Nenhum modelo de receita ainda.'}</Notice>
      ) : (
        <ul aria-label="Modelos de receita" className="m-0 grid list-none grid-cols-[repeat(auto-fill,minmax(320px,1fr))] gap-4 p-0">
          {templates.data.map((template) => (
            <li key={template.id} aria-label={template.name} className="flex flex-col gap-2.5 rounded-[16px] border border-[#E3EAEE] bg-surface px-5 py-4 shadow-soft">
              <span className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-[15px] font-semibold">{template.name}</span>
                <UseTag use={template.use} />
              </span>
              {template.posology ? <span className="whitespace-pre-line text-sm leading-normal text-neutral-strong">{template.posology}</span> : null}
              {[template.concentration, template.presentation].some(Boolean) ? (
                <span className="text-[13px] text-text-muted">{[template.concentration, template.presentation].filter(Boolean).join(' · ')}</span>
              ) : null}
              {template.description ? <span className="whitespace-pre-line text-[13px] leading-normal text-text-muted">{template.description}</span> : null}
              {canManage ? (
                <span className="mt-auto flex gap-1.5 pt-1">
                  <Button variant="secondary" className={small} aria-label={`Editar ${template.name}`} onClick={() => setEditing(template)}>
                    Editar
                  </Button>
                  <Button variant="secondary" className={dangerSmall} aria-label={`Remover ${template.name}`} onClick={() => setRemoving(template)}>
                    Remover
                  </Button>
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      <Card className="px-4 py-3 text-[13px] text-neutral-strong shadow-none">O atestado não é mais um modelo de receita: ele tem editor próprio na ficha do paciente.</Card>
      {editing === null ? null : <TemplateDialog template={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
      {removing ? <RemoveTemplateDialog template={removing} onClose={() => setRemoving(null)} /> : null}
    </>
  );
}
