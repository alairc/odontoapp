import type { ProcedureGroup } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { PROCEDURE_GROUPS_KEY, PROCEDURES_KEY } from '../catalog';
import { fieldErrors } from '../forms';
import { errorText } from './PatientsPage';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';

export function firstError(error: unknown): string {
  return Object.values(fieldErrors(error))[0] ?? errorText(error);
}

/** Saves a change of the groups and reloads them (and the procedures, which show the group name). */
function useGroupChange<T>(send: (input: T) => Promise<unknown>, onDone?: () => void) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: send,
    onSuccess: async () => {
      await Promise.all([queryClient.invalidateQueries({ queryKey: PROCEDURE_GROUPS_KEY }), queryClient.invalidateQueries({ queryKey: PROCEDURES_KEY })]);
      onDone?.();
    },
  });
}

const count = (n: number) => (n === 1 ? '1 procedimento' : `${n} procedimentos`);

function GroupRow({ group, canManage, onRemove }: { group: ProcedureGroup; canManage: boolean; onRemove: () => void }) {
  const api = useApi();
  const [renaming, setRenaming] = useState(false);
  const [name, setName] = useState(group.name);
  const rename = useGroupChange(
    async () => {
      await api.PUT('/procedure-groups/{group}', { params: { path: { group: group.id } }, body: { version: group.version, name } });
    },
    () => setRenaming(false),
  );

  if (renaming) {
    return (
      <li className="border-b border-[#EEF2F5] px-5 py-3 last:border-b-0">
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            rename.mutate(undefined);
          }}
        >
          <Field label="Nome do grupo" value={name} maxLength={100} onChange={(event) => setName(event.target.value)} className="flex-[1_1_240px]" error={rename.isError ? firstError(rename.error) : undefined} />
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
      </li>
    );
  }

  return (
    <li className="flex flex-wrap items-center gap-x-3.5 gap-y-2 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0 hover:bg-[#F7FBFC]">
      <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-primary-soft text-[13px] font-bold text-primary-strong">
        {group.name.slice(0, 2).toUpperCase()}
      </span>
      <span className="flex flex-[1_1_200px] flex-col">
        <b className="text-sm font-semibold">{group.name}</b>
        <span className="text-[12.5px] text-text-muted">{count(group.procedures)}</span>
      </span>
      {canManage ? (
        <span className="flex gap-1.5">
          <Button variant="secondary" className={small} aria-label={`Renomear ${group.name}`} onClick={() => setRenaming(true)}>
            Renomear
          </Button>
          {group.procedures === 0 ? (
            <Button variant="secondary" className={`${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`} aria-label={`Excluir ${group.name}`} onClick={onRemove}>
              Excluir
            </Button>
          ) : null}
        </span>
      ) : null}
    </li>
  );
}

function NewGroupCard() {
  const api = useApi();
  const [name, setName] = useState('');
  const create = useGroupChange(
    async () => {
      await api.POST('/procedure-groups', { body: { name } });
    },
    () => setName(''),
  );

  return (
    <Card className="flex flex-[1_1_280px] flex-col gap-3.5 p-5">
      <h2 className="m-0 text-[17px] font-semibold">Novo grupo</h2>
      <form
        aria-label="Novo grupo"
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          create.mutate(undefined);
        }}
      >
        <Field
          label="Nome"
          value={name}
          maxLength={100}
          hint="De 3 a 100 caracteres, sem repetir nome de outro grupo."
          onChange={(event) => setName(event.target.value)}
          error={create.isError ? firstError(create.error) : undefined}
        />
        <Button type="submit" className="self-start" busy={create.isPending}>
          Criar grupo
        </Button>
      </form>
    </Card>
  );
}

function RemoveGroupDialog({ group, onClose }: { group: ProcedureGroup; onClose: () => void }) {
  const api = useApi();
  const remove = useGroupChange(async () => {
    await api.DELETE('/procedure-groups/{group}', { params: { path: { group: group.id } }, body: { version: group.version } });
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
 * Tab Grupos (prototype Procedimentos; RN-CAT-001): everyone reads; catalog.manage
 * creates and renames, and removes a group only when it has no procedure.
 */
export function ProcedureGroupsPanel({ groups, canManage }: { groups: ProcedureGroup[]; canManage: boolean }) {
  const [removing, setRemoving] = useState<ProcedureGroup | null>(null);

  return (
    <div className="flex flex-wrap items-start gap-6">
      <section aria-labelledby="h-grupos" className="flex min-w-0 flex-[2_1_480px] flex-col overflow-hidden rounded-[16px] border border-[#E3EAEE] bg-surface shadow-soft">
        <div className="border-b border-[#EEF2F5] px-5 py-4">
          <h2 id="h-grupos" className="m-0 text-[17px] font-semibold">
            Grupos
          </h2>
          <span className="text-[13px] text-text-muted">Organizam os procedimentos na lista e no plano. Só grupo vazio pode ser excluído.</span>
        </div>
        {groups.length === 0 ? (
          <div className="p-5">
            <Notice tone="neutral">Nenhum grupo ainda.</Notice>
          </div>
        ) : (
          <ul aria-label="Grupos de procedimentos" className="m-0 list-none p-0">
            {groups.map((group) => (
              <GroupRow key={`${group.id}-${group.version}`} group={group} canManage={canManage} onRemove={() => setRemoving(group)} />
            ))}
          </ul>
        )}
      </section>
      {canManage ? <NewGroupCard /> : null}
      {removing ? <RemoveGroupDialog group={removing} onClose={() => setRemoving(null)} /> : null}
    </div>
  );
}
