import { isApiError, type Gender, type MaritalStatus, type Patient, type PatientInput, type PriceTable } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, SaveBar } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from '@tanstack/react-router';
import { useState, type ReactNode } from 'react';
import { useApi } from '../api';
import { UF_CODES } from '../brazil';
import { fieldErrors, NETWORK_ERROR } from '../forms';
import {
  ageOn,
  ageText,
  formatCep,
  formatCpf,
  formatDate,
  formatInstant,
  formatPhone,
  GENDER_LABELS,
  MARITAL_LABELS,
  parseDate,
  patientKey,
  PATIENTS_KEY,
  RELATIONSHIPS,
  useProfessionals,
} from '../patients';
import { usePriceTables } from '../catalog';
import { errorText } from './PatientsPage';
import { ReadingColumn } from './pages';
import { SelectField } from './userParts';

/** Everything of the form as text fields hold it. */
interface Draft {
  name: string;
  cpf: string;
  rg: string;
  birth_date: string;
  gender: string;
  marital_status: string;
  mobile: string;
  phone: string;
  email: string;
  cep: string;
  street: string;
  number: string;
  complement: string;
  district: string;
  city: string;
  state: string;
  reference_dentist_id: string;
  profession: string;
  referral: string;
  guardian_name: string;
  guardian_cpf: string;
  guardian_relationship: string;
  coverage: 'particular' | 'insurance';
  price_table_id: string;
  insurance_card: string;
}

const EMPTY: Draft = {
  name: '',
  cpf: '',
  rg: '',
  birth_date: '',
  gender: '',
  marital_status: '',
  mobile: '',
  phone: '',
  email: '',
  cep: '',
  street: '',
  number: '',
  complement: '',
  district: '',
  city: '',
  state: '',
  reference_dentist_id: '',
  profession: '',
  referral: '',
  guardian_name: '',
  guardian_cpf: '',
  guardian_relationship: '',
  coverage: 'particular',
  price_table_id: '',
  insurance_card: '',
};

export function draftOf(patient: Patient): Draft {
  const text = (value: string | null) => value ?? '';

  return {
    name: patient.name,
    cpf: formatCpf(patient.cpf),
    rg: text(patient.rg),
    birth_date: formatDate(patient.birth_date),
    gender: text(patient.gender),
    marital_status: text(patient.marital_status),
    mobile: formatPhone(patient.mobile),
    phone: formatPhone(patient.phone),
    email: text(patient.email),
    cep: formatCep(patient.address.cep),
    street: text(patient.address.street),
    number: text(patient.address.number),
    complement: text(patient.address.complement),
    district: text(patient.address.district),
    city: text(patient.address.city),
    state: text(patient.address.state),
    reference_dentist_id: text(patient.reference_dentist_id),
    profession: text(patient.profession),
    referral: text(patient.referral),
    guardian_name: text(patient.guardian?.name ?? null),
    guardian_cpf: formatCpf(patient.guardian?.cpf ?? null),
    guardian_relationship: text(patient.guardian?.relationship ?? null),
    coverage: patient.price_table_id === null ? 'particular' : 'insurance',
    price_table_id: text(patient.price_table_id),
    insurance_card: text(patient.insurance_card),
  };
}

/** What the API receives: empty fields go as null; the server keeps only the digits (RN-PAC-004, RN-PAC-005). */
export function inputOf(draft: Draft): PatientInput {
  const value = (text: string) => (text.trim() === '' ? null : text.trim());

  return {
    name: draft.name.trim(),
    cpf: value(draft.cpf),
    rg: value(draft.rg),
    birth_date: parseDate(draft.birth_date),
    gender: value(draft.gender) as Gender | null,
    marital_status: value(draft.marital_status) as MaritalStatus | null,
    mobile: value(draft.mobile),
    phone: value(draft.phone),
    email: value(draft.email),
    address: {
      cep: value(draft.cep),
      street: value(draft.street),
      number: value(draft.number),
      complement: value(draft.complement),
      district: value(draft.district),
      city: value(draft.city),
      state: value(draft.state),
    },
    reference_dentist_id: value(draft.reference_dentist_id),
    profession: value(draft.profession),
    referral: value(draft.referral),
    guardian: { name: value(draft.guardian_name), cpf: value(draft.guardian_cpf), relationship: value(draft.guardian_relationship) },
    // Particular is no table and no card (RN-PAC-008, T-265).
    price_table_id: draft.coverage === 'insurance' ? value(draft.price_table_id) : null,
    insurance_card: draft.coverage === 'insurance' ? value(draft.insurance_card) : null,
  };
}

/** The age beside the birth date while typing (RN-PAC-006): calculated, never typed. */
function ageHint(typed: string, today: Date): { text: string; tone: 'ok' | 'bad' | 'none'; age: number | null } {
  const iso = parseDate(typed);
  if (iso === null) return { text: 'Idade: preencha a data', tone: 'none', age: null };
  const age = /^\d{2}\/\d{2}\/\d{4}$/.test(typed.trim()) ? ageOn(iso, today) : null;
  if (age === null) return { text: 'Use o formato dd/mm/aaaa', tone: 'none', age: null };
  if (age < 0) return { text: 'A data não pode ser futura', tone: 'bad', age: null };

  return { text: `${ageText(age)} (calculada)`, tone: 'ok', age };
}

function Section({ id, title, lead, children }: { id: string; title: string; lead: string; children: ReactNode }) {
  return (
    <Card aria-labelledby={id} className="flex flex-col gap-4 px-[22px] py-5">
      <div className="flex flex-col gap-0.5">
        <h2 id={id} className="m-0 text-lg font-semibold tracking-[-0.01em]">
          {title}
        </h2>
        <span className="text-[13px] text-text-muted">{lead}</span>
      </div>
      {children}
    </Card>
  );
}

/**
 * Particular or an insurance price table, with the card number (RN-PAC-008):
 * only active insurance tables are offered; one inactivated after it was
 * chosen stays on the patient and shows marked.
 */
function Coverage({ draft, saved, tables, errors, onChange }: { draft: Draft; saved: string; tables: PriceTable[]; errors: Record<string, string>; onChange: (change: Partial<Draft>) => void }) {
  const offered = tables.filter((table) => !table.particular && (table.active || table.id === saved));
  const firstActive = offered.find((table) => table.active);
  const current = tables.find((table) => table.id === draft.price_table_id);
  const options = [
    { key: 'particular' as const, title: 'Particular', lead: 'Usa a tabela de preço particular', disabled: false },
    { key: 'insurance' as const, title: 'Convênio', lead: firstActive || draft.coverage === 'insurance' ? 'Escolha a tabela do convênio' : 'Nenhuma tabela de convênio ativa', disabled: !firstActive && draft.coverage !== 'insurance' },
  ];

  return (
    <div className="flex flex-col gap-3.5">
      <div role="radiogroup" aria-label="Tipo de atendimento" className="grid grid-cols-1 gap-3 wide:grid-cols-2">
        {options.map((option) => {
          const checked = draft.coverage === option.key;

          return (
            <button
              key={option.key}
              type="button"
              role="radio"
              aria-checked={checked}
              disabled={option.disabled}
              onClick={() =>
                onChange(option.key === 'particular' ? { coverage: 'particular', price_table_id: '', insurance_card: '' } : { coverage: 'insurance', price_table_id: draft.price_table_id || (firstActive?.id ?? '') })
              }
              className={`flex items-center gap-3 rounded-[14px] px-4 py-3 text-left disabled:cursor-not-allowed disabled:opacity-60 ${checked ? 'border-2 border-primary bg-[#F2F8F9]' : 'border border-[#D9E1E6] bg-surface'}`}
            >
              <span aria-hidden="true" className={`flex size-[18px] shrink-0 items-center justify-center rounded-full border-2 ${checked ? 'border-primary' : 'border-[#7D8FA0]'}`}>
                {checked ? <i className="size-2 rounded-full bg-primary" /> : null}
              </span>
              <span className="flex flex-col gap-0.5">
                <b className="text-sm text-text">{option.title}</b>
                <span className="text-[12.5px] text-text-muted">{option.lead}</span>
              </span>
            </button>
          );
        })}
      </div>
      {draft.coverage === 'insurance' ? (
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-2">
          <SelectField label="Convênio" value={draft.price_table_id} error={errors.price_table_id} onChange={(price_table_id) => onChange({ price_table_id })}>
            {current === undefined && draft.price_table_id !== '' && tables.length > 0 ? <option value={draft.price_table_id}>Tabela que não existe mais</option> : null}
            {offered.map((table) => (
              <option key={table.id} value={table.id}>
                {table.active ? table.name : `${table.name} (inativa)`}
              </option>
            ))}
          </SelectField>
          <Field label="Nº da carteirinha" value={draft.insurance_card} maxLength={30} error={errors.insurance_card} onChange={(event) => onChange({ insurance_card: event.target.value })} />
          <span className="text-[12.5px] text-text-muted wide:col-span-2">As opções são as tabelas de convênio de Procedimentos e preços.</span>
        </div>
      ) : null}
    </div>
  );
}

const TONES = { ok: 'bg-primary-soft text-primary-strong', bad: 'bg-danger-soft text-danger-strong', none: 'bg-neutral-soft text-text-muted' } as const;

/** The form of the patient (PRD-002 §2.1): only the name is required (RN-PAC-002). */
function PatientForm({ patient, today }: { patient: Patient | null; today: Date }) {
  const api = useApi();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const professionals = useProfessionals();
  const tables = usePriceTables();
  const saved = patient === null ? EMPTY : draftOf(patient);
  const [draft, setDraft] = useState<Draft>(saved);
  const set = (change: Partial<Draft>) => setDraft({ ...draft, ...change });
  // The kind of coverage follows the table: it is not a change of its own.
  const changes = (Object.keys(draft) as (keyof Draft)[]).filter((key) => key !== 'coverage' && draft[key] !== saved[key]).length;
  const hint = ageHint(draft.birth_date, today);
  const minor = hint.age !== null && hint.age < 18;

  const save = useMutation({
    mutationFn: async (): Promise<string> => {
      const body = inputOf(draft);

      if (patient === null) {
        const { data } = await api.POST('/patients', { body });

        if (data === undefined) {
          throw new Error('Resposta vazia de /patients.');
        }

        return data.data.patient_id;
      }

      await api.PUT('/patients/{patient}', { params: { path: { patient: patient.patient_id } }, body: { ...body, version: patient.version } });

      return patient.patient_id;
    },
    onSuccess: async (patientId) => {
      await queryClient.invalidateQueries({ queryKey: PATIENTS_KEY });
      await navigate({ to: '/pacientes/$patientId', params: { patientId } });
    },
  });

  const errors = fieldErrors(save.error);
  const violations = isApiError(save.error) ? save.error.violations.map((violation) => violation.message) : [];
  const failure = !save.isError
    ? null
    : !isApiError(save.error)
      ? NETWORK_ERROR
      : violations.length > 0
        ? violations.length === 1
          ? 'Não foi possível salvar. Corrija 1 campo:'
          : `Não foi possível salvar. Corrija ${violations.length} campos:`
        : errorText(save.error);
  const back = patient === null ? { to: '/pacientes' as const, label: 'Pacientes' } : { to: '/pacientes/$patientId' as const, label: `Ficha de ${patient.name}` };
  const dentists = professionals.data ?? [];
  const unknownDentist = draft.reference_dentist_id !== '' && professionals.isSuccess && !dentists.some((dentist) => dentist.user_id === draft.reference_dentist_id);

  return (
    <ReadingColumn>
      <Link
        to={back.to}
        params={patient === null ? undefined : { patientId: patient.patient_id }}
        className="inline-flex items-center gap-1 self-start text-[13.5px] font-medium no-underline"
      >
        ‹ {back.label}
      </Link>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">{patient === null ? 'Novo paciente' : 'Editar paciente'}</h1>
        <span className="text-sm text-text-muted">Só o nome é obrigatório. O resto pode ser completado depois.</span>
      </div>

      {failure ? <ErrorBox title={failure} messages={violations} /> : null}

      <Section id="pc-ident" title="Identificação" lead="Nome, documentos e data de nascimento">
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-4">
          <Field
            className="wide:col-span-4"
            label="Nome completo"
            required
            value={draft.name}
            maxLength={150}
            hint="De 5 a 150 caracteres."
            error={errors.name}
            onChange={(event) => set({ name: event.target.value })}
          />
          <Field className="wide:col-span-2" label="CPF" inputMode="numeric" value={draft.cpf} error={errors.cpf} onChange={(event) => set({ cpf: event.target.value })} />
          <Field className="wide:col-span-2" label="RG" value={draft.rg} maxLength={20} error={errors.rg} onChange={(event) => set({ rg: event.target.value })} />
          <Field
            className="wide:col-span-2"
            label="Data de nascimento"
            inputMode="numeric"
            placeholder="dd/mm/aaaa"
            value={draft.birth_date}
            error={errors.birth_date}
            hint={
              <span aria-live="polite" className={`inline-flex h-7 items-center rounded-tag px-3 text-[13px] font-semibold ${TONES[hint.tone]}`}>
                {hint.text}
              </span>
            }
            onChange={(event) => set({ birth_date: event.target.value })}
          />
          <SelectField label="Gênero" value={draft.gender} error={errors.gender} onChange={(gender) => set({ gender })}>
            <option value="">Selecione</option>
            {(Object.keys(GENDER_LABELS) as Gender[]).map((gender) => (
              <option key={gender} value={gender}>
                {GENDER_LABELS[gender]}
              </option>
            ))}
          </SelectField>
          <SelectField label="Estado civil" value={draft.marital_status} error={errors.marital_status} onChange={(marital_status) => set({ marital_status })}>
            <option value="">Selecione</option>
            {(Object.keys(MARITAL_LABELS) as MaritalStatus[]).map((status) => (
              <option key={status} value={status}>
                {MARITAL_LABELS[status]}
              </option>
            ))}
          </SelectField>
        </div>
        {minor ? (
          <fieldset className="m-0 flex flex-col gap-3 rounded-[14px] border border-[#BFDDE2] bg-[#F2F8F9] p-4">
            <legend className="sr-only">Responsável legal</legend>
            <div className="flex flex-col gap-0.5">
              <span className="text-[15px] font-semibold text-primary-strong">Responsável legal</span>
              <span className="text-[13px] leading-normal text-text-muted">Paciente menor de 18 anos. Recomendado, mas não impede salvar. Sem responsável, a ficha mostra um aviso.</span>
            </div>
            <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-3">
              <Field label="Nome do responsável" value={draft.guardian_name} error={errors['guardian.name']} onChange={(event) => set({ guardian_name: event.target.value })} />
              <Field label="CPF do responsável" inputMode="numeric" value={draft.guardian_cpf} error={errors['guardian.cpf']} onChange={(event) => set({ guardian_cpf: event.target.value })} />
              <SelectField label="Parentesco" value={draft.guardian_relationship} error={errors['guardian.relationship']} onChange={(guardian_relationship) => set({ guardian_relationship })}>
                <option value="">Selecione</option>
                {RELATIONSHIPS.includes(draft.guardian_relationship as (typeof RELATIONSHIPS)[number]) || draft.guardian_relationship === '' ? null : (
                  <option value={draft.guardian_relationship}>{draft.guardian_relationship}</option>
                )}
                {RELATIONSHIPS.map((relationship) => (
                  <option key={relationship} value={relationship}>
                    {relationship}
                  </option>
                ))}
              </SelectField>
            </div>
          </fieldset>
        ) : null}
      </Section>

      <Section id="pc-contato" title="Contato" lead="Como a clínica fala com o paciente">
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-3">
          <Field label="Celular" type="tel" autoComplete="off" value={draft.mobile} hint="DDD e 9 dígitos, ex.: (11) 98765-4321." error={errors.mobile} onChange={(event) => set({ mobile: event.target.value })} />
          <Field label="Telefone" type="tel" autoComplete="off" value={draft.phone} error={errors.phone} onChange={(event) => set({ phone: event.target.value })} />
          <Field label="E-mail" type="email" autoComplete="off" value={draft.email} maxLength={150} error={errors.email} onChange={(event) => set({ email: event.target.value })} />
        </div>
      </Section>

      <Section id="pc-endereco" title="Endereço" lead="Opcional">
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-6">
          <Field className="wide:col-span-2" label="CEP" inputMode="numeric" value={draft.cep} error={errors['address.cep']} onChange={(event) => set({ cep: event.target.value })} />
          <Field className="wide:col-span-3" label="Endereço" value={draft.street} maxLength={200} error={errors['address.street']} onChange={(event) => set({ street: event.target.value })} />
          <Field label="Número" value={draft.number} maxLength={10} error={errors['address.number']} onChange={(event) => set({ number: event.target.value })} />
          <Field className="wide:col-span-2" label="Complemento" value={draft.complement} maxLength={100} error={errors['address.complement']} onChange={(event) => set({ complement: event.target.value })} />
          <Field className="wide:col-span-2" label="Bairro" value={draft.district} maxLength={50} error={errors['address.district']} onChange={(event) => set({ district: event.target.value })} />
          <Field label="Cidade" value={draft.city} maxLength={100} error={errors['address.city']} onChange={(event) => set({ city: event.target.value })} />
          <SelectField label="UF" value={draft.state} error={errors['address.state']} onChange={(state) => set({ state })}>
            <option value="">—</option>
            {UF_CODES.map((uf) => (
              <option key={uf} value={uf}>
                {uf}
              </option>
            ))}
          </SelectField>
        </div>
      </Section>

      <Section id="pc-atend" title="Atendimento" lead="Tabela de preço, dentista de referência e indicação">
        <Coverage draft={draft} saved={saved.price_table_id} tables={tables.data ?? []} errors={errors} onChange={set} />
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-3">
          <SelectField label="Dentista de referência" value={draft.reference_dentist_id} error={errors.reference_dentist_id} onChange={(reference_dentist_id) => set({ reference_dentist_id })}>
            <option value="">Sem dentista de referência</option>
            {unknownDentist ? <option value={draft.reference_dentist_id}>Profissional que não atende mais</option> : null}
            {dentists.map((dentist) => (
              <option key={dentist.user_id} value={dentist.user_id}>
                {dentist.name}
              </option>
            ))}
          </SelectField>
          <Field label="Profissão" value={draft.profession} maxLength={80} error={errors.profession} onChange={(event) => set({ profession: event.target.value })} />
          <Field label="Indicação" value={draft.referral} maxLength={200} error={errors.referral} onChange={(event) => set({ referral: event.target.value })} />
        </div>
      </Section>

      <SaveBar
        state={changes > 0 ? 'dirty' : 'idle'}
        message={
          patient === null
            ? 'Depois de salvar, a ficha do paciente abre.'
            : changes === 0
              ? `Nenhuma alteração. Última alteração em ${formatInstant(patient.updated_at)}.`
              : changes === 1
                ? '1 alteração não salva'
                : `${changes} alterações não salvas`
        }
      >
        <Link
          to={back.to}
          params={patient === null ? undefined : { patientId: patient.patient_id }}
          className="inline-flex h-11 items-center rounded-control border border-border-input bg-surface px-3.5 text-sm font-medium text-text no-underline hover:bg-background wide:h-[38px]"
        >
          Cancelar
        </Link>
        <Button disabled={patient !== null && changes === 0} busy={save.isPending} onClick={() => save.mutate()}>
          Salvar paciente
        </Button>
      </SaveBar>
    </ReadingColumn>
  );
}

export function NewPatientPage() {
  return <PatientForm patient={null} today={new Date()} />;
}

/** Loads one patient of the clinic; a removed or unknown patient shows why. */
export function usePatient(patientId: string) {
  const api = useApi();

  return useQuery({
    queryKey: patientKey(patientId),
    queryFn: async (): Promise<Patient> => {
      const { data } = await api.GET('/patients/{patient}', { params: { path: { patient: patientId } } });

      if (data === undefined) {
        throw new Error('Resposta vazia de /patients/{patient}.');
      }

      return data.data;
    },
  });
}

export function EditPatientPage() {
  const { patientId } = useParams({ strict: false }) as { patientId: string };
  const patient = usePatient(patientId);

  if (patient.isPending) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando…
      </p>
    );
  }

  if (patient.isError) {
    return <ErrorBox title={errorText(patient.error)} />;
  }

  if (patient.data.removed_at !== null) {
    return <ErrorBox title="Este paciente foi excluído e não pode ser editado." />;
  }

  return <PatientForm key={patient.data.version} patient={patient.data} today={new Date()} />;
}
