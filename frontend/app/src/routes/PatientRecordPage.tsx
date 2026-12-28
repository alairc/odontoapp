import type { Patient } from '@odontoapp/api-client';
import { Card, ErrorBox, Notice, Tag } from '@odontoapp/ui';
import { Link, useNavigate, useParams, useSearch } from '@tanstack/react-router';
import { useState, type ReactNode } from 'react';
import { clinicNow, useNow } from '../agenda';
import { CLINICAL_VIEW, CLINICAL_WRITE } from '../clinical';
import { initials, useCurrentUser } from '../currentUser';
import { birthLine, formatCep, formatInstant, formatPhone, GENDER_LABELS, MARITAL_LABELS, maskCpf, useMyPermissions, useProfessionals } from '../patients';
import { usePatient } from './PatientFormPage';
import { errorText, RemovePatientDialog } from './PatientsPage';
import { Icon } from './brand';
import { ClinicalNotesTab } from './ClinicalNotesTab';
import { AnamnesisTab } from './AnamnesisTab';
import { ExamsTab } from './ExamsTab';
import { CertificatesTab } from './CertificatesTab';
import { CLINICAL_DOCUMENTS } from '../documents';
import { useAnamnesis } from '../anamnesis';
import { PLANS_CHANGE_RESPONSIBLE, PLANS_CREATE, PLANS_VIEW } from '../plans';
import { PlansTab } from './PlansTab';

/** Search of the record: ?aba=planos opens the plans tab (the way back from a plan). */
export type PatientRecordSearch = { aba?: 'planos' };
type TabKey = 'evo' | 'ana' | 'exa' | 'doc' | 'pla' | 'dad';

function Fact({ term, children }: { term: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <dt className="text-xs text-text-muted">{term}</dt>
      <dd className="m-0 text-sm font-medium">{children}</dd>
    </div>
  );
}

function Group({ id, title, children }: { id: string; title: string; children: ReactNode }) {
  return (
    <section aria-labelledby={id} className="flex flex-col gap-3 rounded-[14px] border border-[#E3EAEE] px-4 py-3.5">
      <h3 id={id} className="m-0 text-[15px] font-semibold">
        {title}
      </h3>
      <dl className="m-0 flex flex-col gap-3">{children}</dl>
    </section>
  );
}

const NONE = 'Não informado';
const or = (value: string | null | undefined) => (value === null || value === undefined || value === '' ? NONE : value);

function addressText(patient: Patient): { street: string; city: string } {
  const { address } = patient;
  const street = [[address.street, address.number, address.complement].filter(Boolean).join(', '), address.district].filter(Boolean).join(' · ');
  const city = [[address.city, address.state].filter(Boolean).join('/'), formatCep(address.cep)].filter(Boolean).join(' · ');

  return { street: street || NONE, city: city || NONE };
}

/**
 * The record of a patient (RN-PAC-023): the basic data and, for whoever has
 * clinical.view, the tabs Evoluções, Anamnese, Exames and Receitas e
 * atestados, and the anamnesis alerts on top (prototype FichaPaciente,
 * RN-PRO-011); for whoever has plans.view, the tab Planos (TP-6a), even
 * without clinical.view.
 */
export function PatientRecordPage() {
  const { patientId } = useParams({ strict: false }) as { patientId: string };
  const navigate = useNavigate();
  const patient = usePatient(patientId);
  const professionals = useProfessionals();
  const permissions = useMyPermissions();
  const me = useCurrentUser();
  const now = useNow();
  const [removing, setRemoving] = useState(false);
  const search = useSearch({ strict: false }) as PatientRecordSearch;
  const [chosenTab, setTab] = useState<TabKey | null>(search.aba === 'planos' ? 'pla' : null);
  const keys = permissions.data ?? [];
  const anamnesis = useAnamnesis(patientId, keys.includes(CLINICAL_VIEW) && patient.data !== undefined && patient.data.removed_at === null);

  if (patient.isPending) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando…
      </p>
    );
  }

  if (patient.isError) {
    return (
      <>
        <Link to="/pacientes" className="self-start text-[13.5px] font-medium no-underline">
          ‹ Pacientes
        </Link>
        <ErrorBox title={errorText(patient.error)} />
      </>
    );
  }

  const record = patient.data;
  const removed = record.removed_at !== null;
  const dentist =
    record.reference_dentist_id === null
      ? 'Sem dentista de referência'
      : (professionals.data?.find((professional) => professional.user_id === record.reference_dentist_id)?.name ?? 'Profissional que não atende mais');
  const cpf = record.cpf === null ? null : maskCpf(record.cpf);
  const summary = [birthLine(record.age, record.birth_date), cpf === null ? null : `CPF ${cpf}`, `Dentista de referência: ${dentist}`].filter(Boolean).join(' · ');
  const address = addressText(record);
  const timeZone = me.data?.timeZone ?? 'America/Sao_Paulo';
  const clinical = keys.includes(CLINICAL_VIEW);
  const plans = keys.includes(PLANS_VIEW);
  const tabs = (
    [
      ['evo', 'Evoluções', clinical],
      ['ana', 'Anamnese', clinical],
      ['exa', 'Exames', clinical],
      ['doc', 'Receitas e atestados', clinical],
      ['pla', 'Planos', plans],
      ['dad', 'Dados', true],
    ] as const
  ).filter(([, , shown]) => shown);
  const tab: TabKey = tabs.find(([key]) => key === chosenTab)?.[0] ?? tabs[0]?.[0] ?? 'dad';
  const alerts = clinical ? (anamnesis.data?.current?.alerts ?? []) : [];
  const reviewPending = clinical && anamnesis.data?.current?.needs_review === true;
  const dataCard = (
      <Card aria-labelledby="pf-dados" className="flex flex-col gap-4 px-5 py-[18px]">
          <h2 id="pf-dados" className="m-0 text-lg font-semibold">
            Dados
          </h2>
          <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-3.5">
            <Group id="pf-contato" title="Contato">
              <Fact term="Celular">{record.mobile === null ? NONE : formatPhone(record.mobile)}</Fact>
              <Fact term="Telefone">{record.phone === null ? NONE : formatPhone(record.phone)}</Fact>
              <Fact term="E-mail">{or(record.email)}</Fact>
            </Group>
            <Group id="pf-documentos" title="Documentos">
              <Fact term="CPF">{or(cpf)}</Fact>
              <Fact term="RG">{or(record.rg)}</Fact>
            </Group>
            <Group id="pf-pessoais" title="Dados pessoais">
              <Fact term="Gênero">{record.gender === null ? NONE : GENDER_LABELS[record.gender]}</Fact>
              <Fact term="Estado civil">{record.marital_status === null ? NONE : MARITAL_LABELS[record.marital_status]}</Fact>
            </Group>
            <Group id="pf-endereco" title="Endereço">
              <Fact term="Endereço">{address.street}</Fact>
              <Fact term="Cidade">{address.city}</Fact>
            </Group>
            <Group id="pf-atendimento" title="Atendimento">
              <Fact term="Dentista de referência">{dentist}</Fact>
              <Fact term="Profissão">{or(record.profession)}</Fact>
              <Fact term="Indicação">{or(record.referral)}</Fact>
            </Group>
            {record.guardian === null ? null : (
              <Group id="pf-responsavel" title="Responsável legal">
                <Fact term="Nome">{or(record.guardian.name)}</Fact>
                <Fact term="CPF">{or(record.guardian.cpf === null ? null : maskCpf(record.guardian.cpf))}</Fact>
                <Fact term="Parentesco">{or(record.guardian.relationship)}</Fact>
              </Group>
            )}
          </div>
          <span className="text-xs text-text-muted">
            Cadastrado em {formatInstant(record.registered_at)} · última alteração em {formatInstant(record.updated_at)}
          </span>
        </Card>
  );
  const button = 'inline-flex h-11 items-center gap-1.5 rounded-control px-4 text-sm no-underline wide:h-[38px]';

  return (
    <>
      <Link to="/pacientes" className="self-start text-[13.5px] font-medium no-underline">
        ‹ Pacientes
      </Link>

      {removed ? <Notice tone="neutral">Paciente excluído em {formatInstant(record.removed_at)}. A ficha fica só para consulta.</Notice> : null}

      <Card aria-label="Paciente" className="flex flex-wrap items-start gap-x-[22px] gap-y-[18px] px-6 py-[22px]">
        <div aria-hidden="true" className="bg-gradient-dark flex size-[72px] shrink-0 items-center justify-center rounded-[20px] text-2xl font-bold text-surface shadow-[0_8px_20px_rgba(5,48,56,.25)]">
          {initials(record.name)}
        </div>
        <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-2">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">{record.name}</h1>
          <span className="text-sm leading-normal text-text-muted">{summary}</span>
          {alerts.length > 0 || record.guardian_missing || reviewPending ? (
            <ul aria-label="Alertas" className="m-0 flex list-none flex-wrap gap-2 p-0">
              {alerts.map((alert) => (
                <li key={alert}>
                  <Tag tone="danger">{alert}</Tag>
                </li>
              ))}
              {reviewPending ? (
                <li>
                  <Tag tone="warning">Anamnese não revisada</Tag>
                </li>
              ) : null}
              {record.guardian_missing ? (
                <li>
                  <Tag tone="warning">Responsável legal não informado</Tag>
                </li>
              ) : null}
            </ul>
          ) : null}
        </div>
        {removed ? null : (
          <div className="flex flex-wrap gap-2">
            {keys.includes('patients.manage') ? (
              <Link to="/pacientes/$patientId/editar" params={{ patientId: record.patient_id }} className={`${button} bg-primary font-semibold text-surface hover:bg-primary-strong hover:text-surface`}>
                <Icon path="M4 20h4L19 9l-4-4L4 16zM13 7l4 4" size={16} />
                Editar dados
              </Link>
            ) : null}
            {keys.includes('patients.delete') ? (
              <button type="button" onClick={() => setRemoving(true)} className={`${button} border border-[#E9B9B4] bg-surface font-medium text-danger hover:bg-danger-soft`}>
                Excluir paciente
              </button>
            ) : null}
          </div>
        )}
      </Card>

      {clinical || plans ? (
        <Card className="overflow-hidden">
          <div role="tablist" aria-label="Seções da ficha" className="flex gap-1 overflow-x-auto border-b border-[#EEF2F5] px-3 pt-2">
            {tabs.map(([key, label]) => (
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
          {tab === 'evo' ? (
            <ClinicalNotesTab patientId={record.patient_id} canRecord={!removed && keys.includes(CLINICAL_WRITE) && me.data?.user.kind === 'professional'} clock={{ timeZone, now }} today={clinicNow(timeZone, now).date} />
          ) : tab === 'ana' ? (
            removed ? (
              <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Paciente excluído: a anamnese não fica disponível.</p>
            ) : (
              <AnamnesisTab patient={record} canWrite={keys.includes(CLINICAL_WRITE)} timeZone={timeZone} />
            )
          ) : tab === 'exa' ? (
            removed ? (
              <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Paciente excluído: os exames não ficam disponíveis.</p>
            ) : (
              <ExamsTab
                patient={record}
                canWrite={keys.includes(CLINICAL_WRITE)}
                timeZone={timeZone}
                today={clinicNow(timeZone, now).date}
                defaultRequester={me.data?.user.kind === 'professional' ? me.data.user.id : ''}
              />
            )
          ) : tab === 'doc' ? (
            removed ? (
              <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Paciente excluído: as receitas e os atestados não ficam disponíveis.</p>
            ) : (
              <CertificatesTab
                patientId={record.patient_id}
                canDraft={keys.includes(CLINICAL_DOCUMENTS)}
                timeZone={timeZone}
                today={clinicNow(timeZone, now).date}
                defaultProfessional={me.data?.user.kind === 'professional' ? me.data.user.id : ''}
              />
            )
          ) : tab === 'pla' ? (
            removed ? (
              <p className="m-0 px-5 py-[18px] text-sm text-text-muted">Paciente excluído: os planos não ficam disponíveis.</p>
            ) : (
              <PlansTab
                patient={record}
                canCreate={keys.includes(PLANS_CREATE) && (me.data?.user.kind === 'professional' || keys.includes(PLANS_CHANGE_RESPONSIBLE))}
                canChooseResponsible={keys.includes(PLANS_CHANGE_RESPONSIBLE)}
                me={{ id: me.data?.user.id ?? '', professional: me.data?.user.kind === 'professional' }}
              />
            )
          ) : (
            dataCard
          )}
        </Card>
      ) : (
        dataCard
      )}

      {removing ? <RemovePatientDialog patient={record} onClose={() => setRemoving(false)} onRemoved={() => void navigate({ to: '/pacientes' })} /> : null}
    </>
  );
}
