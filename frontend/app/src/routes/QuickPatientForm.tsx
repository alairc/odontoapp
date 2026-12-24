import { isApiError, type PatientSummary } from '@odontoapp/api-client';
import { Button, ErrorBox, Field } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { fieldErrors } from '../forms';
import { shortDate } from '../agenda';
import { parseDate, PATIENTS_KEY } from '../patients';
import type { ChosenPatient } from './AgendaEntryForm';
import { errorText } from './PatientsPage';

const blankToNull = (text: string) => (text.trim() === '' ? null : text.trim());

/**
 * Quick registration while booking (prototype CadastroRapido, T-194): the name
 * comes from the search and is the only required field (RN-PAC-002); mobile,
 * birth date and CPF are optional. A CPF already in the clinic (RN-PAC-003)
 * offers the patient who has it, found by the same search the picker uses.
 */
export function QuickPatientForm({ initialName, onCreated, onUse, onBack }: { initialName: string; onCreated: (patient: ChosenPatient) => void; onUse: (patient: ChosenPatient) => void; onBack: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [name, setName] = useState(initialName);
  const [mobile, setMobile] = useState('');
  const [birthDate, setBirthDate] = useState('');
  const [cpf, setCpf] = useState('');

  const register = useMutation({
    mutationFn: async (): Promise<ChosenPatient> => {
      const birth = parseDate(birthDate);
      const { data } = await api.POST('/patients', { body: { name: name.trim(), mobile: blankToNull(mobile), birth_date: birth, cpf: blankToNull(cpf) } });
      if (data === undefined) throw new Error('Resposta vazia do cadastro do paciente.');

      return { patient_id: data.data.patient_id, name: name.trim(), birth_date: birth };
    },
    onSuccess: async (created) => {
      await queryClient.invalidateQueries({ queryKey: PATIENTS_KEY });
      onCreated(created);
    },
  });
  const errors = fieldErrors(register.error);
  const count = Object.keys(errors).length;
  const duplicatedCpf = isApiError(register.error) && register.error.violationsOf('cpf').some((violation) => violation.code === 'PATIENT_CPF_DUPLICATED');
  const cpfDigits = cpf.replace(/\D/g, '');
  const owner = useQuery({
    queryKey: [...PATIENTS_KEY, 'autocomplete', cpfDigits],
    enabled: duplicatedCpf && cpfDigits.length === 11,
    queryFn: async (): Promise<PatientSummary | null> => {
      const { data } = await api.GET('/patients/autocomplete', { params: { query: { q: cpfDigits } } });
      if (data === undefined) throw new Error('Resposta vazia de /patients/autocomplete.');

      return data.data[0] ?? null;
    },
  });

  return (
    <section aria-labelledby="quick-patient-title" className="flex flex-col gap-4 rounded-[14px] border border-[#E3EAEE] bg-[#FAFCFD] p-4">
      <div className="flex flex-col gap-1">
        <h3 id="quick-patient-title" className="m-0 text-[17px] font-semibold">
          Cadastro rápido de paciente
        </h3>
        <span className="text-sm text-text-muted">Só o nome é obrigatório. O resto pode ser completado depois na ficha.</span>
      </div>
      {count > 0 ? <ErrorBox title={count === 1 ? 'Não foi possível cadastrar. Corrija 1 campo.' : `Não foi possível cadastrar. Corrija ${count} campos.`} /> : null}
      {register.isError && count === 0 ? <ErrorBox title={errorText(register.error)} /> : null}
      <div className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4">
        <Field className="col-span-full" label="Nome completo" required value={name} maxLength={150} hint="De 5 a 150 caracteres." error={errors.name} onChange={(event) => setName(event.target.value)} />
        <Field label="Celular" inputMode="tel" value={mobile} hint="DDD + 9 dígitos." error={errors.mobile} onChange={(event) => setMobile(event.target.value)} />
        <Field label="Data de nascimento" inputMode="numeric" placeholder="dd/mm/aaaa" value={birthDate} error={errors.birth_date} onChange={(event) => setBirthDate(event.target.value)} />
        <Field className="col-span-full" label="CPF" inputMode="numeric" value={cpf} error={errors.cpf} onChange={(event) => setCpf(event.target.value)} />
      </div>
      {duplicatedCpf && owner.data ? (
        <div className="flex flex-wrap items-center gap-3 rounded-xl border border-[#F3B8B2] bg-[#FFF7F6] px-3 py-2.5">
          <span className="flex min-w-0 flex-1 flex-col">
            <b className="text-sm font-semibold">{owner.data.name}</b>
            {owner.data.birth_date ? <span className="text-[12.5px] text-text-muted">nasc. {shortDate(owner.data.birth_date)}</span> : null}
          </span>
          <Button variant="secondary" onClick={() => owner.data && onUse(owner.data)}>
            Agendar para {owner.data.name}
          </Button>
        </div>
      ) : null}
      <div className="flex flex-wrap justify-between gap-2">
        <Button variant="secondary" onClick={onBack}>
          Voltar à busca
        </Button>
        <Button busy={register.isPending} onClick={() => register.mutate()}>
          Cadastrar e usar no agendamento
        </Button>
      </div>
    </section>
  );
}
