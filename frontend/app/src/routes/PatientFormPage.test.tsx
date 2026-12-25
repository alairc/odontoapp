import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';
import { draftOf, inputOf } from './PatientFormPage';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const RECORD_PATH = `/patients/${MARIANA_RECORD.patient_id}`;

function renderAt(path: string, handlers: Handlers = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: ALL_KEYS }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    [`GET ${RECORD_PATH}`]: () => Response.json({ data: MARIANA_RECORD }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [path] })} api={fake.api} />);

  return fake;
}

const sent = (requests: Request[], method: string) => requests.find((request) => request.method === method && new URL(request.url).pathname.startsWith('/api/v1/patients'));

describe('RN-PAC-002: patient form', () => {
  it('RN-PAC-002: only the name is needed; the rest goes as null and the record opens', async () => {
    const fake = renderAt('/pacientes/novo', {
      'POST /patients': () => Response.json({ data: { patient_id: MARIANA_RECORD.patient_id } }, { status: 201 }),
    });

    await userEvent.type(await screen.findByLabelText(/Nome completo/), 'Ana Maria');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeInTheDocument();
    const body = (await bodyOf(sent(fake.requests, 'POST'))) as Record<string, unknown>;
    expect(body.name).toBe('Ana Maria');
    expect(body.cpf).toBeNull();
    expect(body.birth_date).toBeNull();
    expect(body.reference_dentist_id).toBeNull();
    expect(body.address).toEqual({ cep: null, street: null, number: null, complement: null, district: null, city: null, state: null });
  });

  it('RN-PAC-006: the age is calculated beside the birth date; a future date is pointed out', async () => {
    renderAt('/pacientes/novo');
    const birth = await screen.findByLabelText('Data de nascimento');

    expect(screen.getByText('Idade: preencha a data')).toBeInTheDocument();
    await userEvent.type(birth, '14/03/1988');
    expect(screen.getByText(/^\d+ anos \(calculada\)$/)).toBeInTheDocument();

    await userEvent.clear(birth);
    await userEvent.type(birth, '01/01/2999');
    expect(screen.getByText('A data não pode ser futura')).toBeInTheDocument();

    await userEvent.clear(birth);
    await userEvent.type(birth, '1988-03-14');
    expect(screen.getByText('Use o formato dd/mm/aaaa')).toBeInTheDocument();
  });

  it('RN-PAC-011: the guardian fields appear only for a minor and go with the form', async () => {
    const fake = renderAt('/pacientes/novo', {
      'POST /patients': () => Response.json({ data: { patient_id: MARIANA_RECORD.patient_id } }, { status: 201 }),
    });
    await userEvent.type(await screen.findByLabelText(/Nome completo/), 'Lucas Andrade');
    expect(screen.queryByLabelText('Nome do responsável')).not.toBeInTheDocument();

    const year = new Date().getFullYear() - 10;
    await userEvent.type(screen.getByLabelText('Data de nascimento'), `10/05/${year}`);
    expect(screen.getByText(/Paciente menor de 18 anos/)).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Nome do responsável'), 'Carla Andrade');
    await userEvent.selectOptions(screen.getByLabelText('Parentesco'), 'Mãe');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' });
    const body = (await bodyOf(sent(fake.requests, 'POST'))) as Record<string, unknown>;
    expect(body.birth_date).toBe(`${year}-05-10`);
    expect(body.guardian).toEqual({ name: 'Carla Andrade', cpf: null, relationship: 'Mãe' });
  });

  it('RN-GER-008: every violation shows at once, in the box and under each field', async () => {
    renderAt('/pacientes/novo', {
      'POST /patients': () =>
        problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [
          { field: 'cpf', code: 'PATIENT_CPF_DUPLICATED', message: 'Este CPF já é do paciente Mariana Lopes.' },
          { field: 'mobile', code: 'MOBILE_INVALID', message: 'Informe um celular com DDD e 9 dígitos.' },
          { field: 'address.cep', code: 'CEP_INVALID', message: 'CEP inválido.' },
        ]),
    });

    await userEvent.type(await screen.findByLabelText(/Nome completo/), 'Lucas Andrade');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    expect(await screen.findByText('Não foi possível salvar. Corrija 3 campos:')).toBeInTheDocument();
    expect(screen.getByLabelText('CPF')).toHaveAccessibleDescription('Este CPF já é do paciente Mariana Lopes.');
    expect(screen.getByLabelText('Celular')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByLabelText('CEP')).toHaveAccessibleDescription('CEP inválido.');
  });

  it('RN-PAC-009: the dentist of reference is chosen among the professionals of the clinic', async () => {
    renderAt('/pacientes/novo');

    const select = await screen.findByLabelText('Dentista de referência');
    expect(await screen.findByRole('option', { name: 'Dr. Rafael Couto' })).toBeInTheDocument();
    expect(select).toHaveValue('');
    expect(screen.getByRole('option', { name: 'Sem dentista de referência' })).toBeInTheDocument();
  });

  it('RN-PAC-002: editing loads the record, sends the version and opens the record again', async () => {
    const fake = renderAt(`/pacientes/${MARIANA_RECORD.patient_id}/editar`, {
      [`PUT ${RECORD_PATH}`]: () => new Response(null, { status: 204 }),
    });

    const name = await screen.findByLabelText(/Nome completo/);
    expect(name).toHaveValue('Mariana Lopes');
    expect(screen.getByLabelText('CPF')).toHaveValue('529.982.247-25');
    expect(screen.getByLabelText('Data de nascimento')).toHaveValue('14/03/1988');
    expect(screen.getByLabelText('Celular')).toHaveValue('(11) 98765-4321');
    expect(screen.getByLabelText('CEP')).toHaveValue('04101-000');
    expect(screen.getByRole('heading', { level: 1, name: 'Editar paciente' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Salvar paciente' })).toBeDisabled();

    await userEvent.clear(name);
    await userEvent.type(name, 'Mariana Lopes Lima');
    expect(screen.getByText('1 alteração não salva')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' });
    const body = (await bodyOf(sent(fake.requests, 'PUT'))) as Record<string, unknown>;
    expect(body.version).toBe(3);
    expect(body.name).toBe('Mariana Lopes Lima');
    expect(body.cpf).toBe('529.982.247-25');
    expect(body.gender).toBe('female');
  });

  it('ADR-0002: someone else saved first: the conflict says to reload', async () => {
    renderAt(`/pacientes/${MARIANA_RECORD.patient_id}/editar`, {
      [`PUT ${RECORD_PATH}`]: () => problem(409, 'VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.'),
    });

    const name = await screen.findByLabelText(/Nome completo/);
    await userEvent.type(name, ' Lima');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    expect(await screen.findByText('Este registro foi alterado por outra pessoa. Recarregue e tente de novo.')).toBeInTheDocument();
  });

  it('RN-PAC-030: a removed patient is not edited', async () => {
    renderAt(`/pacientes/${MARIANA_RECORD.patient_id}/editar`, {
      [`GET ${RECORD_PATH}`]: () => Response.json({ data: { ...MARIANA_RECORD, removed_at: '2026-12-19T13:00:00.000Z' } }),
    });

    expect(await screen.findByText('Este paciente foi excluído e não pode ser editado.')).toBeInTheDocument();
    expect(screen.queryByLabelText(/Nome completo/)).not.toBeInTheDocument();
  });

  it('RN-PAC-004: the draft shows the stored digits with masks and sends back trimmed text', () => {
    const draft = draftOf({ ...MARIANA_RECORD, guardian: { name: 'Carla', cpf: '39053344705', relationship: 'Tia' } });

    expect(draft.guardian_cpf).toBe('390.533.447-05');
    expect(draft.guardian_relationship).toBe('Tia');
    expect(inputOf({ ...draft, email: '  ', referral: ' Site ' }).email).toBeNull();
    expect(inputOf({ ...draft, referral: ' Site ' }).referral).toBe('Site');
  });
});

const PARTICULAR = { id: 't0', name: 'Particular', active: true, particular: true, version: 1 };
const BEM_ESTAR = { id: 't1', name: 'Convênio Bem-Estar', active: true, particular: false, version: 1 };
const VIDA_PLENA = { id: 't2', name: 'Convênio Vida Plena', active: false, particular: false, version: 2 };
const tablesAnswer = () => Response.json({ data: [BEM_ESTAR, PARTICULAR, VIDA_PLENA] });

describe('RN-PAC-008: insurance of the patient', () => {
  it('RN-PAC-008: Convênio offers only the active insurance tables and sends the table and the card', async () => {
    const fake = renderAt('/pacientes/novo', {
      'GET /price-tables': tablesAnswer,
      'POST /patients': () => Response.json({ data: { patient_id: MARIANA_RECORD.patient_id } }, { status: 201 }),
    });

    await userEvent.type(await screen.findByLabelText(/Nome completo/), 'Juliana Prado');
    expect(screen.getByRole('radio', { name: /Particular/ })).toHaveAttribute('aria-checked', 'true');
    expect(screen.queryByLabelText('Convênio')).not.toBeInTheDocument();
    await userEvent.click(await screen.findByRole('radio', { name: /Escolha a tabela do convênio/ }));

    const select = screen.getByLabelText('Convênio');
    expect([...(select as HTMLSelectElement).options].map((option) => option.text)).toEqual(['Convênio Bem-Estar']);
    await userEvent.type(screen.getByLabelText('Nº da carteirinha'), '0012 3456 7890');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' });
    const body = (await bodyOf(sent(fake.requests, 'POST'))) as Record<string, unknown>;
    expect(body.price_table_id).toBe('t1');
    expect(body.insurance_card).toBe('0012 3456 7890');
  });

  it('RN-PAC-008: back to Particular, the table and the card go as null', async () => {
    const fake = renderAt(`/pacientes/${MARIANA_RECORD.patient_id}/editar`, {
      'GET /price-tables': tablesAnswer,
      [`GET ${RECORD_PATH}`]: () => Response.json({ data: { ...MARIANA_RECORD, price_table_id: 't1', insurance_card: '998877' } }),
      [`PUT ${RECORD_PATH}`]: () => new Response(null, { status: 204 }),
    });

    expect(await screen.findByDisplayValue('998877')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('radio', { name: /Particular/ }));
    expect(screen.getByText('2 alterações não salvas')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    const body = (await bodyOf(sent(fake.requests, 'PUT'))) as Record<string, unknown>;
    expect(body.price_table_id).toBeNull();
    expect(body.insurance_card).toBeNull();
  });

  it('RN-PAC-008: a table inactivated after it was chosen stays on the patient, marked', async () => {
    renderAt(`/pacientes/${MARIANA_RECORD.patient_id}/editar`, {
      'GET /price-tables': tablesAnswer,
      [`GET ${RECORD_PATH}`]: () => Response.json({ data: { ...MARIANA_RECORD, price_table_id: 't2', insurance_card: null } }),
    });

    const select = (await screen.findByLabelText('Convênio')) as HTMLSelectElement;
    expect(await screen.findByRole('option', { name: 'Convênio Vida Plena (inativa)' })).toBeInTheDocument();
    expect(select.value).toBe('t2');
    expect([...select.options].map((option) => option.text)).toEqual(['Convênio Bem-Estar', 'Convênio Vida Plena (inativa)']);
  });

  it('RN-PAC-008: without an active insurance table, Convênio cannot be chosen', async () => {
    renderAt('/pacientes/novo', { 'GET /price-tables': () => Response.json({ data: [PARTICULAR, VIDA_PLENA] }) });

    expect(await screen.findByRole('radio', { name: /Nenhuma tabela de convênio ativa/ })).toBeDisabled();
  });

  it('RN-PAC-008: the server violation shows on the field', async () => {
    renderAt('/pacientes/novo', {
      'GET /price-tables': tablesAnswer,
      'POST /patients': () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'price_table_id', code: 'PRICE_TABLE_INACTIVE', message: 'Esta tabela de preço está inativa.' }]),
    });

    await userEvent.type(await screen.findByLabelText(/Nome completo/), 'Juliana Prado');
    await userEvent.click(await screen.findByRole('radio', { name: /Escolha a tabela do convênio/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar paciente' }));

    expect(await screen.findAllByText('Esta tabela de preço está inativa.')).toHaveLength(2);
  });
});
