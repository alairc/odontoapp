import { type InstallmentTerms, type PaymentMethod, type TreatmentPlan } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { brl, moneyInput, parseMoney } from '../catalog';
import { fieldErrors } from '../forms';
import { isPaymentMethod, MAX_INSTALLMENTS, patientPlansKey, patientReceivablesKey, planKey, redistribute } from '../plans';
import { errorText } from './PatientsPage';
import { isIsoDate, MethodOptions } from './planParts';
import { SelectField } from './userParts';

/** An installment as typed: the value stays text until it leaves the field. */
interface Draft {
  amount: string;
  due: string;
  method: PaymentMethod;
}

const draftOf = (line: InstallmentTerms): Draft => ({ amount: moneyInput(line.amount_cents), due: line.due_date, method: line.payment_method });

/**
 * The approval (RN-PLA-021, RN-FIN-001 to 006; prototype PlanoTratamento,
 * stage "Aprovação"). The server proposes the even split (T-277); each
 * installment may then change value, due date and method, and a new value
 * spreads the difference over the following ones (RN-FIN-003). The server
 * checks the sum again on approval. The down payment is the first
 * installment, recorded as paid (RN-FIN-004, T-278), and only shows to
 * whoever may record payments (RN-FIN-009).
 */
export function PlanApproval({ plan, today, canRecordPayments, onBack }: { plan: TreatmentPlan; today: string; canRecordPayments: boolean; onBack: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [count, setCount] = useState('1');
  const [first, setFirst] = useState(today);
  const [method, setMethod] = useState('');
  const [downPayment, setDownPayment] = useState(false);
  const [lines, setLines] = useState<Draft[]>([]);
  const total = plan.total_cents;

  const proposal = useMutation({
    mutationFn: async (terms: { count: string; first: string; method: string }) => {
      if (!isPaymentMethod(terms.method)) return [];
      const { data } = await api.GET('/treatment-plans/{plan}/installment-proposal', {
        params: { path: { plan: plan.id }, query: { installments_count: Number(terms.count), first_due_date: terms.first, payment_method: terms.method } },
      });
      if (data === undefined) throw new Error('Resposta vazia das parcelas.');

      return data.data.installments;
    },
    onSuccess: (installments) => setLines(installments.map(draftOf)),
  });
  const propose = (terms: { count?: string; first?: string; method?: string }) => {
    const next = { count, first, method, ...terms };
    if (terms.count !== undefined) setCount(terms.count);
    if (terms.first !== undefined) setFirst(terms.first);
    if (terms.method !== undefined) setMethod(terms.method);
    if (isPaymentMethod(next.method) && isIsoDate(next.first)) {
      proposal.mutate(next);
    } else {
      setLines([]);
    }
  };

  const approve = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/treatment-plans/{plan}/approval', {
        params: { path: { plan: plan.id } },
        body: {
          version: plan.version,
          payment_method: isPaymentMethod(method) ? method : null,
          installments: lines.map((line) => ({ amount_cents: parseMoney(line.amount) ?? null, due_date: line.due === '' ? null : line.due, payment_method: line.method })),
          down_payment: downPayment,
        },
      });
      if (data === undefined) throw new Error('Resposta vazia do plano.');

      return data.data;
    },
    onSuccess: async (approved) => {
      queryClient.setQueryData(planKey(plan.id), approved);
      await queryClient.invalidateQueries({ queryKey: patientPlansKey(plan.patient_id) });
      await queryClient.invalidateQueries({ queryKey: patientReceivablesKey(plan.patient_id) });
    },
  });

  const errors = { ...fieldErrors(proposal.error), ...fieldErrors(approve.error) };
  const failure = approve.error ?? proposal.error;
  const general = failure !== null && Object.keys(errors).length === 0 ? errorText(failure) : null;
  const amounts = lines.map((line) => parseMoney(line.amount));
  const sum = amounts.reduce<number>((acc, amount) => acc + (amount ?? 0), 0);
  const broken = amounts.some((amount) => amount === undefined || amount === null);
  const mismatch = lines.length > 0 && !broken && sum !== total;
  const change = (index: number, patch: Partial<Draft>) => setLines(lines.map((line, at) => (at === index ? { ...line, ...patch } : line)));
  const spread = (index: number) => {
    const amount = parseMoney(lines[index]?.amount ?? '');
    if (amount === undefined || amount === null) return;
    const terms = lines.map((line, at): InstallmentTerms => ({ number: at + 1, amount_cents: at === index ? amount : (parseMoney(line.amount) ?? 0), due_date: line.due, payment_method: line.method }));
    const spreadLines = redistribute(terms, index, amount, total);
    setLines((spreadLines ?? terms).map((line, at) => ({ ...(lines[at] as Draft), amount: moneyInput(line.amount_cents) })));
  };

  return (
    <Card aria-labelledby="pl-aprovacao" className="flex flex-col gap-4 px-6 py-5">
      <h2 id="pl-aprovacao" className="m-0 text-lg font-semibold">
        Como a paciente vai pagar?
      </h2>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div className="flex flex-col gap-1">
          <span className="text-[13px] font-medium">Valor do plano</span>
          <span className="flex h-11 items-center text-lg font-semibold tabular-nums">{brl(total)}</span>
        </div>
        <SelectField label="Parcelas" value={count} onChange={(value) => propose({ count: value })} error={errors['installments_count']}>
          {Array.from({ length: MAX_INSTALLMENTS }, (_, index) => index + 1).map((n) => (
            <option key={n} value={String(n)}>
              {n === 1 ? '1 (à vista)' : String(n)}
            </option>
          ))}
        </SelectField>
        <Field label="1º vencimento" type="date" value={first} onChange={(event) => propose({ first: event.target.value })} error={errors['first_due_date']} />
        <SelectField label="Forma de pagamento" value={method} onChange={(value) => propose({ method: value })} error={errors['payment_method']}>
          <MethodOptions empty="Escolha a forma" />
        </SelectField>
      </div>
      {canRecordPayments ? (
        <label className="flex items-start gap-2.5 text-sm">
          <input type="checkbox" checked={downPayment} onChange={(event) => setDownPayment(event.target.checked)} className="mt-0.5 size-4 accent-primary" />
          <span className="flex flex-col gap-0.5">
            <span className="font-medium">1ª parcela paga agora (entrada)</span>
            <span className="text-[12.5px] text-text-muted">A 1ª parcela fica registrada como paga hoje, na forma dela.</span>
          </span>
        </label>
      ) : null}
      {errors['down_payment'] ? <span className="text-[13px] font-medium text-danger">{errors['down_payment']}</span> : null}

      {lines.length === 0 ? (
        <p className="m-0 text-sm text-text-muted">{proposal.isPending ? 'Calculando as parcelas…' : 'Escolha a forma de pagamento para ver as parcelas.'}</p>
      ) : (
        <ol aria-label="Parcelas propostas" className="m-0 flex list-none flex-col gap-2 p-0">
          {lines.map((line, index) => {
            const n = index + 1;
            const amountError = errors[`installments.${index}.amount_cents`] ?? (amounts[index] === undefined ? 'Valor inválido.' : amounts[index] === null ? 'Informe o valor da parcela.' : undefined);

            return (
              <li key={n} aria-label={`Parcela ${n}`} className="flex flex-wrap items-start gap-3 rounded-xl border border-[#EEF2F5] px-3.5 py-3">
                <span aria-hidden="true" className="mt-6 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-[13px] font-bold text-primary-strong">
                  {n}
                </span>
                <Field
                  label="Valor (R$)"
                  inputMode="decimal"
                  value={line.amount}
                  onChange={(event) => change(index, { amount: event.target.value })}
                  onBlur={() => spread(index)}
                  error={amountError}
                  className="w-[150px]"
                />
                <Field label="Vencimento" type="date" value={line.due} onChange={(event) => change(index, { due: event.target.value })} error={errors[`installments.${index}.due_date`]} className="w-[180px]" />
                <SelectField
                  label="Forma"
                  value={line.method}
                  onChange={(value) => (isPaymentMethod(value) ? change(index, { method: value }) : undefined)}
                  error={errors[`installments.${index}.payment_method`]}
                  className="w-[200px]"
                >
                  <MethodOptions />
                </SelectField>
                {index === 0 && downPayment ? <span className="mt-8 text-[12.5px] font-medium text-success-strong">Entrada, paga hoje</span> : null}
              </li>
            );
          })}
        </ol>
      )}
      {lines.length > 0 ? (
        <div className="flex flex-wrap items-baseline justify-between gap-2 border-t border-[#EEF2F5] pt-3 text-sm">
          <span className="text-text-muted">Soma das parcelas</span>
          <span className={`font-semibold tabular-nums ${mismatch ? 'text-danger' : ''}`}>
            {brl(sum)} de {brl(total)}
          </span>
        </div>
      ) : null}
      {mismatch ? <span className="text-[13px] font-medium text-danger">A soma das parcelas precisa ser igual ao valor do plano.</span> : null}
      {errors['installments'] ? <ErrorBox title={errors['installments']} /> : null}
      {errors['items'] ? <ErrorBox title={errors['items']} /> : null}
      {general === null ? null : <ErrorBox title={general} />}
      <Notice tone="info">Dá para ajustar valor e vencimento de cada parcela antes de confirmar; a diferença vai para as seguintes. Centavos que sobram vão para a 1ª parcela.</Notice>
      <div className="flex flex-wrap justify-end gap-2">
        <Button variant="secondary" onClick={onBack}>
          Voltar
        </Button>
        <Button busy={approve.isPending} disabled={lines.length === 0 || broken || mismatch} onClick={() => approve.mutate()}>
          Confirmar aprovação
        </Button>
      </div>
    </Card>
  );
}
