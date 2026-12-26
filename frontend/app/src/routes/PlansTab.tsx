import { isApiError, type Patient, type TreatmentPlan } from '@odontoapp/api-client';
import { Button, ErrorBox, Modal, Tag, type Tone } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from '@tanstack/react-router';
import { useState } from 'react';
import { shortDate } from '../agenda';
import { useApi } from '../api';
import { brl, usePriceTables } from '../catalog';
import { fieldErrors } from '../forms';
import { useProfessionals } from '../patients';
import { patientPlansKey, usePatientPlans } from '../plans';
import { errorText } from './PatientsPage';
import { SelectField } from './userParts';

/** The situation of a plan in the list (RN-PLA-020, 024, 026): a draft past its validity is "Vencido". */
export function planTag(plan: TreatmentPlan): { label: string; tone: Tone } {
  if (plan.status === 'refused') return { label: 'Recusado', tone: 'neutral' };
  if (plan.expired) return { label: 'Vencido', tone: 'warning' };

  return { label: 'Orçamento', tone: 'neutral' };
}

/**
 * Creates a quote (RN-PLA-002, 003): the responsible is the user when a
 * professional, and only whoever has plans.change_responsible picks another;
 * the table suggested is the patient's (RN-PAC-008), else the Particular.
 */
function NewPlanDialog({ patient, me, canChooseResponsible, onClose }: { patient: Patient; me: { id: string; professional: boolean }; canChooseResponsible: boolean; onClose: () => void }) {
  const api = useApi();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const professionals = useProfessionals();
  const tables = usePriceTables();
  const active = (tables.data ?? []).filter((table) => table.active);
  const suggested = active.find((table) => table.id === patient.price_table_id) ?? active.find((table) => table.particular);
  const [responsibleId, setResponsibleId] = useState(me.professional ? me.id : '');
  const [tableId, setTableId] = useState<string | null>(null);
  const chosenTable = tableId ?? suggested?.id ?? '';
  const create = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/patients/{patient}/treatment-plans', {
        params: { path: { patient: patient.patient_id } },
        body: { responsible_id: canChooseResponsible && responsibleId !== '' ? responsibleId : null, price_table_id: chosenTable === '' ? null : chosenTable },
      });
      if (data === undefined) throw new Error('Resposta vazia do plano.');

      return data.data;
    },
    onSuccess: async (plan) => {
      await queryClient.invalidateQueries({ queryKey: patientPlansKey(patient.patient_id) });
      await navigate({ to: '/pacientes/$patientId/planos/$planId', params: { patientId: patient.patient_id, planId: plan.id } });
    },
  });
  const errors = fieldErrors(create.error);
  const general = create.isError && !(isApiError(create.error) && create.error.violations.length > 0) ? errorText(create.error) : null;

  return (
    <Modal
      title="Novo orçamento"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={create.isPending} onClick={() => create.mutate()}>
            Criar orçamento
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3.5">
        {canChooseResponsible ? (
          <SelectField label="Responsável" value={responsibleId} onChange={setResponsibleId} error={errors['responsible_id']}>
            <option value="">Escolha o profissional</option>
            {(professionals.data ?? []).map((professional) => (
              <option key={professional.user_id} value={professional.user_id}>
                {professional.name}
              </option>
            ))}
          </SelectField>
        ) : (
          <p className="m-0 text-sm">Você fica como responsável pelo plano.</p>
        )}
        <SelectField label="Tabela de preço" value={chosenTable} onChange={setTableId} error={errors['price_table_id']} hint="A sugestão é a tabela do paciente. Dá para trocar enquanto for orçamento.">
          {active.map((table) => (
            <option key={table.id} value={table.id}>
              {table.name}
            </option>
          ))}
        </SelectField>
        {general === null ? null : <ErrorBox title={general} />}
      </div>
    </Modal>
  );
}

function PlanCard({ plan, patientId }: { plan: TreatmentPlan; patientId: string }) {
  const tag = planTag(plan);
  const headingId = `plano-${plan.id}`;
  const meta = [`Criado em ${shortDate(plan.created_at.slice(0, 10))}`, plan.responsible_name ?? 'Profissional que não atende mais', plan.price_table?.name].filter(Boolean).join(' · ');

  return (
    <li aria-labelledby={headingId} className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[#EEF2F5] px-5 py-4 last:border-b-0">
      <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
        <span className="flex flex-wrap items-center gap-2">
          <h3 id={headingId} className="m-0 text-base font-semibold">
            Orçamento #{plan.number}
          </h3>
          <Tag tone={tag.tone}>{tag.label}</Tag>
        </span>
        <span className="text-[13px] text-text-muted">{meta}</span>
        <span className="text-[13px] text-text-muted">{plan.status === 'refused' ? 'Recusado pelo paciente · sem parcelas' : 'Orçamento · sem parcelas'}</span>
      </div>
      <div className="flex flex-col items-end gap-0.5">
        <span className="text-xs text-text-muted">Valor</span>
        <span className="text-base font-semibold">{brl(plan.total_cents)}</span>
      </div>
      <Link
        to="/pacientes/$patientId/planos/$planId"
        params={{ patientId, planId: plan.id }}
        aria-label={`Abrir o orçamento #${plan.number}`}
        className="inline-flex h-9 items-center rounded-control border border-border bg-surface px-3.5 text-sm font-medium text-text no-underline hover:bg-background"
      >
        Abrir
      </Link>
    </li>
  );
}

/**
 * The plans tab of the record (prototype FichaPaciente, aba Planos; TP-6a):
 * the quotes of the patient with value and situation, and "+ Novo plano" for
 * whoever may create one. Approval, installments and payments come with the
 * TP-6b.
 */
export function PlansTab({ patient, canCreate, canChooseResponsible, me }: { patient: Patient; canCreate: boolean; canChooseResponsible: boolean; me: { id: string; professional: boolean } }) {
  const plans = usePatientPlans(patient.patient_id);
  const [creating, setCreating] = useState(false);

  return (
    <section aria-label="Planos" className="flex flex-col">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-3.5">
        <span className="text-[13px] text-text-muted">Enquanto é orçamento, itens e valores mudam à vontade e não há parcelas.</span>
        {canCreate ? <Button onClick={() => setCreating(true)}>+ Novo plano</Button> : null}
      </div>
      {plans.isPending ? (
        <p role="status" className="m-0 px-5 py-[18px] text-sm text-text-muted">
          Carregando…
        </p>
      ) : plans.isError ? (
        <div className="px-5 py-[18px]">
          <ErrorBox title={errorText(plans.error)} />
        </div>
      ) : plans.data.length === 0 ? (
        <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Nenhum plano ainda.</p>
      ) : (
        <ul aria-label="Planos do paciente" className="m-0 list-none p-0">
          {plans.data.map((plan) => (
            <PlanCard key={plan.id} plan={plan} patientId={patient.patient_id} />
          ))}
        </ul>
      )}
      {creating ? <NewPlanDialog patient={patient} me={me} canChooseResponsible={canChooseResponsible} onClose={() => setCreating(false)} /> : null}
    </section>
  );
}
