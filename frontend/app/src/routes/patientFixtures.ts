import type { Patient, PatientSummary, Professional } from '@odontoapp/api-client';

/** Fictitious patients of the prototypes. */
export const MARIANA: PatientSummary = {
  patient_id: '0193b4c2-0000-7000-8000-0000000000a1',
  name: 'Mariana Lopes',
  masked_cpf: '***.982.247-**',
  mobile: '11987654321',
  birth_date: '1988-03-14',
  age: 38,
  registered_at: '2026-12-01T13:00:00.000Z',
};

export const HELENA: PatientSummary = {
  patient_id: '0193b4c2-0000-7000-8000-0000000000a2',
  name: 'Helena Duarte',
  masked_cpf: null,
  mobile: null,
  birth_date: null,
  age: null,
  registered_at: '2026-12-02T13:00:00.000Z',
};

export const RAFAEL: Professional = { user_id: '0193b4c2-0000-7000-8000-000000000002', name: 'Dr. Rafael Couto', agenda_color: 'blue' };
export const MARIA_PRO: Professional = { user_id: '0193b4c2-0000-7000-8000-000000000001', name: 'Dra. Maria Teles', agenda_color: 'dark_green' };

export const MARIANA_RECORD: Patient = {
  patient_id: MARIANA.patient_id,
  name: 'Mariana Lopes',
  cpf: '52998224725',
  birth_date: '1988-03-14',
  age: 38,
  gender: 'female',
  marital_status: 'married',
  rg: '12.345.678-9',
  profession: 'Arquiteta',
  email: 'mariana.lopes@exemplo.com',
  mobile: '11987654321',
  phone: null,
  referral: 'Instagram da clínica',
  address: { cep: '04101000', street: 'Rua das Acácias', number: '120', complement: null, district: 'Vila Mariana', city: 'São Paulo', state: 'SP' },
  reference_dentist_id: MARIA_PRO.user_id,
  price_table_id: null,
  insurance_card: null,
  guardian: null,
  guardian_missing: false,
  version: 3,
  registered_at: '2025-02-14T13:00:00.000Z',
  updated_at: '2026-12-02T13:00:00.000Z',
  removed_at: null,
};

export const ALL_KEYS = ['patients.manage', 'patients.delete', 'users.view'];

export function page(data: PatientSummary[], next: string | null = null) {
  return () => Response.json({ data, meta: { next_cursor: next, per_page: 25 } });
}
