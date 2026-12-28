import type { AmendedInstallment, AmendmentPreview, PaymentMethod, PlanAccount, PlanAmendmentRequest, TreatmentPlan, TreatmentPlanItemInput } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { shortDate } from '../agenda';
import { useApi } from '../api';
import { brl, moneyInput, parseMoney } from '../catalog';
import { fieldErrors } from '../forms';
import { accountKey, isPaymentMethod, MAX_PLAN_ITEMS, MAX_QUANTITY, PAYMENT_METHOD_LABELS, patientPlansKey, patientReceivablesKey, placeText, planKey } from '../plans';
import { TextAreaField } from './documentParts';
import { errorText } from './PatientsPage';
import { PlanItemDialog, type PlanItemDraft } from './PlanItemDialog';
import { ActionDialog, dangerSmall, isIsoDate, MethodOptions, small } from './planParts';
import { REASON_MAX } from './PlanTreatment';
import { SelectField } from './userParts';

/** An item of the amendment: units done only change the quantity; a pending one may leave (RN-PLA-033). */
interface AmendItem extends PlanItemDraft {
  done: number;
  removed: boolean;
}

let lastKey = 0;

/** After a change of the plan the money follows by event (T-292, T-291): the account is asked again. */
function useAfterChange(plan: TreatmentPlan) {
  const queryClient = useQueryClient();

  return async (saved: TreatmentPlan | undefined) => {
    if (saved !== undefined) queryClient.setQueryData(planKey(plan.id), saved);
    await queryClient.invalidateQueries({ queryKey: accountKey(plan.id) });
    await queryClient.invalidateQueries({ queryKey: patientPlansKey(plan.patient_id) });
    await queryClient.invalidateQueries({ queryKey: patientReceivablesKey(plan.patient_id) });
  };
}

const statusText = (installment: AmendedInstallment) =>
  installment.status === 'paid' ? 'paga' : installment.status === 'partially_paid' ? `parcial, pago ${brl(installment.paid_cents)}` : installment.status === 'cancelled' ? 'cancelada' : 'em aberto';

/** Before and after of each installment, by number; the paid ones never change (RN-PLA-033). */
function InstallmentsBeforeAfter({ preview }: { preview: AmendmentPreview }) {
  const numbers = [...new Set([...preview.installments_before, ...preview.installments_after].map((installment) => installment.number))].sort((a, b) => a - b);

  return (
    <ul aria-label="Parcelas depois do aditivo" className="m-0 flex list-none flex-col gap-1.5 p-0">
      {numbers.map((number) => {
        const before = preview.installments_before.find((installment) => installment.number === number);
        const after = preview.installments_after.find((installment) => installment.number === number);
        const changed = before?.amount_cents !== after?.amount_cents || before?.status !== after?.status;

        return (
          <li key={number} aria-label={`Parcela ${number}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-background px-3 py-2 text-[13px]">
            <span className="w-[88px] font-semibold">Parcela {number}</span>
            <span className="flex-[1_1_200px] tabular-nums">
              {before === undefined ? <Tag tone="primary">nova</Tag> : <span className={changed ? 'text-text-muted line-through' : ''}>{brl(before.amount_cents)}</span>}
              {changed && after !== undefined ? <span className="font-semibold"> → {brl(after.amount_cents)}</span> : null}
            </span>
            <span className="text-text-muted">
              {after === undefined ? '' : `vence ${shortDate(after.due_date)} · ${PAYMENT_METHOD_LABELS[after.payment_method]} · ${statusText(after)}`}
            </span>
          </li>
        );
      })}
    </ul>
  );
}

/**
 * The amendment (RN-PLA-030, 033; prototype PlanoAcoes, "Aditivo"): the whole
 * list of items, with new ones from the plan's table, pending ones that leave
 * and executed ones that only change the quantity; the server previews the
 * value and the installments before anything is saved (T-292). When every
 * installment is paid, the difference becomes a new installment, with its due
 * date and method. No note: the server keeps none.
 */
export function AmendmentDialog({ plan, account, today, onClose }: { plan: TreatmentPlan; account: PlanAccount; today: string; onClose: () => void }) {
  const api = useApi();
  const afterChange = useAfterChange(plan);
  const cancelled = plan.items.filter((item) => item.status === 'cancelled');
  const [items, setItems] = useState<AmendItem[]>(() =>
    plan.items
      .filter((item) => item.status !== 'cancelled')
      .map((item) => ({
        key: ++lastKey,
        id: item.id,
        procedure_id: item.procedure_id,
        description: item.description,
        unit_price_cents: item.unit_price_cents,
        quantity: item.quantity,
        teeth: item.teeth,
        region: item.region,
        faces: item.faces,
        done: item.done_units,
        removed: false,
      })),
  );
  const [editing, setEditing] = useState<AmendItem | 'new' | null>(null);
  const [typed, setTyped] = useState<Record<number, string>>({});
  const allPaid = account.installments.every((installment) => installment.status === 'paid' || installment.status === 'cancelled');
  const lastMethod = account.installments.filter((installment) => installment.status !== 'cancelled').at(-1)?.payment_method ?? 'pix';
  const [due, setDue] = useState(today);
  const [method, setMethod] = useState<string>(lastMethod);
  const [changed, setChanged] = useState(false);

  const bodyOf = (list: AmendItem[], dueDate = due, newMethod = method): PlanAmendmentRequest => ({
    version: plan.version,
    items: list
      .filter((item) => !item.removed)
      .map((item): TreatmentPlanItemInput => ({
        ...(item.id === null ? { procedure_id: item.procedure_id } : { id: item.id }),
        description: item.description,
        unit_price_cents: item.unit_price_cents,
        quantity: item.quantity,
        teeth: item.teeth,
        region: item.region,
        faces: item.faces,
      })),
    ...(allPaid ? { new_installment: { due_date: dueDate === '' ? null : dueDate, payment_method: isPaymentMethod(newMethod) ? newMethod : null } } : {}),
  });
  const preview = useMutation({
    mutationFn: async (body: PlanAmendmentRequest) => {
      const { data } = await api.POST('/treatment-plans/{plan}/amendment-preview', { params: { path: { plan: plan.id } }, body });
      if (data === undefined) throw new Error('Resposta vazia da prévia.');

      return data.data;
    },
  });
  const amend = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/treatment-plans/{plan}/amendments', { params: { path: { plan: plan.id } }, body: bodyOf(items) });
      await afterChange(data?.data);
    },
    onSuccess: onClose,
  });
  const change = (list: AmendItem[]) => {
    setItems(list);
    setChanged(true);
    amend.reset();
    preview.mutate(bodyOf(list));
  };
  const changeInstallment = (dueDate: string, newMethod: string) => {
    setDue(dueDate);
    setMethod(newMethod);
    if (changed && isIsoDate(dueDate)) preview.mutate(bodyOf(items, dueDate, newMethod));
  };

  const failure = amend.error ?? preview.error;
  const errors = fieldErrors(failure);
  const general = failure !== null && Object.keys(errors).length === 0 ? errorText(failure) : null;
  const kept = items.filter((item) => !item.removed);
  const itemErrors = (item: AmendItem) => {
    const index = kept.indexOf(item);

    return index < 0 ? [] : Object.entries(errors).filter(([field]) => field === `items.${index}` || field.startsWith(`items.${index}.`)).map(([, message]) => message);
  };
  const result = preview.data;
  /** What is on screen but not a valid quantity: the amendment waits for it. */
  const quantityText = (item: AmendItem) => typed[item.key] ?? String(item.quantity);
  const quantityWrong = (item: AmendItem) => quantityText(item) !== String(item.quantity);
  const ready = changed && preview.isSuccess && !preview.isPending && !items.some(quantityWrong);

  return (
    <>
      <Modal
        wide
        title={`Alterar itens do plano #${plan.number} (aditivo)`}
        subtitle="Só as parcelas não pagas são recalculadas; as pagas não mudam."
        onClose={onClose}
        actions={
          <>
            <Button variant="secondary" onClick={onClose}>
              Cancelar
            </Button>
            <Button busy={amend.isPending} disabled={!ready} onClick={() => amend.mutate()}>
              Confirmar aditivo
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-4">
          <section aria-labelledby="ad-itens" className="flex flex-col gap-2">
            <h3 id="ad-itens" className="m-0 text-sm font-semibold">
              1 · Itens do plano com o aditivo
            </h3>
            <ul aria-label="Itens do aditivo" className="m-0 flex list-none flex-col gap-1.5 p-0">
              {items.map((item) => {
                const where = placeText(item);
                const messages = itemErrors(item);

                return (
                  <li key={item.key} aria-label={item.description} className="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border border-[#EEF2F5] px-3 py-2">
                    <span className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
                      <span className={`text-sm font-medium ${item.removed ? 'text-text-muted line-through' : ''}`}>
                        {item.description} {item.id === null ? <Tag tone="primary">novo</Tag> : null}
                      </span>
                      <span className="text-[12.5px] text-text-muted">
                        {[where, `${item.quantity} × ${brl(item.unit_price_cents)}`, item.done > 0 ? `${item.done} ${item.done === 1 ? 'realizada' : 'realizadas'}` : null, item.removed ? 'sai do plano' : null].filter(Boolean).join(' · ')}
                      </span>
                      {messages.map((message) => (
                        <span key={message} className="text-[12.5px] text-danger">
                          {message}
                        </span>
                      ))}
                    </span>
                    <span className="text-sm font-semibold tabular-nums">{brl(item.removed ? 0 : item.unit_price_cents * item.quantity)}</span>
                    {item.removed ? (
                      <Button variant="secondary" className={small} aria-label={`Manter ${item.description}`} onClick={() => change(items.map((other) => (other.key === item.key ? { ...other, removed: false } : other)))}>
                        Manter
                      </Button>
                    ) : item.done > 0 ? (
                      <Field
                        label="Quantidade"
                        type="number"
                        min={item.done}
                        max={MAX_QUANTITY}
                        value={quantityText(item)}
                        error={quantityWrong(item) ? `De ${Math.max(item.done, 1)} a ${MAX_QUANTITY}.` : undefined}
                        onChange={(event) => {
                          const text = event.target.value;
                          const quantity = Number(text);
                          setTyped({ ...typed, [item.key]: text });
                          if (/^\d+$/.test(text) && quantity >= Math.max(item.done, 1) && quantity <= MAX_QUANTITY) change(items.map((other) => (other.key === item.key ? { ...other, quantity } : other)));
                        }}
                        className="w-[110px]"
                      />
                    ) : (
                      <span className="flex gap-1.5">
                        <Button variant="secondary" className={small} aria-label={`Editar ${item.description}`} onClick={() => setEditing(item)}>
                          Editar
                        </Button>
                        <Button
                          variant="secondary"
                          className={dangerSmall}
                          aria-label={`Remover ${item.description}`}
                          onClick={() => change(item.id === null ? items.filter((other) => other.key !== item.key) : items.map((other) => (other.key === item.key ? { ...other, removed: true } : other)))}
                        >
                          Remover
                        </Button>
                      </span>
                    )}
                  </li>
                );
              })}
              {cancelled.map((item) => (
                <li key={item.id} aria-label={item.description} className="flex flex-wrap items-center gap-x-3 rounded-lg px-3 py-2 text-[13px] text-text-muted">
                  <span className="flex-[1_1_240px] line-through">{item.description}</span>
                  <span>Cancelado, não muda</span>
                </li>
              ))}
            </ul>
            <span className="flex flex-wrap items-center gap-3">
              <Button variant="secondary" disabled={kept.length + cancelled.length >= MAX_PLAN_ITEMS} onClick={() => setEditing('new')}>
                + Adicionar procedimento
              </Button>
              <span className="text-[12.5px] text-text-muted">Item com unidade realizada só muda a quantidade, nunca abaixo do que foi feito.</span>
            </span>
            {errors['items'] ? <ErrorBox title={errors['items']} /> : null}
          </section>

          {allPaid ? (
            <section aria-labelledby="ad-nova" className="flex flex-col gap-2">
              <h3 id="ad-nova" className="m-0 text-sm font-semibold">
                Parcela nova
              </h3>
              <p className="m-0 text-[13px] text-text-muted">Todas as parcelas estão pagas: se o valor subir, a diferença vira uma parcela nova.</p>
              <span className="flex flex-wrap gap-3">
                <Field label="Vencimento" type="date" value={due} onChange={(event) => changeInstallment(event.target.value, method)} error={errors['new_installment.due_date']} className="w-[200px]" />
                <SelectField label="Forma" value={method} onChange={(value) => changeInstallment(due, value)} error={errors['new_installment.payment_method']} className="w-[220px]">
                  <MethodOptions />
                </SelectField>
              </span>
            </section>
          ) : null}

          <section aria-labelledby="ad-parcelas" className="flex flex-col gap-2">
            <h3 id="ad-parcelas" className="m-0 text-sm font-semibold">
              2 · Como ficam as parcelas
            </h3>
            {!changed ? (
              <p className="m-0 text-[13px] text-text-muted">Mude os itens para ver o novo valor e as parcelas.</p>
            ) : preview.isPending ? (
              <p role="status" className="m-0 text-[13px] text-text-muted">
                Calculando…
              </p>
            ) : result === undefined ? null : (
              <>
                <p className="m-0 text-sm">
                  Novo valor do plano: <span className="tabular-nums text-text-muted line-through">{brl(result.previous_total_cents)}</span> <span className="font-semibold tabular-nums">→ {brl(result.total_cents)}</span>
                  <span className="text-text-muted"> · já pago {brl(result.paid_cents)}</span>
                </p>
                <InstallmentsBeforeAfter preview={result} />
              </>
            )}
          </section>
          {general === null ? null : <ErrorBox title={general} />}
        </div>
      </Modal>
      {editing === null ? null : (
        <PlanItemDialog
          tableId={plan.price_table_id}
          addLabel="Adicionar ao aditivo"
          item={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSave={(saved) => {
            change(editing === 'new' ? [...items, { ...saved, key: ++lastKey, done: 0, removed: false }] : items.map((item) => (item.key === editing.key ? { ...item, ...saved, key: item.key } : item)));
            setEditing(null);
          }}
        />
      )}
    </>
  );
}

/**
 * Cancels the plan (RN-PLA-040, 041; prototype PlanoAcoes, "Cancelar plano"):
 * open installments are cancelled, paid ones stay; what was paid splits into
 * refund (value, date, method of RN-FIN-005) and retention (with a reason).
 */
export function CancellationDialog({ plan, account, today, onClose }: { plan: TreatmentPlan; account: PlanAccount; today: string; onClose: () => void }) {
  const api = useApi();
  const afterChange = useAfterChange(plan);
  const paid = account.paid_cents;
  const [reason, setReason] = useState('');
  const [refund, setRefund] = useState(moneyInput(paid));
  const [refundedOn, setRefundedOn] = useState(today);
  const [method, setMethod] = useState<string>('');
  const [retentionReason, setRetentionReason] = useState('');
  const refundCents = paid === 0 ? 0 : parseMoney(refund);
  const valid = typeof refundCents === 'number' && refundCents <= paid;
  const retained = valid ? paid - refundCents : 0;
  const open = account.installments.filter((installment) => installment.balance_cents > 0 && installment.status !== 'cancelled').length;
  const run = async () => {
    const { data } = await api.POST('/treatment-plans/{plan}/cancellation', {
      params: { path: { plan: plan.id } },
      body: {
        version: plan.version,
        reason,
        refund_cents: valid ? refundCents : 0,
        refunded_on: valid && refundCents > 0 ? refundedOn : null,
        refund_method: valid && refundCents > 0 && isPaymentMethod(method) ? (method as PaymentMethod) : null,
        retained_cents: retained,
        retention_reason: retained > 0 ? retentionReason : null,
      },
    });
    await afterChange(data?.data);
    onClose();
  };
  const missing = reason.trim() === '' || !valid || (valid && refundCents > 0 && (method === '' || refundedOn === '')) || (retained > 0 && retentionReason.trim() === '');

  return (
    <ActionDialog
      danger
      title={`Cancelar o plano #${plan.number}?`}
      text={`${open === 0 ? 'Não há parcelas em aberto.' : open === 1 ? 'A parcela em aberto é cancelada.' : `As ${open} parcelas em aberto são canceladas.`} As pagas ficam no histórico. ${paid === 0 ? 'Nada foi pago, então não há devolução.' : `Foi pago ${brl(paid)}: diga quanto é devolvido e quanto a clínica retém.`}`}
      action="Cancelar plano"
      back="Manter o plano"
      disabled={missing || reason.length > REASON_MAX || retentionReason.length > REASON_MAX}
      run={run}
      onClose={onClose}
    >
      {paid > 0 ? (
        <>
          <span className="flex flex-wrap gap-3">
            <Field
              label="Valor devolvido (R$)"
              inputMode="decimal"
              value={refund}
              onChange={(event) => setRefund(event.target.value)}
              error={valid ? undefined : `Informe de R$ 0,00 a ${brl(paid)}.`}
              className="w-[170px]"
            />
            <div className="flex flex-col gap-1">
              <span className="text-[13px] font-medium">Valor retido</span>
              <span className="flex h-11 items-center text-[15px] font-semibold tabular-nums">{brl(retained)}</span>
            </div>
          </span>
          {valid && refundCents > 0 ? (
            <span className="flex flex-wrap gap-3">
              <Field label="Data da devolução" type="date" max={today} value={refundedOn} onChange={(event) => setRefundedOn(event.target.value)} className="flex-1" />
              <SelectField label="Forma da devolução" value={method} onChange={setMethod} className="flex-1">
                <MethodOptions empty="Escolha a forma" />
              </SelectField>
            </span>
          ) : null}
          {retained > 0 ? <TextAreaField label="Motivo da retenção" rows={2} max={REASON_MAX} value={retentionReason} onChange={setRetentionReason} /> : null}
        </>
      ) : null}
      <TextAreaField label="Motivo do cancelamento" rows={2} max={REASON_MAX} value={reason} onChange={setReason} />
    </ActionDialog>
  );
}
