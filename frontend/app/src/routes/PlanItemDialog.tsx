import type { PlanFace, PlanRegion } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal } from '@odontoapp/ui';
import { useId, useState } from 'react';
import { brl, folded, moneyInput, parseMoney, useProcedures } from '../catalog';
import { DESCRIPTION_MAX, FACES, MAX_QUANTITY, parseTeeth, REGION_LABELS, REGIONS } from '../plans';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

/** An item of the quote being edited: id when it is already in the plan, else only the procedure (T-271). */
export interface PlanItemDraft {
  key: number;
  id: string | null;
  procedure_id: string;
  description: string;
  unit_price_cents: number;
  quantity: number;
  teeth: number[];
  region: PlanRegion | null;
  faces: PlanFace[];
}

type Place = 'none' | 'teeth' | 'region';

/**
 * Adds or edits an item of the quote (RN-PLA-010, 011, 013; no detailed
 * prototype, proposal accepted on 2026-12-26). A new item picks one of the
 * active procedures with a price in the plan's table (RN-PLA-003, RN-CAT-015)
 * and copies its name and price, both editable here; the place is teeth (FDI)
 * with faces, a region, or none. Every broken field shows at once.
 */
export function PlanItemDialog({
  tableId,
  item,
  addLabel = 'Adicionar ao orçamento',
  onSave,
  onClose,
}: {
  tableId: string;
  item: PlanItemDraft | null;
  addLabel?: string;
  onSave: (item: Omit<PlanItemDraft, 'key'>) => void;
  onClose: () => void;
}) {
  const id = useId();
  const procedures = useProcedures(tableId);
  const offered = (procedures.data ?? []).filter((procedure) => procedure.active && procedure.price_cents !== null && procedure.price_cents !== undefined);
  const [search, setSearch] = useState('');
  const [procedureId, setProcedureId] = useState(item?.procedure_id ?? '');
  const [description, setDescription] = useState(item?.description ?? '');
  const [place, setPlace] = useState<Place>(item === null ? 'none' : item.region !== null ? 'region' : item.teeth.length > 0 ? 'teeth' : 'none');
  const [teeth, setTeeth] = useState(item?.teeth.join(', ') ?? '');
  const [faces, setFaces] = useState<PlanFace[]>(item?.faces ?? []);
  const [region, setRegion] = useState<PlanRegion>(item?.region ?? 'whole_mouth');
  const [quantity, setQuantity] = useState(String(item?.quantity ?? 1));
  const [price, setPrice] = useState(item === null ? '' : moneyInput(item.unit_price_cents));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const found = offered.filter((procedure) => procedure.id === procedureId || folded(procedure.name).includes(folded(search.trim())));
  const fixedName = item === null ? null : (offered.find((procedure) => procedure.id === item.procedure_id)?.name ?? item.description);

  const pick = (value: string) => {
    const previous = offered.find((procedure) => procedure.id === procedureId);
    const next = offered.find((procedure) => procedure.id === value);
    setProcedureId(value);
    if (next === undefined) return;
    if (description.trim() === '' || description === previous?.name) setDescription(next.name);
    setPrice(moneyInput(next.price_cents));
  };

  const submit = () => {
    const found: Record<string, string> = {};
    const chosenTeeth = place === 'teeth' ? parseTeeth(teeth) : [];
    const count = /^\d{1,2}$/.test(quantity.trim()) ? Number(quantity.trim()) : NaN;
    const cents = parseMoney(price);
    if (procedureId === '') found['procedure_id'] = 'Escolha o procedimento.';
    if (description.trim() === '') found['description'] = 'Informe a descrição.';
    if (place === 'teeth' && (chosenTeeth === null || chosenTeeth.length === 0)) found['teeth'] = 'Dente inválido: use a numeração FDI (11 a 48 ou 51 a 85).';
    if (!(count >= 1 && count <= MAX_QUANTITY)) found['quantity'] = 'A quantidade vai de 1 a 99.';
    if (cents === null || cents === undefined) found['unit_price_cents'] = 'O valor vai de R$ 0,00 a R$ 9.999.999,99.';
    setErrors(found);
    if (Object.keys(found).length > 0 || chosenTeeth === null || cents === null || cents === undefined) return;

    onSave({
      id: item?.id ?? null,
      procedure_id: procedureId,
      description: description.trim(),
      unit_price_cents: cents,
      quantity: count,
      teeth: chosenTeeth,
      region: place === 'region' ? region : null,
      faces: place === 'teeth' ? FACES.map((face) => face.code).filter((code) => faces.includes(code)) : [],
    });
  };

  return (
    <Modal
      wide
      title={item === null ? 'Adicionar procedimento' : 'Editar procedimento'}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button onClick={submit}>{item === null ? addLabel : 'Salvar procedimento'}</Button>
        </>
      }
    >
      <div className="flex flex-col gap-3.5">
        {item === null ? (
          <>
            <Field label="Buscar procedimento" type="search" value={search} onChange={(event) => setSearch(event.target.value)} />
            {procedures.isError ? <ErrorBox title={errorText(procedures.error)} /> : null}
            <SelectField label="Procedimento" value={procedureId} onChange={pick} error={errors['procedure_id']} hint="Só os procedimentos ativos com preço na tabela do plano.">
              <option value="">{procedures.isPending ? 'Carregando…' : found.length === 0 ? 'Nenhum procedimento com esse nome' : 'Escolha o procedimento'}</option>
              {found.map((procedure) => (
                <option key={procedure.id} value={procedure.id}>
                  {procedure.name} · {brl(procedure.price_cents ?? 0)}
                </option>
              ))}
            </SelectField>
          </>
        ) : (
          <p className="m-0 text-sm">
            <span className="text-text-muted">Procedimento: </span>
            {fixedName}
          </p>
        )}
        <Field label="Descrição" value={description} maxLength={DESCRIPTION_MAX} onChange={(event) => setDescription(event.target.value)} error={errors['description']} hint="Muda só neste plano, não no catálogo." />

        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
          <legend className="mb-1 text-sm font-medium">Onde</legend>
          <span className="flex flex-wrap gap-4">
            {(
              [
                ['none', 'Sem dente ou região'],
                ['teeth', 'Dente(s)'],
                ['region', 'Região'],
              ] as const
            ).map(([value, label]) => (
              <label key={value} className="flex min-h-11 items-center gap-2 text-sm">
                <input type="radio" name={`${id}-place`} checked={place === value} onChange={() => setPlace(value)} />
                {label}
              </label>
            ))}
          </span>
          {place === 'teeth' ? (
            <div className="flex flex-col gap-2">
              <Field label="Dentes (FDI)" value={teeth} onChange={(event) => setTeeth(event.target.value)} error={errors['teeth']} hint="Separe por vírgula: 26, 27." className="max-w-[260px]" />
              <fieldset className="m-0 flex flex-wrap gap-3 border-0 p-0">
                <legend className="mb-1 text-[13px] text-text-muted">Faces (opcional)</legend>
                {FACES.map((face) => (
                  <label key={face.code} className="flex min-h-11 items-center gap-1.5 text-sm">
                    <input type="checkbox" checked={faces.includes(face.code)} onChange={(event) => setFaces(event.target.checked ? [...faces, face.code] : faces.filter((code) => code !== face.code))} />
                    {face.label}
                  </label>
                ))}
              </fieldset>
            </div>
          ) : place === 'region' ? (
            <SelectField label="Região" value={region} onChange={(value) => setRegion(value as PlanRegion)} className="max-w-[260px]">
              {REGIONS.map((option) => (
                <option key={option} value={option}>
                  {REGION_LABELS[option]}
                </option>
              ))}
            </SelectField>
          ) : null}
        </fieldset>

        <span className="flex flex-wrap gap-3">
          <Field label="Quantidade" inputMode="numeric" value={quantity} onChange={(event) => setQuantity(event.target.value)} error={errors['quantity']} className="w-[140px]" />
          <Field label="Valor unitário (R$)" inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} error={errors['unit_price_cents']} className="w-[200px]" />
        </span>
      </div>
    </Modal>
  );
}
