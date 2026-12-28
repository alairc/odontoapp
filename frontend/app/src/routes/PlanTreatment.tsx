import type { PlanItemExecution, TreatmentPlan, TreatmentPlanItem } from '@odontoapp/api-client';
import { Button, Field, Tag, type Tone } from '@odontoapp/ui';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { shortDate } from '../agenda';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { useProfessionals } from '../patients';
import { patientPlansKey, placeText, planKey } from '../plans';
import { TextAreaField } from './documentParts';
import { ActionDialog, small } from './planParts';
import { SelectField } from './userParts';

/** RN-PLA-027, as the server takes it (TEXT_TOO_LONG past 500). */
export const REASON_MAX = 500;

/** The items the treatment counts: all but the ones an amendment took out (RN-PLA-033); those cancelled on closing stay, not done (RN-PLA-027). */
export function treatmentCount(plan: TreatmentPlan): string {
  const counted = plan.items.filter((item) => item.status !== 'cancelled' || item.cancellation?.keeps_value === true);
  const done = counted.filter((item) => item.status === 'done').length;

  return `${done} de ${counted.length} ${counted.length === 1 ? 'realizado' : 'realizados'}`;
}

/** "Realizado em 05/11/2026 · Dra. Maria Teles", "1 de 2 realizados", "Pendente" or the cancellation (RN-PLA-014, 027, 033). */
export function itemSituation(item: TreatmentPlanItem): { label: string; tone: Tone } {
  if (item.status === 'cancelled' && item.done_units > 0) return { label: `${item.done_units} de ${item.quantity} realizados · restante cancelado`, tone: 'primary' };
  if (item.status === 'cancelled') return { label: item.cancellation?.keeps_value ? 'Cancelado no encerramento' : 'Cancelado no aditivo', tone: 'neutral' };
  const last = item.executions.filter((execution) => !execution.undone).at(-1);
  if (item.status === 'done' && last !== undefined) return { label: `Realizado em ${shortDate(last.performed_on)}${last.professional_name ? ` · ${last.professional_name}` : ''}`, tone: 'success' };
  if (item.done_units > 0) return { label: `${item.done_units} de ${item.quantity} realizados`, tone: 'primary' };

  return { label: 'Pendente', tone: 'neutral' };
}

/** Keeps the plan the server answered, and the list of the record in step. */
function usePlanSaver(plan: TreatmentPlan) {
  const queryClient = useQueryClient();

  return async (saved: TreatmentPlan | undefined) => {
    if (saved !== undefined) queryClient.setQueryData(planKey(plan.id), saved);
    await queryClient.invalidateQueries({ queryKey: patientPlansKey(plan.patient_id) });
  };
}

/**
 * One unit done (RN-PLA-014, T-290): the date is today unless another, never
 * in the future; the professional is the user when a professional, else one
 * is chosen.
 */
function ExecutionDialog({ plan, item, today, onClose }: { plan: TreatmentPlan; item: TreatmentPlanItem; today: string; onClose: () => void }) {
  const api = useApi();
  const keep = usePlanSaver(plan);
  const me = useCurrentUser();
  const professionals = useProfessionals();
  const mine = me.data?.user.kind === 'professional' ? me.data.user.id : '';
  const [performedOn, setPerformedOn] = useState(today);
  const [chosen, setChosen] = useState<string | null>(null);
  const professionalId = chosen ?? mine;
  const run = async () => {
    const { data } = await api.POST('/treatment-plans/{plan}/items/{item}/executions', {
      params: { path: { plan: plan.id, item: item.id } },
      body: { version: plan.version, performed_on: performedOn === '' ? null : performedOn, professional_id: professionalId === '' ? null : professionalId },
    });
    await keep(data?.data);
    onClose();
  };
  const unit = item.quantity > 1 ? ` Unidade ${item.done_units + 1} de ${item.quantity}.` : '';

  return (
    <ActionDialog title={`Marcar realizado: ${item.description}`} text={`Guarda a data e quem realizou.${unit}`} action="Marcar realizado" disabled={professionalId === ''} run={run} onClose={onClose}>
      <Field label="Data" type="date" max={today} value={performedOn} onChange={(event) => setPerformedOn(event.target.value)} />
      <SelectField label="Profissional" value={professionalId} onChange={setChosen}>
        {mine === '' ? <option value="">Escolha o profissional</option> : null}
        {(professionals.data ?? []).map((professional) => (
          <option key={professional.user_id} value={professional.user_id}>
            {professional.name}
          </option>
        ))}
      </SelectField>
    </ActionDialog>
  );
}

/** Undoes one unit (RN-PLA-014): the record stays, marked as undone. */
function UndoDialog({ plan, item, execution, onClose }: { plan: TreatmentPlan; item: TreatmentPlanItem; execution: PlanItemExecution; onClose: () => void }) {
  const api = useApi();
  const keep = usePlanSaver(plan);
  const run = async () => {
    const { data } = await api.DELETE('/treatment-plans/{plan}/executions/{execution}', { params: { path: { plan: plan.id, execution: execution.id } }, body: { version: plan.version } });
    await keep(data?.data);
    onClose();
  };

  return (
    <ActionDialog
      title={`Desfazer a realização de ${shortDate(execution.performed_on)}?`}
      text={`${item.description} ${item.status === 'cancelled' ? 'deixa de ter essa unidade realizada. O tratamento continua encerrado.' : 'volta a ter essa unidade pendente.'} O registro continua no histórico, marcado como desfeito.`}
      action="Desfazer"
      run={run}
      onClose={onClose}
    />
  );
}

/** "Encerrar tratamento" (RN-PLA-027, T-293): pending items are cancelled, the value and the installments stay. */
function ClosureDialog({ plan, onClose }: { plan: TreatmentPlan; onClose: () => void }) {
  const api = useApi();
  const keep = usePlanSaver(plan);
  const [reason, setReason] = useState('');
  const pending = plan.items.filter((item) => item.status === 'pending').length;
  const run = async () => {
    const { data } = await api.POST('/treatment-plans/{plan}/closure', { params: { path: { plan: plan.id } }, body: { version: plan.version, reason } });
    await keep(data?.data);
    onClose();
  };

  return (
    <ActionDialog
      title="Encerrar o tratamento?"
      text={`${pending === 1 ? 'O item pendente é cancelado' : `Os ${pending} itens pendentes são cancelados`}, mas o valor continua no plano e as parcelas não mudam. Use quando o tratamento termina sem fazer tudo.`}
      action="Encerrar tratamento"
      disabled={reason.trim() === '' || reason.length > REASON_MAX}
      run={run}
      onClose={onClose}
    >
      <TextAreaField label="Motivo do encerramento" rows={2} max={REASON_MAX} value={reason} onChange={setReason} />
    </ActionDialog>
  );
}

type Dialog = { kind: 'execute'; item: TreatmentPlanItem } | { kind: 'undo'; item: TreatmentPlanItem; execution: PlanItemExecution } | { kind: 'close' };

/**
 * The treatment of an approved plan (RN-PLA-014, 027, 030; prototype
 * PlanoTratamento, aba Tratamento): each item with its units done, "Marcar
 * realizado" and "Desfazer", and "Encerrar tratamento" with a reason. It does
 * not depend on the money.
 */
export function PlanTreatment({ plan, today }: { plan: TreatmentPlan; today: string }) {
  const [dialog, setDialog] = useState<Dialog | null>(null);

  return (
    <>
      <ul aria-label="Itens do tratamento" className="m-0 list-none p-0">
        {plan.items.map((item) => {
          const situation = itemSituation(item);
          const where = placeText(item);
          const executions = item.executions;

          return (
            <li key={item.id} aria-label={item.description} className="flex flex-col gap-2 border-b border-[#EEF2F5] px-5 py-3.5 last:border-b-0">
              <div className="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
                <span className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
                  <span className={`text-sm font-semibold ${item.status === 'cancelled' && item.done_units === 0 ? 'text-text-muted line-through' : ''}`}>{item.description}</span>
                  <span className="text-[13px] text-text-muted">
                    Dente / região: {where ?? '—'}
                    {item.quantity > 1 ? ` · ${item.quantity} unidades` : ''}
                  </span>
                </span>
                <Tag tone={situation.tone}>{situation.label}</Tag>
                {plan.may_execute && item.status === 'pending' ? (
                  <Button className={small} onClick={() => setDialog({ kind: 'execute', item })}>
                    Marcar realizado
                  </Button>
                ) : null}
              </div>
              {executions.length > 0 ? (
                <ul aria-label={`Realizações de ${item.description}`} className="m-0 flex list-none flex-col gap-1.5 p-0 pl-1">
                  {executions.map((execution) => (
                    <li key={execution.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]">
                      <span className={execution.undone ? 'text-text-muted line-through' : ''}>
                        Realizado em {shortDate(execution.performed_on)}
                        {execution.professional_name ? ` · ${execution.professional_name}` : ''}
                      </span>
                      {execution.undone ? (
                        <span className="text-[12.5px] text-text-muted">Desfeito{execution.undone_by_name ? ` por ${execution.undone_by_name}` : ''}</span>
                      ) : plan.may_execute ? (
                        <Button variant="secondary" className={small} aria-label={`Desfazer a realização de ${shortDate(execution.performed_on)} de ${item.description}`} onClick={() => setDialog({ kind: 'undo', item, execution })}>
                          Desfazer
                        </Button>
                      ) : null}
                    </li>
                  ))}
                </ul>
              ) : null}
            </li>
          );
        })}
      </ul>
      <div className="flex flex-wrap items-center gap-3 border-t border-[#EEF2F5] px-5 py-3.5">
        <span className="flex-[1_1_320px] text-[12.5px] text-text-muted">Realizado guarda a data e o profissional. Com todos os itens realizados, o plano fica clinicamente concluído. Não depende do financeiro.</span>
        {plan.may_close ? (
          <Button variant="secondary" onClick={() => setDialog({ kind: 'close' })}>
            Encerrar tratamento
          </Button>
        ) : null}
      </div>

      {dialog === null ? null : dialog.kind === 'execute' ? (
        <ExecutionDialog plan={plan} item={dialog.item} today={today} onClose={() => setDialog(null)} />
      ) : dialog.kind === 'undo' ? (
        <UndoDialog plan={plan} item={dialog.item} execution={dialog.execution} onClose={() => setDialog(null)} />
      ) : (
        <ClosureDialog plan={plan} onClose={() => setDialog(null)} />
      )}
    </>
  );
}
