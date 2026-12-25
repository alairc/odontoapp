import type { CatalogProcedure, PriceTable, ProcedureGroup } from '@odontoapp/api-client';
import { Button, ErrorBox, Notice, Tag, type Tone } from '@odontoapp/ui';
import { useMemo, useState } from 'react';
import { brl, folded, usePriceTables, useProcedureGroups, useProcedures } from '../catalog';
import { CATALOG_MANAGE } from '../clinical';
import { useMyPermissions } from '../patients';
import { errorText } from './PatientsPage';
import { AdjustmentDialog, PriceDialog, ProcedureDialog, RemoveProcedureDialog, RemoveTableDialog, TableDialog, useReactivation, useTableActivation } from './ProcedureDialogs';
import { ProcedureGroupsPanel } from './ProcedureGroupsPanel';
import { SelectField } from './userParts';

const PAGE = 50;
const small = 'h-8 px-2.5 text-[13px] wide:h-8';

type Dialog =
  | { kind: 'new-table' }
  | { kind: 'rename-table' }
  | { kind: 'remove-table' }
  | { kind: 'new-procedure' }
  | { kind: 'edit'; procedure: CatalogProcedure }
  | { kind: 'price'; procedure: CatalogProcedure }
  | { kind: 'remove'; procedure: CatalogProcedure }
  | { kind: 'adjust' };

function tableSub(table: PriceTable): string {
  if (table.particular) return 'Padrão da clínica · não pode ser excluída';

  return table.active ? 'Preços combinados com o convênio' : 'Inativa: não aparece no cadastro de novos pacientes';
}

/** The cards of the price tables; the chosen one shows the procedures and its prices. */
function TableCards({ tables, chosen, missing, onPick }: { tables: PriceTable[]; chosen: PriceTable; missing: number; onPick: (id: string) => void }) {
  return (
    <div role="group" aria-label="Tabelas de preço" className="flex flex-wrap gap-3">
      {tables.map((table) => {
        const selected = table.id === chosen.id;
        let tag: { text: string; tone: Tone } | null = null;
        if (table.particular) tag = { text: 'Padrão', tone: 'primary' };
        else if (!table.active) tag = { text: 'Inativa', tone: 'neutral' };
        if (selected && missing > 0 && table.active) tag = { text: `${missing} sem preço`, tone: 'warning' };

        return (
          <button
            key={table.id}
            type="button"
            aria-pressed={selected}
            onClick={() => onPick(table.id)}
            className={`flex min-w-[220px] flex-[0_1_280px] flex-col gap-1 rounded-[14px] bg-surface px-4 py-3 text-left ${
              selected ? 'border-2 border-primary shadow-[0_4px_16px_rgba(11,110,127,.14)]' : 'border border-[#E3EAEE] shadow-soft'
            }`}
          >
            <span className="flex items-center justify-between gap-2">
              <b className={`text-[15px] font-semibold ${table.active ? 'text-text' : 'text-text-muted'}`}>{table.name}</b>
              {tag ? <Tag tone={tag.tone}>{tag.text}</Tag> : null}
            </span>
            <span className="text-[12.5px] text-text-muted">{tableSub(table)}</span>
          </button>
        );
      })}
    </div>
  );
}

/** What catalog.manage does with the chosen insurance table (RN-CAT-003, RN-CAT-014). */
function TableActions({ table, onRename, onRemove }: { table: PriceTable; onRename: () => void; onRemove: () => void }) {
  const activation = useTableActivation(table);

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <span className="mr-1 text-[13px] text-text-muted">Tabela {table.name}:</span>
        <Button variant="secondary" className={small} onClick={onRename}>
          Renomear
        </Button>
        <Button variant="secondary" className={small} busy={activation.isPending} onClick={() => activation.mutate(undefined)}>
          {table.active ? 'Inativar' : 'Reativar'}
        </Button>
        <Button variant="secondary" className={`${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`} onClick={onRemove}>
          Excluir tabela
        </Button>
      </div>
      {activation.isError ? <ErrorBox title={errorText(activation.error)} /> : null}
    </div>
  );
}

function situation(procedure: CatalogProcedure): { text: string; tone: Tone } {
  if (!procedure.active) return { text: 'Inativo', tone: 'neutral' };

  return procedure.price_cents === null || procedure.price_cents === undefined ? { text: 'Falta preço', tone: 'warning' } : { text: 'Ativo', tone: 'success' };
}

function ProcedureRow({ procedure, group, canManage, onAction }: { procedure: CatalogProcedure; group: string; canManage: boolean; onAction: (kind: 'edit' | 'price' | 'reactivate') => void }) {
  const noPrice = procedure.price_cents === null || procedure.price_cents === undefined;
  const state = situation(procedure);
  const muted = procedure.active ? '' : 'text-text-muted';
  const action = !procedure.active ? 'reactivate' : noPrice ? 'price' : 'edit';
  const label = { reactivate: 'Reativar', price: 'Definir preço', edit: 'Editar' }[action];

  return (
    <li className={`flex flex-wrap items-center gap-x-4 gap-y-1.5 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0 ${procedure.active ? 'bg-surface' : 'bg-[#FAFBFC]'}`}>
      <span className={`w-[72px] shrink-0 font-mono text-[13px] font-semibold ${procedure.active ? 'text-primary-strong' : 'text-text-muted'}`}>{procedure.code ?? '—'}</span>
      <span className="flex min-w-0 flex-[1_1_240px] flex-col">
        <span className={`text-sm font-medium ${muted}`}>{procedure.name}</span>
        <span className="text-[12px] text-text-muted">TUSS {procedure.tuss_code ?? '—'}</span>
      </span>
      <span className="w-[130px] shrink-0 text-[13px] text-text-muted">{group}</span>
      <span className={`w-[110px] shrink-0 text-right text-sm font-semibold tabular-nums ${noPrice ? 'text-warning-strong' : muted}`}>{noPrice ? 'Sem preço' : brl(procedure.price_cents ?? 0)}</span>
      <span className="w-[100px] shrink-0">
        <Tag tone={state.tone}>{state.text}</Tag>
      </span>
      {canManage ? (
        <Button variant={action === 'price' ? 'primary' : 'secondary'} className={`${small} w-[116px]`} aria-label={`${label} ${procedure.name}`} onClick={() => onAction(action)}>
          {label}
        </Button>
      ) : null}
    </li>
  );
}

/** The tab Procedimentos: the tables, the filters and the procedures with their price in the chosen table. */
function ProceduresTab({ tables, groups, canManage }: { tables: PriceTable[]; groups: ProcedureGroup[]; canManage: boolean }) {
  const [chosenId, setChosenId] = useState<string | null>(null);
  const chosen = tables.find((table) => table.id === chosenId) ?? tables[0];
  const procedures = useProcedures(chosen?.id);
  const [query, setQuery] = useState('');
  const [groupId, setGroupId] = useState('');
  const [inactive, setInactive] = useState(true);
  const [shown, setShown] = useState(PAGE);
  const [dialog, setDialog] = useState<Dialog | null>(null);
  const [applied, setApplied] = useState<number | null>(null);
  const [reactivating, setReactivating] = useState<CatalogProcedure | null>(null);
  const groupName = useMemo(() => new Map(groups.map((group) => [group.id, group.name])), [groups]);
  const all = procedures.data ?? [];
  const missing = all.filter((procedure) => procedure.active && (procedure.price_cents === null || procedure.price_cents === undefined)).length;
  const term = folded(query.trim());
  const list = all.filter(
    (procedure) =>
      (inactive || procedure.active) &&
      (groupId === '' || procedure.group_id === groupId) &&
      (term === '' || folded(procedure.name).includes(term) || folded(procedure.code ?? '').includes(term) || (procedure.tuss_code ?? '').includes(term)),
  );
  const visible = list.slice(0, shown);
  const filtered = query !== '' || groupId !== '' || !inactive;
  const close = () => setDialog(null);

  if (!chosen) return <Notice tone="neutral">Nenhuma tabela de preço.</Notice>;

  return (
    <>
      <TableCards
        tables={tables}
        chosen={chosen}
        missing={missing}
        onPick={(id) => {
          setChosenId(id);
          setShown(PAGE);
          setApplied(null);
        }}
      />
      {canManage ? (
        <div className="flex flex-wrap items-center gap-3">
          <Button variant="secondary" onClick={() => setDialog({ kind: 'new-table' })}>
            + Nova tabela de convênio
          </Button>
          {chosen.particular ? null : <TableActions table={chosen} onRename={() => setDialog({ kind: 'rename-table' })} onRemove={() => setDialog({ kind: 'remove-table' })} />}
        </div>
      ) : null}
      {applied !== null ? (
        <Notice tone="success" live>
          Reajuste aplicado a {applied === 1 ? '1 procedimento' : `${applied} procedimentos`}.
        </Notice>
      ) : null}

      <section aria-label={`Procedimentos da tabela ${chosen.name}`} className="flex flex-col overflow-hidden rounded-[16px] border border-[#E3EAEE] bg-surface shadow-soft">
        <div className="flex flex-wrap items-end gap-3 border-b border-[#EEF2F5] px-5 py-4">
          <label className="flex flex-[1_1_240px] flex-col gap-1">
            <span className="text-[13px] font-medium">Buscar</span>
            <input
              type="search"
              value={query}
              placeholder="Nome, código ou TUSS"
              onChange={(event) => {
                setQuery(event.target.value);
                setShown(PAGE);
              }}
              className="h-11 rounded-control border border-border-input bg-surface px-3 text-sm wide:h-10"
            />
          </label>
          <SelectField
            label="Grupo"
            value={groupId}
            className="flex-[0_1_200px]"
            onChange={(value) => {
              setGroupId(value);
              setShown(PAGE);
            }}
          >
            <option value="">Todos os grupos</option>
            {groups.map((group) => (
              <option key={group.id} value={group.id}>
                {group.name}
              </option>
            ))}
          </SelectField>
          <button type="button" role="switch" aria-checked={inactive} onClick={() => setInactive(!inactive)} className="flex h-11 items-center gap-2.5 border-0 bg-transparent px-1 text-sm wide:h-10">
            <span aria-hidden="true" className={`relative h-6 w-[42px] shrink-0 rounded-full ${inactive ? 'bg-primary' : 'bg-[#7D8FA0]'}`}>
              <i className={`absolute left-[3px] top-[3px] size-[18px] rounded-full bg-surface ${inactive ? 'translate-x-[18px]' : ''}`} />
            </span>
            Mostrar inativos
          </button>
          {canManage ? (
            <span className="ml-auto flex gap-2">
              <Button
                variant="secondary"
                onClick={() => {
                  setApplied(null);
                  setDialog({ kind: 'adjust' });
                }}
              >
                Reajustar tabela
              </Button>
              <Button disabled={groups.length === 0} onClick={() => setDialog({ kind: 'new-procedure' })}>
                + Novo procedimento
              </Button>
            </span>
          ) : null}
        </div>
        {reactivating ? (
          <div className="px-5 pt-4">
            <ErrorBox title={`Não foi possível reativar ${reactivating.name}. Tente de novo.`} />
          </div>
        ) : null}

        {procedures.isPending ? (
          <p role="status" className="m-0 px-5 py-6 text-text-muted">
            Carregando…
          </p>
        ) : procedures.isError ? (
          <div className="p-5">
            <ErrorBox title={errorText(procedures.error)} />
          </div>
        ) : list.length === 0 ? (
          <div className="flex flex-col items-center gap-2 px-5 py-10 text-center">
            <b className="text-[15px]">Nenhum procedimento encontrado</b>
            <span className="text-sm text-text-muted">{filtered ? 'Confira a busca e o grupo, ou ligue "Mostrar inativos".' : 'O catálogo ainda não tem procedimentos.'}</span>
            {filtered ? (
              <Button
                variant="secondary"
                className={small}
                onClick={() => {
                  setQuery('');
                  setGroupId('');
                  setInactive(true);
                }}
              >
                Limpar filtros
              </Button>
            ) : null}
          </div>
        ) : (
          <>
            <ul aria-label="Procedimentos" className="m-0 list-none p-0">
              {visible.map((procedure) => (
                <ReactivatableRow
                  key={`${procedure.id}-${procedure.version}-${procedure.price_cents ?? 'x'}`}
                  procedure={procedure}
                  group={groupName.get(procedure.group_id) ?? '—'}
                  canManage={canManage}
                  onOpen={(kind) => {
                    setReactivating(null);
                    setDialog({ kind, procedure });
                  }}
                  onFailed={setReactivating}
                />
              ))}
            </ul>
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[#EEF2F5] px-5 py-3 text-[13px] text-text-muted">
              <span>
                Mostrando 1–{visible.length} de {list.length} {list.length === 1 ? 'procedimento' : 'procedimentos'}
              </span>
              {visible.length < list.length ? (
                <Button variant="secondary" className={small} onClick={() => setShown(shown + PAGE)}>
                  Mostrar mais procedimentos
                </Button>
              ) : null}
            </div>
          </>
        )}
      </section>

      <div className="rounded-xl bg-background px-3.5 py-3 text-[13px] leading-normal text-neutral-strong">
        Cada convênio atendido tem a sua tabela de preço; a Particular não pode ser excluída. No cadastro do paciente, o convênio é escolhido entre estas tabelas. &quot;Código&quot; é interno da clínica. &quot;TUSS&quot; é opcional, para o
        faturamento de convênio, e não é conferido com a tabela oficial.
      </div>

      {dialog?.kind === 'new-table' ? <TableDialog onClose={close} onCreated={setChosenId} /> : null}
      {dialog?.kind === 'rename-table' ? <TableDialog table={chosen} onClose={close} /> : null}
      {dialog?.kind === 'remove-table' ? <RemoveTableDialog table={chosen} onClose={close} onRemoved={() => setChosenId(null)} /> : null}
      {dialog?.kind === 'new-procedure' ? <ProcedureDialog groups={groups} table={chosen} onClose={close} /> : null}
      {dialog?.kind === 'edit' ? <ProcedureDialog groups={groups} table={chosen} procedure={dialog.procedure} onClose={close} onRemove={() => setDialog({ kind: 'remove', procedure: dialog.procedure })} /> : null}
      {dialog?.kind === 'price' ? <PriceDialog table={chosen} procedure={dialog.procedure} onClose={close} /> : null}
      {dialog?.kind === 'remove' ? <RemoveProcedureDialog procedure={dialog.procedure} onClose={close} /> : null}
      {dialog?.kind === 'adjust' ? <AdjustmentDialog table={chosen} groups={groups} onClose={close} onApplied={setApplied} /> : null}
    </>
  );
}

/** A row whose "Reativar" saves at once (RN-CAT-006); the other actions open a dialog. */
function ReactivatableRow({
  procedure,
  group,
  canManage,
  onOpen,
  onFailed,
}: {
  procedure: CatalogProcedure;
  group: string;
  canManage: boolean;
  onOpen: (kind: 'edit' | 'price') => void;
  onFailed: (procedure: CatalogProcedure) => void;
}) {
  const reactivate = useReactivation(procedure, onFailed);

  return <ProcedureRow procedure={procedure} group={group} canManage={canManage && !reactivate.isPending} onAction={(kind) => (kind === 'reactivate' ? reactivate.mutate(undefined) : onOpen(kind))} />;
}

/**
 * Procedimentos e preços (prototype Procedimentos; PRD-005): the price tables
 * with the procedures and their prices, and the groups. Everyone reads;
 * changing asks catalog.manage (RN-CAT-020).
 */
export function ProceduresPage() {
  const tables = usePriceTables();
  const groups = useProcedureGroups();
  const permissions = useMyPermissions();
  const canManage = (permissions.data ?? []).includes(CATALOG_MANAGE);
  const [tab, setTab] = useState<'proc' | 'groups'>('proc');

  return (
    <>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Procedimentos e preços</h1>
        <span className="text-sm text-text-muted">O que a clínica faz e quanto cobra em cada tabela</span>
      </div>

      <div role="tablist" aria-label="Catálogo" className="flex gap-1 self-start rounded-xl bg-[#EEF2F5] p-1">
        {(
          [
            ['proc', 'Procedimentos'],
            ['groups', 'Grupos'],
          ] as const
        ).map(([key, label]) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={tab === key}
            onClick={() => setTab(key)}
            className={`h-9 rounded-lg border-0 px-4 text-[13.5px] ${tab === key ? 'bg-surface font-semibold text-primary-strong shadow-[0_1px_3px_rgba(16,40,48,.12)]' : 'bg-transparent font-medium text-neutral-strong'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {tables.isPending || groups.isPending ? (
        <p role="status" className="m-0 text-text-muted">
          Carregando…
        </p>
      ) : tables.isError || groups.isError ? (
        <ErrorBox title={errorText(tables.error ?? groups.error)} />
      ) : tab === 'proc' ? (
        <ProceduresTab tables={tables.data} groups={groups.data} canManage={canManage} />
      ) : (
        <ProcedureGroupsPanel groups={groups.data} canManage={canManage} />
      )}
    </>
  );
}
