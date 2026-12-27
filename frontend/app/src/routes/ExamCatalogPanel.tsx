import type { CatalogExam, ExamGroup } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice, Tag } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { EXAM_GROUPS_KEY, useExamGroups } from '../clinical';
import { fieldErrors } from '../forms';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

function firstError(error: unknown): string {
  return Object.values(fieldErrors(error))[0] ?? errorText(error);
}

/** Saves a change of the catalog and reloads it. */
function useCatalogChange<T>(send: (input: T) => Promise<unknown>, onDone?: () => void) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: send,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: EXAM_GROUPS_KEY });
      onDone?.();
    },
  });
}

/** One exam: name and situation; catalog.manage edits the name and inactivates or reactivates it (never deletes). */
function ExamRow({ group, exam, canManage }: { group: ExamGroup; exam: CatalogExam; canManage: boolean }) {
  const api = useApi();
  const [editing, setEditing] = useState(false);
  const [name, setName] = useState(exam.name);
  const change = useCatalogChange(
    async (next: { name: string; active: boolean }) => {
      await api.PUT('/exam-groups/{group}/exams/{exam}', { params: { path: { group: group.id, exam: exam.id } }, body: { version: group.version, ...next } });
    },
    () => setEditing(false),
  );

  if (editing) {
    return (
      <li className="flex flex-col gap-2 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0">
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            change.mutate({ name, active: exam.active });
          }}
        >
          <Field label="Nome do exame" value={name} onChange={(event) => setName(event.target.value)} className="flex-[1_1_280px]" error={change.isError ? firstError(change.error) : undefined} />
          <Button type="submit" className={small} busy={change.isPending}>
            Salvar
          </Button>
          <Button
            variant="secondary"
            className={small}
            onClick={() => {
              setName(exam.name);
              change.reset();
              setEditing(false);
            }}
          >
            Cancelar
          </Button>
        </form>
      </li>
    );
  }

  return (
    <li className={`flex flex-col gap-2 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0 ${exam.active ? '' : 'bg-[#FAFBFC]'}`}>
      <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
        <span className={`flex-[1_1_220px] text-sm ${exam.active ? 'text-text' : 'text-text-muted'}`}>{exam.name}</span>
        <Tag tone={exam.active ? 'success' : 'neutral'}>{exam.active ? 'Ativo' : 'Inativo'}</Tag>
        {canManage ? (
          <span className="flex gap-1.5">
            {exam.active ? (
              <Button variant="secondary" className={small} onClick={() => setEditing(true)}>
                Editar
              </Button>
            ) : null}
            <Button variant="secondary" className={small} aria-label={`${exam.active ? 'Inativar' : 'Reativar'} ${exam.name}`} busy={change.isPending} onClick={() => change.mutate({ name: exam.name, active: !exam.active })}>
              {exam.active ? 'Inativar' : 'Reativar'}
            </Button>
          </span>
        ) : null}
      </div>
      {change.isError ? <ErrorBox title={firstError(change.error)} /> : null}
    </li>
  );
}

function GroupCard({ group, canManage, onRemove }: { group: ExamGroup; canManage: boolean; onRemove: () => void }) {
  const api = useApi();
  const [renaming, setRenaming] = useState(false);
  const [name, setName] = useState(group.name);
  const rename = useCatalogChange(
    async () => {
      await api.PUT('/exam-groups/{group}', { params: { path: { group: group.id } }, body: { version: group.version, name } });
    },
    () => setRenaming(false),
  );
  const active = group.exams.filter((exam) => exam.active).length;
  const headingId = `grupo-${group.id}`;

  return (
    <section aria-labelledby={headingId} className="flex min-w-0 flex-[1_1_360px] flex-col overflow-hidden rounded-[16px] border border-[#E3EAEE] bg-surface shadow-soft">
      <div className="flex flex-wrap items-center gap-3 border-b border-[#EEF2F5] px-5 py-4">
        {renaming ? (
          <form
            className="flex flex-[1_1_280px] flex-wrap items-end gap-2"
            onSubmit={(event) => {
              event.preventDefault();
              rename.mutate(undefined);
            }}
          >
            <Field label="Nome do grupo" value={name} onChange={(event) => setName(event.target.value)} className="flex-[1_1_200px]" error={rename.isError ? firstError(rename.error) : undefined} />
            <Button type="submit" className={small} busy={rename.isPending}>
              Salvar
            </Button>
            <Button
              variant="secondary"
              className={small}
              onClick={() => {
                setName(group.name);
                rename.reset();
                setRenaming(false);
              }}
            >
              Cancelar
            </Button>
          </form>
        ) : (
          <>
            <h2 id={headingId} className="m-0 flex-1 text-[17px] font-semibold">
              {group.name}
            </h2>
            <Tag>{group.exams.length === 0 ? 'Sem exames' : `${active} de ${group.exams.length} ativos`}</Tag>
            {canManage ? (
              <span className="flex gap-1.5">
                <Button variant="secondary" className={small} onClick={() => setRenaming(true)}>
                  Renomear
                </Button>
                {group.exams.length === 0 ? (
                  <Button variant="secondary" className={dangerSmall} onClick={onRemove}>
                    Excluir grupo
                  </Button>
                ) : null}
              </span>
            ) : null}
          </>
        )}
      </div>
      {group.exams.length === 0 ? (
        <p className="m-0 px-5 py-6 text-center text-sm text-text-muted">Nenhum exame neste grupo ainda.</p>
      ) : (
        <ul aria-label={`Exames de ${group.name}`} className="m-0 list-none p-0">
          {group.exams.map((exam) => (
            <ExamRow key={`${exam.id}-${group.version}`} group={group} exam={exam} canManage={canManage} />
          ))}
        </ul>
      )}
    </section>
  );
}

function NewGroupDialog({ onClose }: { onClose: () => void }) {
  const api = useApi();
  const [name, setName] = useState('');
  const create = useCatalogChange(async () => {
    await api.POST('/exam-groups', { body: { name } });
  }, onClose);

  return (
    <Modal
      title="Novo grupo de exames"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="novo-grupo" busy={create.isPending}>
            Criar grupo
          </Button>
        </>
      }
    >
      <form
        id="novo-grupo"
        onSubmit={(event) => {
          event.preventDefault();
          create.mutate(undefined);
        }}
      >
        <Field label="Nome do grupo" value={name} maxLength={100} onChange={(event) => setName(event.target.value)} error={create.isError ? firstError(create.error) : undefined} />
      </form>
    </Modal>
  );
}

function NewExamDialog({ groups, onClose }: { groups: ExamGroup[]; onClose: () => void }) {
  const api = useApi();
  const [groupId, setGroupId] = useState(groups[0]?.id ?? '');
  const [name, setName] = useState('');
  const group = groups.find((candidate) => candidate.id === groupId);
  const add = useCatalogChange(async () => {
    if (group === undefined) return;
    await api.POST('/exam-groups/{group}/exams', { params: { path: { group: group.id } }, body: { version: group.version, name } });
  }, onClose);

  return (
    <Modal
      title="Novo exame"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="novo-exame" busy={add.isPending}>
            Adicionar exame
          </Button>
        </>
      }
    >
      <form
        id="novo-exame"
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          add.mutate(undefined);
        }}
      >
        <SelectField label="Grupo" value={groupId} onChange={setGroupId}>
          {groups.map((candidate) => (
            <option key={candidate.id} value={candidate.id}>
              {candidate.name}
            </option>
          ))}
        </SelectField>
        <Field
          label="Nome do exame"
          value={name}
          maxLength={200}
          hint="De 5 a 200 caracteres."
          onChange={(event) => setName(event.target.value)}
          error={add.isError ? firstError(add.error) : undefined}
        />
      </form>
    </Modal>
  );
}

function RemoveGroupDialog({ group, onClose }: { group: ExamGroup; onClose: () => void }) {
  const api = useApi();
  const remove = useCatalogChange(async () => {
    await api.DELETE('/exam-groups/{group}', { params: { path: { group: group.id } }, body: { version: group.version } });
  }, onClose);

  return (
    <Modal
      alert
      title={`Excluir o grupo ${group.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate(undefined)}>
            Excluir grupo
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">O grupo está vazio e sai do catálogo.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

/**
 * The exam catalog (prototype ModelosProntuario, tab Exames; RN-PRO-020,
 * D-082): groups with their exams. Everyone reads; catalog.manage creates,
 * renames, inactivates and reactivates; an exam is never deleted, and a group
 * leaves only empty.
 */
export function ExamCatalogPanel({ canManage }: { canManage: boolean }) {
  const groups = useExamGroups();
  const [dialog, setDialog] = useState<'group' | 'exam' | null>(null);
  const [removing, setRemoving] = useState<ExamGroup | null>(null);

  if (groups.isPending) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando…
      </p>
    );
  }

  if (groups.isError) return <ErrorBox title={errorText(groups.error)} />;

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <span className="text-sm text-text-muted">Exame inativo some das novas solicitações e continua nas antigas.</span>
        {canManage ? (
          <span className="flex gap-2">
            <Button variant="secondary" onClick={() => setDialog('group')}>
              Novo grupo
            </Button>
            {groups.data.length > 0 ? <Button onClick={() => setDialog('exam')}>+ Novo exame</Button> : null}
          </span>
        ) : null}
      </div>
      {groups.data.length === 0 ? (
        <Notice tone="neutral">{canManage ? 'Nenhum grupo de exames ainda. Crie o primeiro em "Novo grupo".' : 'Nenhum grupo de exames ainda.'}</Notice>
      ) : (
        <div className="flex flex-wrap items-start gap-6">
          {groups.data.map((group) => (
            <GroupCard key={group.id} group={group} canManage={canManage} onRemove={() => setRemoving(group)} />
          ))}
        </div>
      )}
      <Card className="px-4 py-3 text-[13px] text-neutral-strong shadow-none">Nome do exame de 5 a 200 caracteres, sempre dentro de um grupo.</Card>
      {dialog === 'group' ? <NewGroupDialog onClose={() => setDialog(null)} /> : null}
      {dialog === 'exam' ? <NewExamDialog groups={groups.data} onClose={() => setDialog(null)} /> : null}
      {removing ? <RemoveGroupDialog group={removing} onClose={() => setRemoving(null)} /> : null}
    </>
  );
}
