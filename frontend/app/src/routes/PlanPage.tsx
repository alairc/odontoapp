import { isApiError, type PlanDiscount, type TreatmentPlan, type TreatmentPlanItemInput } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice, SaveBar, Tag, type SaveState } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from '@tanstack/react-router';
import { useState, type ReactNode } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi } from '../api';
import { brl, moneyInput, parseMoney, usePriceTables, useProcedures } from '../catalog';
import { initials, useCurrentUser } from '../currentUser';
import { fieldErrors } from '../forms';
import { useMyPermissions, useProfessionals } from '../patients';
import {
  addDays,
  discountCents,
  MAX_PLAN_ITEMS,
  MAX_VALIDITY_DAYS,
  NOTES_MAX,
  parsePercent,
  patientPlansKey,
  percentText,
  placeMark,
  placeText,
  planKey,
  PLANS_CHANGE_RESPONSIBLE,
  usePlan,
} from '../plans';
import { TextAreaField } from './documentParts';
import { usePatient } from './PatientFormPage';
import { errorText } from './PatientsPage';
import { PlanItemDialog, type PlanItemDraft } from './PlanItemDialog';
import { SelectField } from './userParts';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';
const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

let lastKey = 0;
const keyed = (item: TreatmentPlan['items'][number]): PlanItemDraft => ({
  key: ++lastKey,
  id: item.id,
  procedure_id: item.procedure_id,
  description: item.description,
  unit_price_cents: item.unit_price_cents,
  quantity: item.quantity,
  teeth: item.teeth,
  region: item.region,
  faces: item.faces,
});

type DiscountKind = 'none' | 'amount' | 'percent';

const discountText = (discount: PlanDiscount | null) => (discount === null ? '' : discount.kind === 'amount' ? moneyInput(discount.value) : percentText(discount.value).replace('%', ''));

/** The three stages of the prototype; only the quote exists before the TP-2 (RN-PLA-020, 024). */
function Steps({ refused }: { refused: boolean }) {
  const steps = [
    [refused ? 'Orçamento recusado' : 'Orçamento', refused ? 'Não gera parcelas' : 'Itens e valores'],
    ['Aprovação', 'Parcelas combinadas'],
    ['Tratamento e pagamentos', 'Receber e marcar realizado'],
  ] as const;

  return (
    <ol aria-label="Etapas do plano" className="m-0 grid list-none grid-cols-1 gap-2 p-0 sm:grid-cols-3">
      {steps.map(([label, sub], index) => {
        const current = index === 0;

        return (
          <li key={label} aria-current={current ? 'step' : undefined} className={`flex items-center gap-3 rounded-xl px-3.5 py-2.5 ${current ? (refused ? 'bg-[#F4F5F6]' : 'bg-[#E6F2F4]') : ''}`}>
            <span
              aria-hidden="true"
              className={`flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-bold ${current ? (refused ? 'bg-[#555555] text-surface' : 'bg-primary text-surface') : 'bg-[#E3EAEE] text-[#4A5B68]'}`}
            >
              {current && refused ? '✕' : index + 1}
            </span>
            <span className="flex flex-col">
              <span className={`text-sm font-semibold ${current ? 'text-text' : 'text-[#4A5B68]'}`}>{label}</span>
              <span className="text-xs text-text-muted">{sub}</span>
            </span>
          </li>
        );
      })}
    </ol>
  );
}

function Line({ term, children, strong = false }: { term: string; children: ReactNode; strong?: boolean }) {
  return (
    <div className={`flex items-baseline justify-between gap-3 ${strong ? 'border-t border-[#EEF2F5] pt-3 text-base font-semibold' : 'text-sm'}`}>
      <dt className={strong ? '' : 'text-text-muted'}>{term}</dt>
      <dd className="m-0 tabular-nums">{children}</dd>
    </div>
  );
}

/** A confirmation with an action on the server; a refusal shows inside it. */
function ActionDialog({ title, text, action, danger = false, run, onClose, children }: { title: string; text: string; action: string; danger?: boolean; run: () => Promise<void>; onClose: () => void; children?: ReactNode }) {
  const mutation = useMutation({ mutationFn: run });

  return (
    <Modal
      alert={danger}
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
        {children}
        {mutation.isError ? <ErrorBox title={errorText(mutation.error)} /> : null}
      </div>
    </Modal>
  );
}

/**
 * The quote, editable while a draft that the user may edit (RN-PLA-010 to
 * 015, 020; prototype PlanoTratamento, stage "Orçamento"). Everything is kept
 * on the page and saved at once (T-271); the summary follows the items as
 * the server computes it (RN-PLA-012).
 */
function PlanEditor({ plan, patientName, timeZone, canChooseResponsible, justSaved, onSaved }: { plan: TreatmentPlan; patientName: string; timeZone: string; canChooseResponsible: boolean; justSaved: boolean; onSaved: (plan: TreatmentPlan) => void }) {
  const api = useApi();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const professionals = useProfessionals();
  const tables = usePriceTables();
  const editable = plan.may_edit;
  const [responsibleId, setResponsibleId] = useState(plan.responsible_id);
  const [tableId, setTableId] = useState(plan.price_table_id);
  const [items, setItems] = useState<PlanItemDraft[]>(() => plan.items.map(keyed));
  const [notes, setNotes] = useState(plan.notes ?? '');
  const [planDate, setPlanDate] = useState(plan.plan_date);
  const [validity, setValidity] = useState(String(plan.validity_days));
  const [kind, setKind] = useState<DiscountKind>(plan.discount?.kind ?? 'none');
  const [discount, setDiscount] = useState(discountText(plan.discount));
  const [dirty, setDirty] = useState(false);
  const [editing, setEditing] = useState<PlanItemDraft | 'new' | null>(null);
  const [dialog, setDialog] = useState<'refuse' | 'discard' | null>(null);
  const [reason, setReason] = useState('');
  const newPrices = useProcedures(tableId !== plan.price_table_id ? tableId : undefined);
  const change = <T,>(set: (value: T) => void) => (value: T) => {
    set(value);
    setDirty(true);
  };

  const subtotal = items.reduce((sum, item) => sum + item.unit_price_cents * item.quantity, 0);
  const discountValue = kind === 'amount' ? parseMoney(discount) : kind === 'percent' ? parsePercent(discount) : null;
  const discountBroken = kind !== 'none' && (discountValue === undefined || discountValue === null);
  const chosenDiscount: PlanDiscount | null = kind === 'none' || discountValue === null || discountValue === undefined || discountValue === 0 ? null : { kind, value: discountValue };
  const off = discountCents(subtotal, chosenDiscount);
  const days = /^\d{1,3}$/.test(validity.trim()) ? Number(validity.trim()) : NaN;
  const validityBroken = !(days >= 1 && days <= MAX_VALIDITY_DAYS);

  const save = useMutation({
    mutationFn: async () => {
      const body = {
        version: plan.version,
        ...(responsibleId !== plan.responsible_id ? { responsible_id: responsibleId } : {}),
        ...(tableId !== plan.price_table_id ? { price_table_id: tableId } : {}),
        plan_date: planDate,
        notes: notes.trim() === '' ? null : notes,
        validity_days: days,
        discount: chosenDiscount,
        items: items.map((item): TreatmentPlanItemInput => ({
          ...(item.id === null ? { procedure_id: item.procedure_id } : { id: item.id }),
          description: item.description,
          unit_price_cents: item.unit_price_cents,
          quantity: item.quantity,
          teeth: item.teeth,
          region: item.region,
          faces: item.faces,
        })),
      };
      const { data } = await api.PUT('/treatment-plans/{plan}', { params: { path: { plan: plan.id } }, body });
      if (data === undefined) throw new Error('Resposta vazia do plano.');

      return data.data;
    },
    onSuccess: async (saved) => {
      queryClient.setQueryData(planKey(plan.id), saved);
      await queryClient.invalidateQueries({ queryKey: patientPlansKey(plan.patient_id) });
      onSaved(saved);
    },
  });
  const errors = fieldErrors(save.error);
  const general = save.isError && !(isApiError(save.error) && save.error.violations.length > 0) ? errorText(save.error) : null;
  const itemErrors = (index: number) =>
    Object.entries(errors)
      .filter(([field]) => field.startsWith(`items.${index}.`) || field === `items.${index}`)
      .map(([, message]) => message);
  const refreshAfter = async () => {
    await queryClient.invalidateQueries({ queryKey: patientPlansKey(plan.patient_id) });
  };
  const refuse = async () => {
    const { data } = await api.POST('/treatment-plans/{plan}/refusal', { params: { path: { plan: plan.id } }, body: { version: plan.version, reason: reason.trim() === '' ? null : reason } });
    if (data !== undefined) queryClient.setQueryData(planKey(plan.id), data.data);
    await refreshAfter();
    setDialog(null);
  };
  const discard = async () => {
    await api.DELETE('/treatment-plans/{plan}', { params: { path: { plan: plan.id } }, body: { version: plan.version } });
    await refreshAfter();
    queryClient.removeQueries({ queryKey: planKey(plan.id) });
    await navigate({ to: '/pacientes/$patientId', params: { patientId: plan.patient_id }, search: { aba: 'planos' } });
  };

  const table = (tables.data ?? []).find((option) => option.id === tableId) ?? (tableId === plan.price_table_id ? plan.price_table : null);
  const tableChoices = (tables.data ?? []).filter((option) => option.active || option.id === plan.price_table_id);
  const responsibleChoices = (professionals.data ?? []).some((professional) => professional.user_id === plan.responsible_id)
    ? (professionals.data ?? [])
    : [{ user_id: plan.responsible_id, name: plan.responsible_name ?? 'Profissional que não atende mais' }, ...(professionals.data ?? [])];
  const priceIn = (procedureId: string) => newPrices.data?.find((procedure) => procedure.id === procedureId && procedure.active)?.price_cents ?? null;
  const tableChanged = tableId !== plan.price_table_id;
  const differs = tableChanged ? items.filter((item) => priceIn(item.procedure_id) !== null && priceIn(item.procedure_id) !== item.unit_price_cents) : [];
  const applyPrices = (keys: number[]) => {
    setItems(items.map((item) => (keys.includes(item.key) && priceIn(item.procedure_id) !== null ? { ...item, unit_price_cents: priceIn(item.procedure_id) ?? item.unit_price_cents } : item)));
    setDirty(true);
  };
  const refused = plan.status === 'refused';
  const badge = refused ? 'Recusado pelo paciente' : 'Rascunho';
  const saveState: SaveState = !editable ? 'readonly' : dirty ? 'dirty' : justSaved ? 'saved' : 'idle';
  const saveMessage = dirty ? 'Alterações não salvas.' : justSaved ? 'Orçamento salvo.' : 'Nenhuma alteração.';

  return (
    <>
      <Card aria-label="Plano" className="flex flex-col gap-4 px-6 py-5">
        <div className="flex flex-wrap items-start gap-x-5 gap-y-3">
          <div aria-hidden="true" className="bg-gradient-dark flex size-14 shrink-0 items-center justify-center rounded-2xl text-lg font-bold text-surface">
            {initials(patientName)}
          </div>
          <div className="flex min-w-0 flex-[1_1_360px] flex-col gap-1.5">
            <span className="flex flex-wrap items-center gap-2">
              <h1 className="m-0 text-2xl font-bold tracking-[-0.01em]">Orçamento #{plan.number}</h1>
              <Tag tone="neutral">{badge}</Tag>
              {plan.expired ? <Tag tone="warning">Vencido</Tag> : null}
            </span>
            <span className="text-sm text-text-muted">
              {patientName} · tabela {plan.price_table?.name ?? '—'} · criado em {shortDate(plan.created_at.slice(0, 10))}
              {plan.created_by_name ? ` por ${plan.created_by_name}` : ''}
            </span>
          </div>
          {editable && canChooseResponsible ? (
            <SelectField label="Responsável" value={responsibleId} onChange={change(setResponsibleId)} error={errors['responsible_id']} className="w-[260px]">
              {responsibleChoices.map((professional) => (
                <option key={professional.user_id} value={professional.user_id}>
                  {professional.name}
                </option>
              ))}
            </SelectField>
          ) : (
            <div className="flex flex-col gap-0.5">
              <span className="text-xs text-text-muted">Responsável</span>
              <span className="text-sm font-medium">{plan.responsible_name ?? 'Profissional que não atende mais'}</span>
            </div>
          )}
        </div>
        <Steps refused={refused} />
      </Card>

      {refused && plan.refusal ? (
        <Notice tone="neutral">
          Recusado pelo paciente em {instantText(plan.refusal.at, timeZone)}.{plan.refusal.by_name ? ` Registrado por ${plan.refusal.by_name}.` : ''}
          {plan.refusal.reason ? ` Motivo: ${plan.refusal.reason}` : ' Sem motivo informado.'}
        </Notice>
      ) : null}
      {general === null ? null : <ErrorBox title={general} />}

      <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
        <Card aria-labelledby="pl-itens" className="flex flex-col">
          <div className="flex items-center gap-3 border-b border-[#EEF2F5] px-5 py-3.5">
            <h2 id="pl-itens" className="m-0 flex-1 text-base font-semibold">
              Procedimentos do orçamento
            </h2>
            <span className="text-[13px] text-text-muted">{items.length === 1 ? '1 item' : `${items.length} itens`}</span>
          </div>
          {tableChanged ? (
            <div className="border-b border-[#EEF2F5] px-5 py-3">
              <Notice tone="info">
                A tabela mudou para {table?.name ?? 'a nova tabela'}. Os itens continuam com o valor copiado; atualize item a item ou todos.
                {differs.length > 1 ? (
                  <>
                    {' '}
                    <Button variant="secondary" className={small} onClick={() => applyPrices(differs.map((item) => item.key))}>
                      Atualizar todos os valores
                    </Button>
                  </>
                ) : null}
              </Notice>
            </div>
          ) : null}
          {errors['items'] ? (
            <div className="px-5 pt-3">
              <ErrorBox title={errors['items']} />
            </div>
          ) : null}
          {items.length === 0 ? (
            <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Nenhum procedimento ainda.</p>
          ) : (
            <ul aria-label="Itens do orçamento" className="m-0 list-none p-0">
              {items.map((item, index) => {
                const where = placeText(item);
                const newPrice = tableChanged ? priceIn(item.procedure_id) : null;
                const messages = itemErrors(index);

                return (
                  <li key={item.key} aria-label={item.description} className="flex flex-wrap items-center gap-x-3.5 gap-y-2 border-b border-[#EEF2F5] px-5 py-3.5 last:border-b-0">
                    <span aria-hidden="true" className="flex h-9 min-w-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft px-1.5 text-[13px] font-bold text-primary-strong">
                      {placeMark(item)}
                    </span>
                    <span className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
                      <span className="text-sm font-semibold">{item.description}</span>
                      <span className="text-[13px] text-text-muted">{[where, `${item.quantity} × ${brl(item.unit_price_cents)}`].filter(Boolean).join(' · ')}</span>
                      {tableChanged && newPrice === null && newPrices.data !== undefined ? <span className="text-[12.5px] text-warning-strong">Sem preço na nova tabela.</span> : null}
                      {messages.map((message) => (
                        <span key={message} className="text-[12.5px] text-danger">
                          {message}
                        </span>
                      ))}
                    </span>
                    <span className="text-sm font-semibold tabular-nums">{brl(item.unit_price_cents * item.quantity)}</span>
                    {editable ? (
                      <span className="flex flex-wrap gap-1.5">
                        {newPrice !== null && newPrice !== item.unit_price_cents ? (
                          <Button variant="secondary" className={small} onClick={() => applyPrices([item.key])}>
                            Usar {brl(newPrice)}
                          </Button>
                        ) : null}
                        <Button variant="secondary" className={small} aria-label={`Editar ${item.description}`} onClick={() => setEditing(item)}>
                          Editar
                        </Button>
                        <Button
                          variant="secondary"
                          className={dangerSmall}
                          aria-label={`Remover ${item.description}`}
                          onClick={() => {
                            setItems(items.filter((other) => other.key !== item.key));
                            setDirty(true);
                          }}
                        >
                          Remover
                        </Button>
                      </span>
                    ) : null}
                  </li>
                );
              })}
            </ul>
          )}
          {editable ? (
            <div className="flex flex-wrap items-center gap-3 border-t border-[#EEF2F5] px-5 py-3.5">
              <Button variant="secondary" disabled={items.length >= MAX_PLAN_ITEMS} onClick={() => setEditing('new')}>
                + Adicionar procedimento
              </Button>
              {items.length >= MAX_PLAN_ITEMS ? <span className="text-[12.5px] text-text-muted">O plano chegou ao limite de {MAX_PLAN_ITEMS} itens.</span> : null}
            </div>
          ) : null}
          <div className="flex flex-col gap-2 border-t border-[#EEF2F5] px-5 py-4">
            {editable ? (
              <TextAreaField label="Observação" optional rows={2} max={NOTES_MAX} value={notes} onChange={change(setNotes)} error={errors['notes']} />
            ) : (
              <p className="m-0 text-sm">
                <span className="text-text-muted">Observação: </span>
                {plan.notes ?? 'Sem observação.'}
              </p>
            )}
            <span className="text-[12.5px] text-text-muted">Enquanto é orçamento, itens e valores mudam à vontade e não há parcelas. Dente pela numeração FDI; faces M, D, O/I, V, L/P.</span>
          </div>
        </Card>

        <Card aria-labelledby="pl-resumo" className="flex flex-col gap-3.5 px-5 py-[18px]">
          <h2 id="pl-resumo" className="m-0 text-base font-semibold">
            Resumo
          </h2>
          {editable ? (
            <div className="flex flex-col gap-3">
              <SelectField label="Tabela de preço" value={tableId} onChange={change(setTableId)} error={errors['price_table_id']}>
                {tableChoices.map((option) => (
                  <option key={option.id} value={option.id}>
                    {option.name}
                    {option.active ? '' : ' (inativa)'}
                  </option>
                ))}
              </SelectField>
              <span className="flex gap-3">
                <Field label="Data do plano" type="date" value={planDate} onChange={(event) => change(setPlanDate)(event.target.value)} error={errors['plan_date']} className="flex-1" />
                <Field
                  label="Validade (dias)"
                  inputMode="numeric"
                  value={validity}
                  onChange={(event) => change(setValidity)(event.target.value)}
                  error={errors['validity_days'] ?? (validityBroken ? 'A validade vai de 1 a 365 dias.' : undefined)}
                  className="w-[130px]"
                />
              </span>
              {validityBroken ? null : <span className="text-[12.5px] text-text-muted">Válido até {shortDate(addDays(planDate, days))}.</span>}
              <span className="flex gap-3">
                <SelectField
                  label="Desconto"
                  value={kind}
                  onChange={(value) => {
                    change(setKind)(value as DiscountKind);
                    setDiscount('');
                  }}
                  className="flex-1"
                >
                  <option value="none">Sem desconto</option>
                  <option value="amount">Em R$</option>
                  <option value="percent">Em %</option>
                </SelectField>
                {kind === 'none' ? null : (
                  <Field
                    label={kind === 'amount' ? 'Valor (R$)' : 'Percentual (%)'}
                    inputMode="decimal"
                    value={discount}
                    onChange={(event) => change(setDiscount)(event.target.value)}
                    error={errors['discount.value'] ?? errors['discount'] ?? (discountBroken && discount !== '' ? (kind === 'percent' ? 'O desconto vai de 0% a 100%.' : 'Valor inválido.') : undefined)}
                    className="w-[130px]"
                  />
                )}
              </span>
            </div>
          ) : (
            <dl className="m-0 flex flex-col gap-2">
              <Line term="Tabela">{plan.price_table?.name ?? '—'}</Line>
              <Line term="Data do plano">{shortDate(plan.plan_date)}</Line>
              <Line term="Validade">
                {plan.validity_days} dias, até {shortDate(plan.valid_until)}
              </Line>
            </dl>
          )}
          <dl className="m-0 flex flex-col gap-2 border-t border-[#EEF2F5] pt-3">
            <Line term="Subtotal">{brl(subtotal)}</Line>
            <Line term={chosenDiscount?.kind === 'percent' ? `Desconto (${percentText(chosenDiscount.value)})` : 'Desconto'}>{off === 0 ? brl(0) : `− ${brl(off)}`}</Line>
            <Line term="Valor do plano" strong>
              {brl(Math.max(subtotal - off, 0))}
            </Line>
          </dl>
          {off > subtotal ? <span className="text-[12.5px] text-danger">O desconto não pode ser maior que a soma dos itens.</span> : null}
          {editable || plan.may_discard ? (
            <div className="flex flex-col gap-2 border-t border-[#EEF2F5] pt-3">
              {editable ? (
                <Button variant="secondary" disabled={dirty} onClick={() => setDialog('refuse')}>
                  Paciente recusou
                </Button>
              ) : null}
              {plan.may_discard ? (
                <Button variant="secondary" className="border-[#E9B9B4] text-danger hover:bg-danger-soft" disabled={dirty} onClick={() => setDialog('discard')}>
                  Excluir orçamento
                </Button>
              ) : null}
              {dirty ? <span className="text-[12.5px] text-text-muted">Salve ou descarte as alterações antes de recusar ou excluir.</span> : null}
            </div>
          ) : null}
        </Card>
      </div>

      {editable ? (
        <SaveBar state={saveState} message={saveMessage}>
          <Button
            variant="secondary"
            disabled={!dirty}
            onClick={() => {
              setResponsibleId(plan.responsible_id);
              setTableId(plan.price_table_id);
              setItems(plan.items.map(keyed));
              setNotes(plan.notes ?? '');
              setPlanDate(plan.plan_date);
              setValidity(String(plan.validity_days));
              setKind(plan.discount?.kind ?? 'none');
              setDiscount(discountText(plan.discount));
              setDirty(false);
              save.reset();
            }}
          >
            Descartar alterações
          </Button>
          <Button busy={save.isPending} disabled={!dirty || discountBroken || validityBroken} onClick={() => save.mutate()}>
            Salvar orçamento
          </Button>
        </SaveBar>
      ) : null}

      {editing === null ? null : (
        <PlanItemDialog
          tableId={tableId}
          item={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSave={(saved) => {
            setItems(editing === 'new' ? [...items, { ...saved, key: ++lastKey }] : items.map((item) => (item.key === editing.key ? { ...saved, key: item.key } : item)));
            setDirty(true);
            setEditing(null);
          }}
        />
      )}
      {dialog === 'refuse' ? (
        <ActionDialog
          title="O paciente recusou o orçamento?"
          text="O orçamento sai da lista de planos em aberto e fica no histórico da ficha, com itens e valores. Não gera parcelas."
          action="Registrar recusa"
          run={refuse}
          onClose={() => setDialog(null)}
        >
          <Field label="Motivo da recusa (opcional)" value={reason} maxLength={5000} onChange={(event) => setReason(event.target.value)} />
        </ActionDialog>
      ) : dialog === 'discard' ? (
        <ActionDialog
          danger
          title={`Excluir o orçamento #${plan.number}?`}
          text="Use quando o orçamento foi criado por engano ou não vai ser apresentado. Ele sai da ficha e o número não volta a ser usado. Se o paciente recusou, registre a recusa."
          action="Excluir orçamento"
          run={discard}
          onClose={() => setDialog(null)}
        />
      ) : null}
    </>
  );
}

/** The page of a plan (route /pacientes/$patientId/planos/$planId; TP-6a). */
export function PlanPage() {
  const { patientId, planId } = useParams({ strict: false }) as { patientId: string; planId: string };
  const plan = usePlan(planId);
  const patient = usePatient(patientId);
  const permissions = useMyPermissions();
  const me = useCurrentUser();
  const [savedVersion, setSavedVersion] = useState<number | null>(null);
  const patientName = patient.data?.name ?? 'Paciente';
  const back = (
    <nav aria-label="Caminho" className="flex items-center gap-1.5 text-[13.5px]">
      <Link to="/pacientes/$patientId" params={{ patientId }} search={{ aba: 'planos' }} className="font-medium no-underline">
        ‹ {patientName}
      </Link>
      <span aria-hidden="true" className="text-text-muted">
        ›
      </span>
      <span className="text-text-muted">Planos</span>
    </nav>
  );

  if (plan.isPending) {
    return (
      <>
        {back}
        <p role="status" className="m-0 text-text-muted">
          Carregando…
        </p>
      </>
    );
  }

  if (plan.isError || plan.data.patient_id !== patientId) {
    return (
      <>
        {back}
        <ErrorBox title={plan.isError ? errorText(plan.error) : 'Plano não encontrado.'} />
      </>
    );
  }

  return (
    <>
      {back}
      <PlanEditor
        key={plan.data.version}
        plan={plan.data}
        patientName={patientName}
        timeZone={me.data?.timeZone ?? 'America/Sao_Paulo'}
        canChooseResponsible={(permissions.data ?? []).includes(PLANS_CHANGE_RESPONSIBLE)}
        justSaved={savedVersion === plan.data.version}
        onSaved={(saved) => setSavedVersion(saved.version)}
      />
    </>
  );
}
