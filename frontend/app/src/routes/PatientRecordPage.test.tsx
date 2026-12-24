import type { Patient } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, page } from './patientFixtures';

function renderRecord(record: Patient = MARIANA_RECORD, keys: string[] = ALL_KEYS, user = MARIA, extra: Parameters<typeof fakeApi>[0] = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO] }),
    [`GET /patients/${record.patient_id}`]: () => Response.json({ data: record }),
    ...extra,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${record.patient_id}`] })} api={fake.api} />);

  return fake;
}

describe('RN-PAC-023: patient record', () => {
  it('RN-PAC-023: shows the basic data, the masked CPF and the dentist of reference', async () => {
    renderRecord();

    expect(await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeInTheDocument();
    expect(await screen.findByText('38 anos · nasc. 14/03/1988 · CPF ***.982.247-** · Dentista de referência: Dra. Maria Teles')).toBeInTheDocument();
    const data = screen.getByRole('region', { name: 'Dados' });
    expect(within(data).getByText('(11) 98765-4321')).toBeInTheDocument();
    expect(within(data).getByText('mariana.lopes@exemplo.com')).toBeInTheDocument();
    expect(within(data).getByText('Casado(a)')).toBeInTheDocument();
    expect(within(data).getByText('Feminino')).toBeInTheDocument();
    expect(within(data).getByText('Rua das Acácias, 120 · Vila Mariana')).toBeInTheDocument();
    expect(within(data).getByText('São Paulo/SP · 04101-000')).toBeInTheDocument();
    expect(within(data).getByText('Instagram da clínica')).toBeInTheDocument();
    expect(within(data).getAllByText('Não informado').length).toBeGreaterThan(0);
    expect(within(data).queryByText('52998224725')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Editar dados' })).toHaveAttribute('href', `/pacientes/${MARIANA_RECORD.patient_id}/editar`);
    expect(screen.queryByText('Responsável legal não informado')).not.toBeInTheDocument();
  });

  it('RN-PAC-011: a minor without guardian shows the warning; with a guardian, the guardian data', async () => {
    renderRecord({ ...MARIANA_RECORD, guardian_missing: true, age: 9, birth_date: '2017-05-10' });

    expect(await screen.findByText('Responsável legal não informado')).toBeInTheDocument();
  });

  it('RN-PAC-011: the guardian is shown with the masked CPF', async () => {
    renderRecord({ ...MARIANA_RECORD, guardian: { name: 'Carla Andrade', cpf: '39053344705', relationship: 'Mãe' } });

    const guardian = await screen.findByRole('region', { name: 'Responsável legal' });
    expect(within(guardian).getByText('Carla Andrade')).toBeInTheDocument();
    expect(within(guardian).getByText('***.533.447-**')).toBeInTheDocument();
  });

  it('RN-PAC-009: a dentist who no longer attends is named as such', async () => {
    renderRecord({ ...MARIANA_RECORD, reference_dentist_id: '0193b4c2-0000-7000-8000-00000000dead' });

    expect(await screen.findAllByText('Profissional que não atende mais')).not.toHaveLength(0);
  });

  it('RN-IAM-020: without the keys the record is only read', async () => {
    renderRecord(MARIANA_RECORD, [], JULIANA);

    await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' });
    expect(screen.queryByRole('link', { name: 'Editar dados' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Excluir paciente' })).not.toBeInTheDocument();
  });

  it('RN-PAC-030: a removed patient stays readable, without edit or removal', async () => {
    renderRecord({ ...MARIANA_RECORD, removed_at: '2026-12-19T13:00:00.000Z' });

    expect(await screen.findByText('Paciente excluído em 19/12/2026. A ficha fica só para consulta.')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Editar dados' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Excluir paciente' })).not.toBeInTheDocument();
  });

  it('RN-PAC-030: removing from the record asks first and goes back to the list', async () => {
    renderRecord(MARIANA_RECORD, ALL_KEYS, MARIA, {
      [`DELETE /patients/${MARIANA_RECORD.patient_id}`]: () => new Response(null, { status: 204 }),
      'GET /patients': page([]),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir paciente' }));
    await userEvent.click(within(screen.getByRole('alertdialog', { name: 'Excluir Mariana Lopes?' })).getByRole('button', { name: 'Excluir paciente' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Pacientes' })).toBeInTheDocument();
  });

  it('RN-GER-002: a patient of another clinic, or unknown, is not found', async () => {
    const fake = fakeApi({
      'GET /me': meResponse(MARIA),
      'GET /me/permissions': () => Response.json({ data: ALL_KEYS }),
      'GET /professionals': () => Response.json({ data: [] }),
      'GET /patients/0193b4c2-0000-7000-8000-00000000dead': () => problem(404, 'PATIENT_NOT_FOUND', 'Paciente não encontrado.'),
    });
    render(<App history={createMemoryHistory({ initialEntries: ['/pacientes/0193b4c2-0000-7000-8000-00000000dead'] })} api={fake.api} />);

    expect(await screen.findByText('Paciente não encontrado.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '‹ Pacientes' })).toHaveAttribute('href', '/pacientes');
  });
});
