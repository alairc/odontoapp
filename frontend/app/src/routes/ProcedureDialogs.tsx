import type { AdjustmentPreview, CatalogProcedure, PriceTable, ProcedureGroup } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { brl, moneyInput, parseMoney, PRICE_TABLES_KEY, PROCEDURE_GROUPS_KEY, PROCEDURES_KEY } from '../catalog';
import { fieldErrors } from '../forms';
import { errorText } from './PatientsPage';
import { firstError } from './ProcedureGroupsPanel';
import { SelectField } from './userParts';

export const INVALID_PRICE = 'Valor inválido. Use, por exemplo, 220,00.';

/** Saves and reloads the tables, the groups (their counts) and the procedures. */
function useCatalogChange<T, R = unknown>(send: (input: T) => Promise<R>, onDone?: (result: R) => void) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: send,
    onSuccess: async (result) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: PRICE_TABLES_KEY }),
        queryClient.invalidateQueries({ queryKey: PROCEDURE_GROUPS_KEY }),
        queryClient.invalidateQueries({ queryKey: PROCEDURES_KEY }),
      ]);
      onDone?.(result);
    },
  });
}

/** New insurance table, or the name of one (RN-CAT-003): from 3 to 100 characters, unique. */
export function TableDialog({ table, onClose, onCreated }: { table?: PriceTable; onClose: () => void; onCreated?: (id: string) => void }) {
  const api = useApi();
  const [name, setName] = useState(table?.name ?? '');
  const save = useCatalogChange(
    async (): Promise<string | null> => {
      if (table) {
        await api.PUT('/price-tables/{table}', { params: { path: { table: table.id } }, body: { version: table.version, name, active: table.active } });

        return table.id;
      }
      const { data } = await api.POST('/price-tables', { body: { name } });

      return data?.data.id ?? null;
    },
    (id) => {
      if (!table && id !== null) onCreated?.(id);
      onClose();
    },
  );

  return (
    <Modal
      title={table ? `Renomear a tabela ${table.name}` : 'Nova tabela de convênio'}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="tabela" busy={save.isPending}>
            {table ? 'Salvar' : 'Criar tabela'}
          </Button>
        </>
      }
    >
      <form
        id="tabela"
        className="flex flex-col gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          save.mutate(undefined);
        }}
      >
        <Field
          label="Nome do convênio"
          value={name}
          maxLength={100}
          hint="De 3 a 100 caracteres, sem repetir outra tabela."
          onChange={(event) => setName(event.target.value)}
          error={save.isError ? firstError(save.error) : undefined}
        />
        {table ? null : <span className="text-[12.5px] text-text-muted">A tabela nasce sem preços: defina cada um na lista, em &quot;Definir preço&quot;.</span>}
      </form>
    </Modal>
  );
}

/** Inactivates or reactivates an insurance table at once (RN-CAT-014). */
export function useTableActivation(table: PriceTable) {
  const api = useApi();

  return useCatalogChange(async () => {
    await api.PUT('/price-tables/{table}', { params: { path: { table: table.id } }, body: { version: table.version, name: table.name, active: !table.active } });
  });
}

/** Reactivates a procedure at once, with what it has (RN-CAT-006). */
export function useReactivation(procedure: CatalogProcedure, onFailed: (procedure: CatalogProcedure) => void) {
  const api = useApi();
  const mutation = useCatalogChange(async () => {
    await api.PUT('/procedures/{procedure}', {
      params: { path: { procedure: procedure.id } },
      body: { version: procedure.version, group_id: procedure.group_id, name: procedure.name, code: procedure.code, tuss_code: procedure.tuss_code, active: true },
    });
  });

  return { ...mutation, mutate: (input: undefined) => mutation.mutate(input, { onError: () => onFailed(procedure) }) };
}

/** Removes an insurance table; one used by patients answers PRICE_TABLE_IN_USE (RN-CAT-014). */
export function RemoveTableDialog({ table, onClose, onRemoved }: { table: PriceTable; onClose: () => void; onRemoved: () => void }) {
  const api = useApi();
  const remove = useCatalogChange(
    async () => {
      await api.DELETE('/price-tables/{table}', { params: { path: { table: table.id } }, body: { version: table.version } });
    },
    () => {
      onRemoved();
      onClose();
    },
  );

  return (
    <Modal
      alert
      title={`Excluir a tabela ${table.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate(undefined)}>
            Excluir tabela
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">Os preços dela saem junto. Tabela usada por algum paciente não é excluída: inative-a.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

/** Sets or takes away the price of a procedure in a table (RN-CAT-015): empty = sem preço. */
async function sendPrice(api: ReturnType<typeof useApi>, table: PriceTable, procedureId: string, cents: number | null) {
  await api.PUT('/price-tables/{table}/prices/{procedure}', { params: { path: { table: table.id, procedure: procedureId } }, body: { price_cents: cents } });
}

export function PriceDialog({ table, procedure, onClose }: { table: PriceTable; procedure: CatalogProcedure; onClose: () => void }) {
  const api = useApi();
  const [price, setPrice] = useState(moneyInput(procedure.price_cents));
  const [invalid, setInvalid] = useState(false);
  const save = useCatalogChange(async (cents: number | null) => sendPrice(api, table, procedure.id, cents), onClose);

  return (
    <Modal
      title={`Preço de ${procedure.name}`}
      subtitle={`Tabela ${table.name}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="preco" busy={save.isPending}>
            Salvar preço
          </Button>
        </>
      }
    >
      <form
        id="preco"
        className="flex flex-col gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          const cents = parseMoney(price);
          setInvalid(cents === undefined);
          if (cents !== undefined) save.mutate(cents);
        }}
      >
        <Field
          label="Preço (R$)"
          inputMode="decimal"
          value={price}
          onChange={(event) => setPrice(event.target.value)}
          hint="Vazio deixa o procedimento sem preço nesta tabela. R$ 0,00 é um preço."
          error={invalid ? INVALID_PRICE : save.isError ? firstError(save.error) : undefined}
        />
      </form>
    </Modal>
  );
}

type ProcedureFields = { group_id: string; name: string; code: string; tuss_code: string };

/**
 * New procedure, or the edition of one with its price in the table shown
 * (RN-CAT-002, RN-CAT-015). Editing also inactivates; removing asks first.
 */
export function ProcedureDialog({
  groups,
  table,
  procedure,
  onClose,
  onRemove,
}: {
  groups: ProcedureGroup[];
  table: PriceTable;
  procedure?: CatalogProcedure;
  onClose: () => void;
  onRemove?: () => void;
}) {
  const api = useApi();
  const [fields, setFields] = useState<ProcedureFields>({
    group_id: procedure?.group_id ?? groups[0]?.id ?? '',
    name: procedure?.name ?? '',
    code: procedure?.code ?? '',
    tuss_code: procedure?.tuss_code ?? '',
  });
  const [price, setPrice] = useState(moneyInput(procedure?.price_cents));
  const [invalidPrice, setInvalidPrice] = useState(false);
  const set = (key: keyof ProcedureFields) => (value: string) => setFields((old) => ({ ...old, [key]: value }));
  const body = (active: boolean) => ({ group_id: fields.group_id, name: fields.name, code: fields.code === '' ? null : fields.code, tuss_code: fields.tuss_code === '' ? null : fields.tuss_code, active });
  const save = useCatalogChange(async (input: { active: boolean; cents?: number | null }) => {
    if (!procedure) {
      await api.POST('/procedures', { body: body(true) });

      return;
    }
    const changed =
      input.active !== procedure.active ||
      fields.group_id !== procedure.group_id ||
      fields.name !== procedure.name ||
      fields.code !== (procedure.code ?? '') ||
      fields.tuss_code !== (procedure.tuss_code ?? '');
    if (changed) await api.PUT('/procedures/{procedure}', { params: { path: { procedure: procedure.id } }, body: { version: procedure.version, ...body(input.active) } });
    if (input.cents !== undefined && input.cents !== (procedure.price_cents ?? null)) await sendPrice(api, table, procedure.id, input.cents);
  }, onClose);
  const errors = save.isError ? fieldErrors(save.error) : {};
  const bound = ['group_id', 'name', 'code', 'tuss_code', 'price_cents'].some((key) => errors[key] !== undefined);
  const submit = (active: boolean) => {
    if (!procedure) {
      save.mutate({ active });

      return;
    }
    const cents = parseMoney(price);
    setInvalidPrice(cents === undefined);
    if (cents !== undefined) save.mutate({ active, cents });
  };

  return (
    <Modal
      title={procedure ? `Editar ${procedure.name}` : 'Novo procedimento'}
      onClose={onClose}
      actions={
        <>
          {procedure ? (
            <span className="mr-auto flex gap-2">
              <Button variant="secondary" busy={save.isPending} onClick={() => submit(false)}>
                Inativar
              </Button>
              <Button variant="secondary" className="border-[#E9B9B4] text-danger hover:bg-danger-soft" onClick={onRemove}>
                Excluir
              </Button>
            </span>
          ) : null}
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="procedimento" busy={save.isPending}>
            {procedure ? 'Salvar' : 'Criar procedimento'}
          </Button>
        </>
      }
    >
      <form
        id="procedimento"
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          submit(procedure?.active ?? true);
        }}
      >
        {save.isError && !bound ? <ErrorBox title={errorText(save.error)} /> : null}
        <SelectField label="Grupo" value={fields.group_id} onChange={set('group_id')} error={errors.group_id}>
          {groups.map((group) => (
            <option key={group.id} value={group.id}>
              {group.name}
            </option>
          ))}
        </SelectField>
        <Field label="Nome" value={fields.name} maxLength={150} hint="De 5 a 150 caracteres." onChange={(event) => set('name')(event.target.value)} error={errors.name} />
        <div className="grid grid-cols-2 gap-3">
          <Field label="Código" value={fields.code} maxLength={20} hint="Interno da clínica, até 20." onChange={(event) => set('code')(event.target.value)} error={errors.code} />
          <Field label="TUSS (opcional)" inputMode="numeric" value={fields.tuss_code} maxLength={10} hint="Só números, até 10." onChange={(event) => set('tuss_code')(event.target.value)} error={errors.tuss_code} />
        </div>
        {procedure ? (
          <Field
            label={`Preço na tabela ${table.name} (R$)`}
            inputMode="decimal"
            value={price}
            onChange={(event) => setPrice(event.target.value)}
            hint="Vazio deixa sem preço nesta tabela."
            error={invalidPrice ? INVALID_PRICE : errors.price_cents}
          />
        ) : (
          <span className="text-[12.5px] text-text-muted">O preço de cada tabela se define depois, na lista, em &quot;Definir preço&quot;.</span>
        )}
      </form>
    </Modal>
  );
}

export function RemoveProcedureDialog({ procedure, onClose }: { procedure: CatalogProcedure; onClose: () => void }) {
  const api = useApi();
  const remove = useCatalogChange(async () => {
    await api.DELETE('/procedures/{procedure}', { params: { path: { procedure: procedure.id } }, body: { version: procedure.version } });
  }, onClose);

  return (
    <Modal
      alert
      title={`Excluir ${procedure.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate(undefined)}>
            Excluir procedimento
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">O procedimento e os preços dele saem do catálogo. Para só tirá-lo dos novos planos, use &quot;Inativar&quot;.</p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

/**
 * Reajuste em lote (RN-CAT-007): the server computes before → after over the
 * active procedures with a price in the table (of a group, or all); each
 * "after" may be corrected before confirming, and the confirmation is all or
 * nothing (ADJUSTMENT_STALE when a price changed meanwhile).
 */
export function AdjustmentDialog({ table, groups, onClose, onApplied }: { table: PriceTable; groups: ProcedureGroup[]; onClose: () => void; onApplied: (count: number) => void }) {
  const api = useApi();
  const [percent, setPercent] = useState('');
  const [groupId, setGroupId] = useState('');
  const [preview, setPreview] = useState<AdjustmentPreview | null>(null);
  const [after, setAfter] = useState<Record<string, string>>({});
  const [invalid, setInvalid] = useState<string[]>([]);
  const calculate = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/price-tables/{table}/adjustments/preview', { params: { path: { table: table.id } }, body: { percent, group_id: groupId === '' ? null : groupId } });

      return data?.data ?? null;
    },
    onSuccess: (data) => {
      setPreview(data);
      setAfter(Object.fromEntries((data?.items ?? []).map((item) => [item.procedure_id, moneyInput(item.after_cents)])));
      setInvalid([]);
      apply.reset();
    },
  });
  const apply = useCatalogChange(
    async (items: { procedure_id: string; before_cents: number; after_cents: number }[]) => {
      const { data } = await api.POST('/price-tables/{table}/adjustments', { params: { path: { table: table.id } }, body: { percent: preview?.percent ?? percent, items } });

      return data?.data.adjusted ?? items.length;
    },
    (count) => {
      onApplied(count);
      onClose();
    },
  );
  const stale = () => {
    setPreview(null);
    apply.reset();
  };
  const items = preview?.items ?? [];

  return (
    <Modal
      wide
      title={`Reajustar tabela ${table.name}`}
      subtitle="Só procedimentos ativos com preço nesta tabela. Você pode corrigir um valor antes de confirmar."
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button
            disabled={preview === null}
            busy={apply.isPending}
            onClick={() => {
              const parsed = items.map((item) => ({ item, cents: parseMoney(after[item.procedure_id] ?? '') }));
              const wrong = parsed.filter(({ cents }) => cents === undefined || cents === null).map(({ item }) => item.procedure_id);
              setInvalid(wrong);
              if (wrong.length === 0) apply.mutate(parsed.map(({ item, cents }) => ({ procedure_id: item.procedure_id, before_cents: item.before_cents, after_cents: cents ?? 0 })));
            }}
          >
            {preview === null ? 'Aplicar reajuste' : `Aplicar reajuste a ${items.length} ${items.length === 1 ? 'procedimento' : 'procedimentos'}`}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <form
          aria-label="Percentual do reajuste"
          className="flex flex-wrap items-end gap-3"
          onSubmit={(event) => {
            event.preventDefault();
            calculate.mutate();
          }}
        >
          <Field
            label="Percentual (%)"
            inputMode="decimal"
            value={percent}
            hint="De −50 a 100, até duas casas. Ex.: 10 ou 7,5."
            className="flex-[0_1_200px]"
            onChange={(event) => {
              setPercent(event.target.value);
              stale();
            }}
            error={calculate.isError ? (fieldErrors(calculate.error).percent ?? undefined) : undefined}
          />
          <SelectField
            label="Procedimentos"
            value={groupId}
            className="flex-[1_1_200px]"
            onChange={(value) => {
              setGroupId(value);
              stale();
            }}
          >
            <option value="">Todos os grupos</option>
            {groups.map((group) => (
              <option key={group.id} value={group.id}>
                {group.name}
              </option>
            ))}
          </SelectField>
          <Button type="submit" variant="secondary" busy={calculate.isPending}>
            Calcular prévia
          </Button>
        </form>
        {calculate.isError && fieldErrors(calculate.error).percent === undefined ? <ErrorBox title={firstError(calculate.error)} /> : null}
        {apply.isError ? <ErrorBox title={errorText(apply.error)} /> : null}
        {preview !== null ? (
          <ul aria-label="Prévia do reajuste" className="m-0 flex max-h-[360px] list-none flex-col overflow-y-auto rounded-xl border border-[#E3EAEE] p-0">
            {items.map((item) => (
              <li key={item.procedure_id} className="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-[#EEF2F5] px-4 py-2.5 last:border-b-0">
                <span className="flex-[1_1_220px] text-sm">{item.name}</span>
                <span className="text-sm text-text-muted line-through">{brl(item.before_cents)}</span>
                <span aria-hidden="true" className="text-text-muted">
                  →
                </span>
                <Field
                  label={`Novo preço de ${item.name}`}
                  inputMode="decimal"
                  className="w-[140px] [&_label]:sr-only"
                  value={after[item.procedure_id] ?? ''}
                  onChange={(event) => setAfter((old) => ({ ...old, [item.procedure_id]: event.target.value }))}
                  error={invalid.includes(item.procedure_id) ? INVALID_PRICE : undefined}
                />
              </li>
            ))}
          </ul>
        ) : null}
        <span className="text-[12.5px] text-text-muted">Planos já criados não mudam: cada item guarda o valor do dia em que entrou no plano.</span>
      </div>
    </Modal>
  );
}
