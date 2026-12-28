import type { PaymentMethod, TreatmentPlan } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Modal, Tag, type Tone } from '@odontoapp/ui';
import { useMutation } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { shortDate } from '../agenda';
import { useApi } from '../api';
import { initials } from '../currentUser';
import { openPdf } from '../documents';
import { fieldErrors } from '../forms';
import { isPaymentMethod, MAX_INSTALLMENTS, PAYMENT_METHOD_LABELS, PAYMENT_METHODS } from '../plans';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

export const small = 'h-8 px-2.5 text-[13px] wide:h-8';
export const dangerSmall = `${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`;

/** Whether the plan left the quote (RN-PLA-021): it is a "Plano", with installments. */
export const isApproved = (plan: TreatmentPlan) => plan.status === 'approved' || plan.status === 'concluded' || plan.status === 'cancelled';

/** "Orçamento #2026-014" while a quote, "Plano #2026-014" after the approval. */
export const planTitle = (plan: TreatmentPlan) => `${isApproved(plan) ? 'Plano' : 'Orçamento'} #${plan.number}`;

/** The situation of a plan (RN-PLA-020, 021, 024, 026, 027, 040): a draft past its validity is "Vencido". */
export function planTag(plan: TreatmentPlan): { label: string; tone: Tone } {
  switch (plan.status) {
    case 'refused':
      return { label: 'Recusado', tone: 'neutral' };
    case 'approved':
      return { label: 'Aprovado', tone: 'success' };
    case 'concluded':
      return { label: 'Concluído', tone: 'primary' };
    case 'cancelled':
      return { label: 'Cancelado', tone: 'neutral' };
    default:
      return plan.expired ? { label: 'Vencido', tone: 'warning' } : { label: 'Orçamento', tone: 'neutral' };
  }
}

/** The three stages of the prototype: quote, approval, treatment and payments (RN-PLA-020, 021, 024). */
export function Steps({ current, refused = false }: { current: 0 | 1 | 2; refused?: boolean }) {
  const steps = [
    [refused ? 'Orçamento recusado' : 'Orçamento', refused ? 'Não gera parcelas' : 'Itens e valores'],
    ['Aprovação', 'Parcelas combinadas'],
    ['Tratamento e pagamentos', 'Receber e marcar realizado'],
  ] as const;

  return (
    <ol aria-label="Etapas do plano" className="m-0 grid list-none grid-cols-1 gap-2 p-0 sm:grid-cols-3">
      {steps.map(([label, sub], index) => {
        const isCurrent = index === current;
        const done = index < current;

        return (
          <li key={label} aria-current={isCurrent ? 'step' : undefined} className={`flex items-center gap-3 rounded-xl px-3.5 py-2.5 ${isCurrent ? (refused ? 'bg-[#F4F5F6]' : 'bg-[#E6F2F4]') : ''}`}>
            <span
              aria-hidden="true"
              className={`flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-bold ${
                isCurrent ? (refused ? 'bg-[#555555] text-surface' : 'bg-primary text-surface') : done ? 'bg-[#E4F4EA] text-[#1D6B3A]' : 'bg-[#E3EAEE] text-[#4A5B68]'
              }`}
            >
              {isCurrent && refused ? '✕' : done ? '✓' : index + 1}
            </span>
            <span className="flex flex-col">
              <span className={`text-sm font-semibold ${isCurrent ? 'text-text' : 'text-[#4A5B68]'}`}>{label}</span>
              <span className="text-xs text-text-muted">{sub}</span>
            </span>
          </li>
        );
      })}
    </ol>
  );
}

export function Line({ term, children, strong = false }: { term: string; children: ReactNode; strong?: boolean }) {
  return (
    <div className={`flex items-baseline justify-between gap-3 ${strong ? 'border-t border-[#EEF2F5] pt-3 text-base font-semibold' : 'text-sm'}`}>
      <dt className={strong ? '' : 'text-text-muted'}>{term}</dt>
      <dd className="m-0 tabular-nums">{children}</dd>
    </div>
  );
}

/** A confirmation with an action on the server; a refusal shows inside it. */
export function ActionDialog({
  title,
  subtitle,
  text,
  action,
  back = 'Voltar',
  danger = false,
  disabled = false,
  run,
  onClose,
  children,
}: {
  title: string;
  subtitle?: string;
  text?: ReactNode;
  action: string;
  back?: string;
  danger?: boolean;
  disabled?: boolean;
  run: () => Promise<void>;
  onClose: () => void;
  children?: ReactNode;
}) {
  const mutation = useMutation({ mutationFn: run });
  const violations = fieldErrors(mutation.error);

  return (
    <Modal
      alert={danger}
      title={title}
      {...(subtitle === undefined ? {} : { subtitle })}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            {back}
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} busy={mutation.isPending} disabled={disabled} onClick={() => mutation.mutate()}>
            {action}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        {text === undefined ? null : <p className="m-0 text-sm leading-normal">{text}</p>}
        {children}
        {mutation.isError && Object.keys(violations).length === 0 ? <ErrorBox title={errorText(mutation.error)} /> : null}
        {Object.keys(violations).length > 0 ? <ErrorBox title="Confira os campos." messages={Object.values(violations)} /> : null}
      </div>
    </Modal>
  );
}

/** The header of a plan out of the editor: patient, number, situation, author, responsible and stages. */
export function PlanHeading({ plan, patientName, current, meta, children }: { plan: TreatmentPlan; patientName: string; current: 0 | 1 | 2; meta: string; children?: ReactNode }) {
  const tag = planTag(plan);

  return (
    <div className="flex flex-col gap-4 px-6 py-5">
      <div className="flex flex-wrap items-start gap-x-5 gap-y-3">
        <div aria-hidden="true" className="bg-gradient-dark flex size-14 shrink-0 items-center justify-center rounded-2xl text-lg font-bold text-surface">
          {initials(patientName)}
        </div>
        <div className="flex min-w-0 flex-[1_1_360px] flex-col gap-1.5">
          <span className="flex flex-wrap items-center gap-2">
            <h1 className="m-0 text-2xl font-bold tracking-[-0.01em]">{planTitle(plan)}</h1>
            <Tag tone={current === 1 ? 'primary' : tag.tone}>{current === 1 ? 'Aprovando' : tag.label}</Tag>
          </span>
          <span className="text-sm text-text-muted">{meta}</span>
        </div>
        <div className="flex flex-col gap-0.5">
          <span className="text-xs text-text-muted">Responsável</span>
          <span className="text-sm font-medium">{plan.responsible_name ?? 'Profissional que não atende mais'}</span>
        </div>
        {children}
      </div>
      <Steps current={current} />
    </div>
  );
}

/** The options of RN-FIN-005, with an empty first one when nothing is chosen yet. */
export function MethodOptions({ empty }: { empty?: string }) {
  return (
    <>
      {empty === undefined ? null : <option value="">{empty}</option>}
      {PAYMENT_METHODS.map((method) => (
        <option key={method} value={method}>
          {PAYMENT_METHOD_LABELS[method]}
        </option>
      ))}
    </>
  );
}

/** "2026-01-31" a valid date of the calendar. */
export const isIsoDate = (text: string) => /^\d{4}-\d{2}-\d{2}$/.test(text) && new Date(`${text}T12:00:00Z`).toISOString().slice(0, 10) === text;

/**
 * Prints the quote (RN-PLA-022, D-088): the proposed terms are typed now and
 * are not kept; left empty, the PDF says "À vista".
 */
export function QuotePdfDialog({ plan, today, onClose }: { plan: TreatmentPlan; today: string; onClose: () => void }) {
  const api = useApi();
  const [count, setCount] = useState('');
  const [first, setFirst] = useState(today);
  const [method, setMethod] = useState('');
  const withTerms = count !== '';
  const print = useMutation({
    mutationFn: () =>
      openPdf(async () => {
        const query: { installments_count?: number; first_due_date?: string; payment_method?: PaymentMethod } = {};
        if (withTerms) {
          query.installments_count = Number(count);
          if (first !== '') query.first_due_date = first;
          if (isPaymentMethod(method)) query.payment_method = method;
        }
        const { data } = await api.GET('/treatment-plans/{plan}/pdf', { params: { path: { plan: plan.id }, query }, parseAs: 'blob' });

        return data;
      }),
    onSuccess: onClose,
  });
  const errors = fieldErrors(print.error);
  const general = print.isError && Object.keys(errors).length === 0 ? errorText(print.error) : null;

  return (
    <Modal
      title="Imprimir orçamento"
      subtitle={`Orçamento #${plan.number} · válido até ${shortDate(plan.valid_until)}`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={print.isPending} disabled={withTerms && method === ''} onClick={() => print.mutate()}>
            Gerar PDF
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3.5">
        <p className="m-0 text-sm leading-normal">As condições propostas saem no PDF e não ficam gravadas no plano. Sem parcelas, sai &quot;À vista&quot;.</p>
        <SelectField label="Parcelas" value={count} onChange={setCount} error={errors['installments_count']}>
          <option value="">À vista (sem parcelas)</option>
          {Array.from({ length: MAX_INSTALLMENTS }, (_, index) => index + 1).map((n) => (
            <option key={n} value={String(n)}>
              {n === 1 ? '1 parcela' : `${n} parcelas`}
            </option>
          ))}
        </SelectField>
        {withTerms ? (
          <span className="flex flex-wrap gap-3">
            <Field label="1º vencimento" type="date" value={first} onChange={(event) => setFirst(event.target.value)} error={errors['first_due_date']} className="flex-1" />
            <SelectField label="Forma de pagamento" value={method} onChange={setMethod} error={errors['payment_method']} className="flex-1">
              <MethodOptions empty="Escolha a forma" />
            </SelectField>
          </span>
        ) : null}
        {general === null ? null : <ErrorBox title={general} />}
      </div>
    </Modal>
  );
}

/** Prints an approved, concluded or cancelled plan with its installments as they are (RN-PLA-022). */
export function PrintPlanButton({ plan }: { plan: TreatmentPlan }) {
  const api = useApi();
  const print = useMutation({
    mutationFn: () =>
      openPdf(async () => {
        const { data } = await api.GET('/treatment-plans/{plan}/pdf', { params: { path: { plan: plan.id } }, parseAs: 'blob' });

        return data;
      }),
  });

  return (
    <div className="flex flex-col items-end gap-1.5">
      <Button variant="secondary" busy={print.isPending} onClick={() => print.mutate()}>
        Imprimir plano (PDF)
      </Button>
      {print.isError ? <span className="text-[13px] font-medium text-danger">{errorText(print.error)}</span> : null}
    </div>
  );
}
