import type { InstallmentPayment, PaymentMethod, PlanAccount, PlanInstallment, TreatmentPlan } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice, Tag, type Tone } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { instantText, shortDate } from '../agenda';
import { useApi } from '../api';
import { brl, parseMoney } from '../catalog';
import { openPdf } from '../documents';
import { fieldErrors } from '../forms';
import { accountFollows, accountKey, daysBetween, isPaymentMethod, PAYMENT_METHOD_LABELS, patientReceivablesKey, usePlanAccount } from '../plans';
import { errorText } from './PatientsPage';
import { AmendmentDialog, CancellationDialog } from './PlanChanges';
import { PlanTreatment } from './PlanTreatment';
import { ActionDialog, isIsoDate, MethodOptions, small } from './planParts';
import { SelectField } from './userParts';

/** "Paga em 01/11", "Parcial · saldo R$ 211,52 · em atraso", "Em atraso · 8 dias", "A vencer" or "Cancelada" (RN-FIN-013, 020). */
export function installmentStatus(installment: PlanInstallment, today: string): { label: string; tone: Tone } {
  const late = installment.overdue ? ' · em atraso' : '';
  switch (installment.status) {
    case 'paid': {
      const last = installment.payments.filter((payment) => !payment.reversed).at(-1);

      return { label: last === undefined ? 'Paga' : `Paga em ${shortDate(last.paid_on).slice(0, 5)}`, tone: 'success' };
    }
    case 'partially_paid':
      return { label: `Parcial · saldo ${brl(installment.balance_cents)}${late}`, tone: 'warning' };
    case 'cancelled':
      return { label: 'Cancelada', tone: 'neutral' };
    default: {
      if (!installment.overdue) return { label: 'A vencer', tone: 'neutral' };
      const days = daysBetween(installment.due_date, today);

      return { label: `Em atraso · ${days === 1 ? '1 dia' : `${days} dias`}`, tone: 'danger' };
    }
  }
}

/** A typed reason as the end of a sentence: one final period, never two. */
const sentence = (text: string) => `${text.trim().replace(/[.!?…]+$/, '')}.`;

/** The situation of the money (RN-FIN-020) and of the treatment (RN-PLA-030) in one line each. */
function situation(plan: TreatmentPlan, account: PlanAccount | null): { money: string; clinic: string } {
  const counted = plan.items.filter((item) => item.status !== 'cancelled');
  const done = counted.filter((item) => item.status === 'done').length;
  const money = account === null ? 'preparando as parcelas' : account.cancellation !== null ? 'cancelado' : account.settled ? 'quitado' : account.overdue_cents > 0 ? 'em atraso' : 'em dia';
  const clinic = plan.status === 'concluded' ? 'concluído' : plan.status === 'cancelled' ? 'cancelado' : `${done} de ${counted.length} ${counted.length === 1 ? 'realizado' : 'realizados'}`;

  return { money, clinic };
}

/** Receives an installment, whole or in part (RN-FIN-010, 011, 013). */
function PaymentDialog({ account, installment, patientName, today, onClose }: { account: PlanAccount; installment: PlanInstallment; patientName: string; today: string; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [whole, setWhole] = useState(true);
  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState<string>(installment.payment_method);
  const [paidOn, setPaidOn] = useState(installment.suggested_paid_on);
  const typed = whole ? installment.balance_cents : parseMoney(amount);
  const partial = typeof typed === 'number' && typed > 0 && typed < installment.balance_cents;
  const record = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/treatment-plans/{plan}/installments/{installment}/payments', {
        params: { path: { plan: account.plan_id, installment: installment.id } },
        body: { amount_cents: typed ?? null, payment_method: isPaymentMethod(method) ? method : null, paid_on: paidOn === '' ? null : paidOn },
      });
      if (data === undefined) throw new Error('Resposta vazia das parcelas.');

      return data.data;
    },
    onSuccess: async (saved) => {
      queryClient.setQueryData(accountKey(account.plan_id), saved);
      await queryClient.invalidateQueries({ queryKey: patientReceivablesKey(account.patient_id) });
      onClose();
    },
  });
  const errors = fieldErrors(record.error);
  const general = record.isError && Object.keys(errors).length === 0 ? errorText(record.error) : null;
  const live = account.installments.filter((other) => other.status !== 'cancelled').length;

  return (
    <Modal
      title={`Receber parcela ${installment.number} de ${live}`}
      subtitle={`${patientName} · plano #${account.number} · ${installment.due_date < today ? 'venceu' : 'vence'} em ${shortDate(installment.due_date)}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={record.isPending} disabled={typed === undefined || typed === null} onClick={() => record.mutate()}>
            Confirmar recebimento
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3.5">
        <dl className="m-0 flex flex-col gap-1.5 rounded-xl bg-background px-3.5 py-3 text-sm">
          <div className="flex justify-between gap-3">
            <dt className="text-text-muted">Valor da parcela</dt>
            <dd className="m-0 tabular-nums">{brl(installment.amount_cents)}</dd>
          </div>
          {installment.paid_cents > 0 ? (
            <div className="flex justify-between gap-3">
              <dt className="text-text-muted">Já pago</dt>
              <dd className="m-0 tabular-nums">{brl(installment.paid_cents)}</dd>
            </div>
          ) : null}
          <div className="flex justify-between gap-3 font-semibold">
            <dt>Falta pagar</dt>
            <dd className="m-0 tabular-nums">{brl(installment.balance_cents)}</dd>
          </div>
        </dl>
        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
          <legend className="mb-1.5 p-0 text-[13px] font-medium">Quanto a paciente está pagando?</legend>
          <label className="flex items-center gap-2 text-sm">
            <input type="radio" name="valor" checked={whole} onChange={() => setWhole(true)} className="size-4 accent-primary" />
            Valor integral ({brl(installment.balance_cents)})
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="radio" name="valor" checked={!whole} onChange={() => setWhole(false)} className="size-4 accent-primary" />
            Outro valor
          </label>
        </fieldset>
        {whole ? null : (
          <Field
            label="Valor recebido (R$)"
            inputMode="decimal"
            value={amount}
            onChange={(event) => setAmount(event.target.value)}
            error={errors['amount_cents'] ?? (typed === undefined ? 'Valor inválido.' : undefined)}
          />
        )}
        {whole && errors['amount_cents'] ? <span className="text-[13px] font-medium text-danger">{errors['amount_cents']}</span> : null}
        <span className="flex flex-wrap gap-3">
          <SelectField label="Forma" value={method} onChange={setMethod} error={errors['payment_method']} className="flex-1">
            <MethodOptions />
          </SelectField>
          <Field
            label="Data do pagamento"
            type="date"
            max={today}
            value={paidOn}
            onChange={(event) => setPaidOn(event.target.value)}
            error={errors['paid_on']}
            {...(method === 'credit_card' ? { hint: 'No cartão de crédito, a data sugerida é o vencimento.' } : {})}
            className="flex-1"
          />
        </span>
        <span className="text-[12.5px] leading-snug text-text-muted">
          {partial && typeof typed === 'number' ? `A parcela fica parcialmente paga; o saldo de ${brl(installment.balance_cents - typed)} continua nela, com o mesmo vencimento. ` : ''}
          Estorno exige motivo e nunca apaga o registro.
        </span>
        {general === null ? null : <ErrorBox title={general} />}
      </div>
    </Modal>
  );
}

/** Due date and method of an installment not paid (RN-FIN-007); the value only changes by amendment. */
function RescheduleDialog({ account, installment, onClose }: { account: PlanAccount; installment: PlanInstallment; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [due, setDue] = useState(installment.due_date);
  const [method, setMethod] = useState<string>(installment.payment_method);
  const run = async () => {
    const body: { version: number; due_date?: string; payment_method?: PaymentMethod } = { version: account.version };
    if (due !== installment.due_date) body.due_date = due;
    if (isPaymentMethod(method) && method !== installment.payment_method) body.payment_method = method;
    const { data } = await api.PATCH('/treatment-plans/{plan}/installments/{installment}', { params: { path: { plan: account.plan_id, installment: installment.id } }, body });
    if (data !== undefined) queryClient.setQueryData(accountKey(account.plan_id), data.data);
    await queryClient.invalidateQueries({ queryKey: patientReceivablesKey(account.patient_id) });
    onClose();
  };

  return (
    <ActionDialog
      title={`Alterar a parcela ${installment.number}`}
      text="Muda o vencimento ou a forma prevista. O valor da parcela só muda por aditivo."
      action="Salvar alteração"
      disabled={!isIsoDate(due) || (due === installment.due_date && method === installment.payment_method)}
      run={run}
      onClose={onClose}
    >
      <span className="flex flex-wrap gap-3">
        <Field label="Vencimento" type="date" value={due} onChange={(event) => setDue(event.target.value)} className="flex-1" />
        <SelectField label="Forma" value={method} onChange={setMethod} className="flex-1">
          <MethodOptions />
        </SelectField>
      </span>
    </ActionDialog>
  );
}

/** Reverses a whole payment with a reason (RN-FIN-014): the record stays, marked. */
function ReversalDialog({ account, installment, payment, onClose }: { account: PlanAccount; installment: PlanInstallment; payment: InstallmentPayment; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');
  const run = async () => {
    const { data } = await api.POST('/treatment-plans/{plan}/payments/{payment}/reversal', { params: { path: { plan: account.plan_id, payment: payment.id } }, body: { reason } });
    if (data !== undefined) queryClient.setQueryData(accountKey(account.plan_id), data.data);
    await queryClient.invalidateQueries({ queryKey: patientReceivablesKey(account.patient_id) });
    onClose();
  };

  return (
    <ActionDialog
      danger
      title={`Estornar o pagamento da parcela ${installment.number}?`}
      subtitle={`Pago em ${shortDate(payment.paid_on)} · ${PAYMENT_METHOD_LABELS[payment.payment_method]} · ${brl(payment.amount_cents)}`}
      text="O valor volta ao saldo da parcela. O pagamento continua no histórico, marcado como estornado, e o recibo deixa de valer. Para corrigir um valor, estorne e registre de novo."
      action="Estornar pagamento"
      disabled={reason.trim() === ''}
      run={run}
      onClose={onClose}
    >
      <Field label="Motivo do estorno" value={reason} maxLength={5000} onChange={(event) => setReason(event.target.value)} />
    </ActionDialog>
  );
}

type Dialog = { kind: 'pay' | 'reschedule'; installment: PlanInstallment } | { kind: 'reverse'; installment: PlanInstallment; payment: InstallmentPayment };

function PaymentLine({ payment, timeZone, canManage, onReceipt, onReverse }: { payment: InstallmentPayment; timeZone: string; canManage: boolean; onReceipt: () => void; onReverse: () => void }) {
  const by = payment.recorded_by_name ? ` · registrado por ${payment.recorded_by_name}` : '';

  return (
    <li aria-label={`Pagamento de ${brl(payment.amount_cents)} em ${shortDate(payment.paid_on)}`} className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[13px]">
      <span className={`flex-[1_1_260px] ${payment.reversed ? 'text-text-muted line-through' : ''}`}>
        {brl(payment.amount_cents)} em {shortDate(payment.paid_on)} · {PAYMENT_METHOD_LABELS[payment.payment_method]}
        {by}
      </span>
      {payment.reversal ? (
        <span className="basis-full text-[12.5px] text-text-muted">
          Estornado em {instantText(payment.reversal.at, timeZone)}
          {payment.reversal.by_name ? ` por ${payment.reversal.by_name}` : ''}. Motivo: {payment.reversal.reason}
        </span>
      ) : (
        <span className="flex gap-1.5">
          <Button variant="secondary" className={small} onClick={onReceipt}>
            Recibo (PDF)
          </Button>
          {canManage ? (
            <Button variant="secondary" className={small} onClick={onReverse}>
              Estornar
            </Button>
          ) : null}
        </span>
      )}
    </li>
  );
}

function InstallmentRow({
  account,
  installment,
  today,
  timeZone,
  onDialog,
  onReceipt,
}: {
  account: PlanAccount;
  installment: PlanInstallment;
  today: string;
  timeZone: string;
  onDialog: (dialog: Dialog) => void;
  onReceipt: (payment: InstallmentPayment) => void;
}) {
  const api = useApi();
  const queryClient = useQueryClient();
  const status = installmentStatus(installment, today);
  const canManage = account.may_manage_payments;
  const open = installment.status === 'open' || installment.status === 'partially_paid';
  const invoice = useMutation({
    mutationFn: async () => {
      const { data } = await api.PUT('/treatment-plans/{plan}/installments/{installment}/invoice', {
        params: { path: { plan: account.plan_id, installment: installment.id } },
        body: { invoice_issued: !installment.invoice_issued },
      });
      if (data !== undefined) queryClient.setQueryData(accountKey(account.plan_id), data.data);
    },
  });

  return (
    <li aria-label={`Parcela ${installment.number}`} className="flex flex-col gap-2 border-b border-[#EEF2F5] px-5 py-3.5 last:border-b-0">
      <div className="flex flex-wrap items-center gap-x-3.5 gap-y-2">
        <span
          aria-hidden="true"
          className={`flex size-8 shrink-0 items-center justify-center rounded-full text-[13px] font-bold ${installment.status === 'paid' ? 'bg-[#1D6B3A] text-surface' : status.tone === 'danger' ? 'bg-danger text-surface' : 'bg-[#E3EAEE] text-[#4A5B68]'}`}
        >
          {installment.number}
        </span>
        <span className="flex min-w-0 flex-[1_1_200px] flex-col gap-0.5">
          <span className="text-sm font-semibold">Vence {shortDate(installment.due_date)}</span>
          <span className="text-[13px] text-text-muted">{PAYMENT_METHOD_LABELS[installment.payment_method]}</span>
        </span>
        <span className="text-sm font-semibold tabular-nums">{brl(installment.amount_cents)}</span>
        <Tag tone={status.tone}>{status.label}</Tag>
        {canManage ? (
          <Button
            variant="secondary"
            aria-pressed={installment.invoice_issued}
            aria-label={`Nota fiscal emitida, parcela ${installment.number}`}
            busy={invoice.isPending}
            className={`${small} ${installment.invoice_issued ? 'border-[#BFE3CC] bg-success-soft text-success-strong' : ''}`}
            onClick={() => invoice.mutate()}
          >
            {installment.invoice_issued ? '✓ NF emitida' : '+ NF pendente'}
          </Button>
        ) : (
          <span className="text-[13px] text-text-muted">{installment.invoice_issued ? 'NF emitida' : 'NF pendente'}</span>
        )}
        {canManage && open ? (
          <span className="flex gap-1.5">
            <Button className={small} variant={installment.overdue ? 'primary' : 'secondary'} onClick={() => onDialog({ kind: 'pay', installment })}>
              {installment.status === 'partially_paid' ? 'Receber saldo' : 'Receber'}
            </Button>
            <Button variant="secondary" className={small} aria-label={`Alterar vencimento ou forma da parcela ${installment.number}`} onClick={() => onDialog({ kind: 'reschedule', installment })}>
              Alterar
            </Button>
          </span>
        ) : null}
      </div>
      {invoice.isError ? <ErrorBox title={errorText(invoice.error)} /> : null}
      {installment.payments.length > 0 ? (
        <ul aria-label={`Pagamentos da parcela ${installment.number}`} className="m-0 ml-[46px] flex list-none flex-col gap-1.5 p-0">
          {installment.payments.map((payment) => (
            <PaymentLine
              key={payment.id}
              payment={payment}
              timeZone={timeZone}
              canManage={canManage}
              onReceipt={() => onReceipt(payment)}
              onReverse={() => onDialog({ kind: 'reverse', installment, payment })}
            />
          ))}
        </ul>
      ) : null}
    </li>
  );
}

/** The next thing to do with the money (prototype: "Parcela 2 está atrasada há 8 dias"). */
function NextAction({ account, today, onPay }: { account: PlanAccount; today: string; onPay: (installment: PlanInstallment) => void }) {
  if (account.cancellation !== null) return null;
  const open = account.installments.filter((installment) => installment.balance_cents > 0 && installment.status !== 'cancelled');
  const late = open.find((installment) => installment.overdue);
  const next = late ?? open[0];

  if (next === undefined) {
    return (
      <Card aria-label="Próxima ação" className="flex items-center gap-3 px-5 py-4">
        <span className="text-sm font-semibold text-success-strong">Plano quitado. Nenhuma parcela em aberto.</span>
      </Card>
    );
  }

  const days = daysBetween(next.due_date, today);
  const title = late ? `Parcela ${late.number} está atrasada há ${days === 1 ? '1 dia' : `${days} dias`}` : `Tudo em dia. Próxima parcela: ${next.number}, em ${shortDate(next.due_date)}`;

  return (
    <Card aria-label="Próxima ação" className={`flex flex-wrap items-center gap-3 px-5 py-4 ${late ? 'border-[#F3C7C1] bg-danger-soft' : ''}`}>
      <span className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
        <span className={`text-sm font-semibold ${late ? 'text-danger-strong' : ''}`}>{title}</span>
        <span className="text-[13px] text-text-muted">
          {late ? 'Saldo' : 'Valor'} {brl(next.balance_cents)} · {PAYMENT_METHOD_LABELS[next.payment_method]}
        </span>
      </span>
      {account.may_manage_payments ? (
        <Button variant={late ? 'primary' : 'secondary'} onClick={() => onPay(next)}>
          {late ? 'Receber agora' : 'Receber'}
        </Button>
      ) : null}
    </Card>
  );
}

/**
 * An approved plan (RN-FIN-007 to 016; prototype PlanoTratamento, stage
 * "Tratamento e pagamentos"): what was paid and what is left, the next
 * installment to receive, the installments with their payments, the invoice
 * mark and the receipts. Right after the approval the account may not be open
 * yet: the page waits for it (T-277).
 */
export function PlanAccountView({ plan, patientName, today, timeZone }: { plan: TreatmentPlan; patientName: string; today: string; timeZone: string }) {
  const api = useApi();
  const expected = { total_cents: plan.total_cents, cancelled: plan.status === 'cancelled' };
  const account = usePlanAccount(plan.id, true, expected);
  const [change, setChange] = useState<'amend' | 'cancel' | null>(null);
  const [tab, setTab] = useState<'installments' | 'treatment'>('installments');
  const [dialog, setDialog] = useState<Dialog | null>(null);
  const receipt = useMutation({
    mutationFn: (payment: InstallmentPayment) =>
      openPdf(async () => {
        const { data } = await api.GET('/treatment-plans/{plan}/payments/{payment}/receipt', { params: { path: { plan: plan.id, payment: payment.id } }, parseAs: 'blob' });

        return data;
      }),
  });
  const data = account.data ?? null;
  const updating = data !== null && !accountFollows(data, expected);
  const { money, clinic } = situation(plan, data);
  const counted = plan.items.filter((item) => item.status !== 'cancelled');
  const done = counted.filter((item) => item.status === 'done').length;
  const paidShare = data === null || data.total_cents === 0 ? (data?.settled ? 100 : 0) : Math.round((data.paid_cents / data.total_cents) * 100);

  return (
    <>
      {plan.cancellation ? (
        <Notice tone="neutral">
          Plano cancelado em {instantText(plan.cancellation.at, timeZone)}
          {plan.cancellation.by_name ? ` por ${plan.cancellation.by_name}` : ''}.{plan.cancellation.reason ? ` Motivo: ${sentence(plan.cancellation.reason)}` : ''} Devolvido {brl(plan.cancellation.refund_cents)}, retido{' '}
          {brl(plan.cancellation.retained_cents)}.
        </Notice>
      ) : null}
      {plan.conclusion ? (
        <Notice tone="success">
          Tratamento concluído em {instantText(plan.conclusion.at, timeZone)}
          {plan.conclusion.by_name ? ` por ${plan.conclusion.by_name}` : ''}.{plan.conclusion.reason ? ` Motivo do encerramento: ${sentence(plan.conclusion.reason)}` : ''}
        </Notice>
      ) : null}
      {receipt.isError ? <ErrorBox title={errorText(receipt.error)} /> : null}
      {updating ? (
        <p role="status" className="m-0 rounded-xl bg-primary-soft px-4 py-2.5 text-sm text-primary-strong">
          Atualizando as parcelas com a última mudança do plano…
        </p>
      ) : null}

      <div className="grid items-stretch gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <Card aria-labelledby="pl-valores" className="flex flex-col gap-3 px-5 py-[18px]">
          <h2 id="pl-valores" className="sr-only">
            Valores
          </h2>
          <dl className="m-0 grid grid-cols-3 gap-3">
            <div className="flex flex-col gap-0.5">
              <dt className="text-xs text-text-muted">Valor do plano</dt>
              <dd className="m-0 text-lg font-semibold tabular-nums">{brl(data?.total_cents ?? plan.total_cents)}</dd>
            </div>
            <div className="flex flex-col gap-0.5">
              <dt className="text-xs text-text-muted">Pago</dt>
              <dd className="m-0 text-lg font-semibold tabular-nums text-success-strong">{data === null ? '—' : brl(data.paid_cents)}</dd>
            </div>
            <div className="flex flex-col gap-0.5">
              <dt className="text-xs text-text-muted">Falta pagar</dt>
              <dd className={`m-0 text-lg font-semibold tabular-nums ${data !== null && data.overdue_cents > 0 ? 'text-danger' : ''}`}>{data === null ? '—' : brl(data.open_cents)}</dd>
            </div>
          </dl>
          <div role="progressbar" aria-label="Pago do plano" aria-valuemin={0} aria-valuemax={100} aria-valuenow={paidShare} className="h-2 overflow-hidden rounded-full bg-[#E3EAEE]">
            <div className={`h-full rounded-full ${data !== null && data.overdue_cents > 0 ? 'bg-danger' : 'bg-[#1D6B3A]'}`} style={{ width: `${paidShare}%` }} />
          </div>
          <p className="m-0 text-[13px] text-text-muted">
            Situação: Financeiro {money} · Clínico {clinic}
          </p>
        </Card>
        {data === null ? (
          <Card aria-label="Próxima ação" className="flex items-center px-5 py-4">
            {account.isError ? <ErrorBox title={errorText(account.error)} /> : <span role="status" className="text-sm text-text-muted">Preparando as parcelas…</span>}
          </Card>
        ) : (
          <NextAction account={data} today={today} onPay={(installment) => setDialog({ kind: 'pay', installment })} />
        )}
      </div>

      <Card className="flex flex-col">
        <div role="tablist" aria-label="Plano aprovado" className="flex gap-1 border-b border-[#E3EAEE] px-3">
          {(
            [
              ['installments', 'Parcelas'],
              ['treatment', `Tratamento · ${done} de ${counted.length} ${counted.length === 1 ? 'realizado' : 'realizados'}`],
            ] as const
          ).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={tab === key}
              onClick={() => setTab(key)}
              className={`-mb-px min-h-11 border-0 border-b-2 bg-transparent px-3.5 text-sm ${tab === key ? 'border-primary font-semibold text-primary-strong' : 'border-transparent font-medium text-neutral-strong hover:text-text'}`}
            >
              {label}
            </button>
          ))}
        </div>
        {tab === 'treatment' ? (
          <div role="tabpanel" aria-label="Tratamento">
            <PlanTreatment plan={plan} today={today} />
          </div>
        ) : (
          <div role="tabpanel" aria-label="Parcelas">
            {data === null ? (
              <p role="status" className="m-0 px-5 py-[18px] text-sm text-text-muted">
                As parcelas aparecem aqui em instantes.
              </p>
            ) : (
              <ul aria-label="Parcelas do plano" className="m-0 list-none p-0">
                {data.installments.map((installment) => (
                  <InstallmentRow key={installment.id} account={data} installment={installment} today={today} timeZone={timeZone} onDialog={setDialog} onReceipt={(payment) => receipt.mutate(payment)} />
                ))}
              </ul>
            )}
          </div>
        )}
      </Card>

      {plan.may_amend || plan.may_cancel ? (
        <Card aria-label="Mudanças no plano" className="flex flex-wrap items-center gap-3 px-5 py-4">
          <span className="flex-[1_1_320px] text-[13px] text-text-muted">
            {data === null || updating ? 'Espere as parcelas ficarem prontas para mudar o plano.' : 'Mudar itens de plano aprovado gera um aditivo: só as parcelas não pagas são recalculadas.'}
          </span>
          {plan.may_amend ? (
            <Button variant="secondary" disabled={data === null || updating} onClick={() => setChange('amend')}>
              Alterar itens (aditivo)
            </Button>
          ) : null}
          {plan.may_cancel ? (
            <Button variant="secondary" className="border-[#E9B9B4] text-danger hover:bg-danger-soft" disabled={data === null || updating} onClick={() => setChange('cancel')}>
              Cancelar plano
            </Button>
          ) : null}
        </Card>
      ) : null}
      {change === null || data === null ? null : change === 'amend' ? (
        <AmendmentDialog plan={plan} account={data} today={today} onClose={() => setChange(null)} />
      ) : (
        <CancellationDialog plan={plan} account={data} today={today} onClose={() => setChange(null)} />
      )}

      {dialog === null || data === null ? null : dialog.kind === 'reverse' ? (
        <ReversalDialog account={data} installment={dialog.installment} payment={dialog.payment} onClose={() => setDialog(null)} />
      ) : dialog.kind === 'pay' ? (
        <PaymentDialog account={data} installment={dialog.installment} patientName={patientName} today={today} onClose={() => setDialog(null)} />
      ) : (
        <RescheduleDialog account={data} installment={dialog.installment} onClose={() => setDialog(null)} />
      )}
    </>
  );
}
