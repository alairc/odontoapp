import type { CatalogProcedure, PriceTable, TreatmentPlan } from '@odontoapp/api-client';
import { MARIA } from '../fakeApi';
import { MARIANA_RECORD } from './patientFixtures';

/** Fictitious plans of the prototypes (PlanoTratamento): Mariana Lopes, Dra. Maria Teles. */
export const PARTICULAR: PriceTable = { id: 'tb-particular', name: 'Particular', active: true, particular: true, version: 1 };
export const BEM_ESTAR: PriceTable = { id: 'tb-bem-estar', name: 'Convênio Bem-Estar', active: true, particular: false, version: 1 };
export const ANTIGA: PriceTable = { id: 'tb-antiga', name: 'Tabela antiga', active: false, particular: false, version: 2 };

const procedure = (id: string, name: string, price: number | null, active = true): CatalogProcedure => ({ id, group_id: 'g1', name, code: null, tuss_code: null, active, version: 1, price_cents: price });

export const RESINA = 'pr-resina';
export const ENDO = 'pr-endo';
export const PROFILAXIA = 'pr-profilaxia';
export const CLAREAMENTO = 'pr-clareamento';

/** GET /procedures?table_id=…: the price of each procedure in each table (null = no price). */
export const PROCEDURES: Record<string, CatalogProcedure[]> = {
  [PARTICULAR.id]: [
    procedure(RESINA, 'Restauração em resina composta', 28000),
    procedure(ENDO, 'Tratamento endodôntico (molar)', 85000),
    procedure(PROFILAXIA, 'Profilaxia e aplicação de flúor', 15456),
    procedure(CLAREAMENTO, 'Clareamento a laser', null),
    procedure('pr-inativo', 'Procedimento inativo', 10000, false),
  ],
  [BEM_ESTAR.id]: [procedure(RESINA, 'Restauração em resina composta', 21000), procedure(ENDO, 'Tratamento endodôntico (molar)', 85000), procedure(PROFILAXIA, 'Profilaxia e aplicação de flúor', null)],
};

export const DRAFT: TreatmentPlan = {
  id: 'pl-014',
  number: '2026-014',
  patient_id: MARIANA_RECORD.patient_id,
  status: 'draft',
  responsible_id: MARIA.id,
  responsible_name: 'Dra. Maria Teles',
  price_table_id: PARTICULAR.id,
  price_table: { id: PARTICULAR.id, name: 'Particular', active: true, particular: true },
  plan_date: '2026-10-28',
  notes: 'Endodontia em 2 sessões.',
  validity_days: 30,
  valid_until: '2027-01-25',
  expired: false,
  discount: { kind: 'amount', value: 5000 },
  subtotal_cents: 128456,
  discount_cents: 5000,
  total_cents: 123456,
  items: [
    { id: 'it-1', procedure_id: RESINA, description: 'Restauração em resina composta', unit_price_cents: 28000, quantity: 1, total_cents: 28000, teeth: [26], region: null, faces: ['O'] },
    { id: 'it-2', procedure_id: ENDO, description: 'Tratamento endodôntico (molar)', unit_price_cents: 85000, quantity: 1, total_cents: 85000, teeth: [36], region: null, faces: [] },
    { id: 'it-3', procedure_id: PROFILAXIA, description: 'Profilaxia e aplicação de flúor', unit_price_cents: 15456, quantity: 1, total_cents: 15456, teeth: [], region: 'whole_mouth', faces: [] },
  ],
  refusal: null,
  created_by: MARIA.id,
  created_by_name: 'Dra. Maria Teles',
  created_at: '2026-10-28T10:00:00-03:00',
  updated_at: '2026-10-28T10:00:00-03:00',
  may_edit: true,
  may_discard: true,
  version: 4,
};

export const EXPIRED: TreatmentPlan = {
  ...DRAFT,
  id: 'pl-021',
  number: '2026-021',
  items: [],
  discount: null,
  subtotal_cents: 248000,
  discount_cents: 0,
  total_cents: 248000,
  created_at: '2026-11-09T10:00:00-03:00',
  plan_date: '2026-11-09',
  valid_until: '2026-12-09',
  expired: true,
  version: 1,
};

export const REFUSED: TreatmentPlan = {
  ...DRAFT,
  id: 'pl-009',
  number: '2026-009',
  status: 'refused',
  price_table_id: BEM_ESTAR.id,
  price_table: { id: BEM_ESTAR.id, name: 'Convênio Bem-Estar', active: true, particular: false },
  created_at: '2026-09-02T10:00:00-03:00',
  refusal: { reason: 'preferiu fazer só a profilaxia agora.', by: 'u-juliana', by_name: 'Juliana Prado', at: '2026-12-09T14:30:00-03:00' },
  may_edit: false,
  may_discard: false,
  version: 6,
};
