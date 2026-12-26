import type { PlanDiscount, PlanFace, PlanRegion, TreatmentPlan } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Planos de tratamento (PRD-006): o orçamento da TP-1. */
export const PLAN_PATH = '/pacientes/$patientId/planos/$planId' as const;
export const PLANS_VIEW = 'plans.view';
export const PLANS_CREATE = 'plans.create';
export const PLANS_CHANGE_RESPONSIBLE = 'plans.change_responsible';

export const PLANS_KEY = ['treatment-plans'] as const;
export const patientPlansKey = (patientId: string) => [...PLANS_KEY, 'patient', patientId] as const;
export const planKey = (planId: string) => [...PLANS_KEY, 'plan', planId] as const;

/** Limits of the server (T-272, RN-PLA-010, 011, 004). */
export const MAX_PLAN_ITEMS = 100;
export const MAX_QUANTITY = 99;
export const MAX_VALIDITY_DAYS = 365;
export const DESCRIPTION_MAX = 200;
export const NOTES_MAX = 1000;

/** The plans of the patient, newest first; discarded ones never come (T-273). */
export function usePatientPlans(patientId: string, enabled = true) {
  const api = useApi();

  return useQuery({
    queryKey: patientPlansKey(patientId),
    enabled,
    queryFn: async (): Promise<TreatmentPlan[]> => {
      const { data } = await api.GET('/patients/{patient}/treatment-plans', { params: { path: { patient: patientId } } });
      if (data === undefined) throw new Error('Resposta vazia dos planos.');

      return data.data;
    },
  });
}

export function usePlan(planId: string) {
  const api = useApi();

  return useQuery({
    queryKey: planKey(planId),
    queryFn: async (): Promise<TreatmentPlan> => {
      const { data } = await api.GET('/treatment-plans/{plan}', { params: { path: { plan: planId } } });
      if (data === undefined) throw new Error('Resposta vazia do plano.');

      return data.data;
    },
  });
}

export const REGION_LABELS: Record<PlanRegion, string> = {
  upper_arch: 'Arcada superior',
  lower_arch: 'Arcada inferior',
  sextant_1: '1º sextante',
  sextant_2: '2º sextante',
  sextant_3: '3º sextante',
  sextant_4: '4º sextante',
  sextant_5: '5º sextante',
  sextant_6: '6º sextante',
  whole_mouth: 'Boca toda',
};
export const REGIONS = Object.keys(REGION_LABELS) as PlanRegion[];

/** The faces in the order of the prototype, with the name each code stands for (T-270). */
export const FACES: { code: PlanFace; label: string }[] = [
  { code: 'M', label: 'M' },
  { code: 'D', label: 'D' },
  { code: 'O', label: 'O/I' },
  { code: 'V', label: 'V' },
  { code: 'L', label: 'L/P' },
];

/** FDI numbering (RN-PLA-013): 11 to 48 permanent, 51 to 85 deciduous, as ToothSelection::isTooth. */
export function isTooth(tooth: number): boolean {
  const quadrant = Math.floor(tooth / 10);
  const position = tooth % 10;

  return Number.isInteger(tooth) && ((quadrant >= 1 && quadrant <= 4 && position >= 1 && position <= 8) || (quadrant >= 5 && quadrant <= 8 && position >= 1 && position <= 5));
}

/** The teeth typed ("26, 27 36"): sorted and without repeats, or null when one is not a tooth. */
export function parseTeeth(text: string): number[] | null {
  const parts = text.split(/[\s,;]+/).filter((part) => part !== '');
  const teeth = parts.map((part) => (/^\d{2}$/.test(part) ? Number(part) : NaN));
  if (teeth.some((tooth) => !isTooth(tooth))) return null;

  return [...new Set(teeth)].sort((a, b) => a - b);
}

/** Where an item is, as the prototype writes it: "Dente 26 · face O", "Dentes 11, 21", "Boca toda" or null. */
export function placeText(item: { teeth: number[]; region: PlanRegion | null; faces: PlanFace[] }): string | null {
  if (item.region !== null) return REGION_LABELS[item.region];
  if (item.teeth.length === 0) return null;
  const teeth = `${item.teeth.length === 1 ? 'Dente' : 'Dentes'} ${item.teeth.join(', ')}`;
  if (item.faces.length === 0) return teeth;
  const faces = item.faces.map((face) => FACES.find((option) => option.code === face)?.label ?? face).join(', ');

  return `${teeth} · ${item.faces.length === 1 ? 'face' : 'faces'} ${faces}`;
}

/** The short mark of the item in the list: the tooth, "BT" for the whole mouth, the region or "—". */
export function placeMark(item: { teeth: number[]; region: PlanRegion | null }): string {
  if (item.region === 'whole_mouth') return 'BT';
  if (item.region !== null) return item.region.startsWith('sextant') ? `S${item.region.slice(-1)}` : item.region === 'upper_arch' ? 'AS' : 'AI';
  if (item.teeth.length === 1) return String(item.teeth[0]);
  if (item.teeth.length > 1) return `${item.teeth.length}d`;

  return '—';
}

/** The discount in cents as the server computes it (Discount::amountOf): percent rounded with half a cent up. */
export function discountCents(subtotal: number, discount: PlanDiscount | null): number {
  if (discount === null) return 0;
  if (discount.kind === 'amount') return discount.value;

  return Math.floor((subtotal * discount.value + 5000) / 10000);
}

/** "10,5%" from hundredths. */
export function percentText(hundredths: number): string {
  const whole = Math.floor(hundredths / 100);
  const fraction = hundredths % 100;

  return `${whole}${fraction === 0 ? '' : `,${String(fraction).padStart(2, '0').replace(/0$/, '')}`}%`;
}

/** Hundredths of what was typed ("10", "10,5", "12,25%"), null when empty, undefined when not a percent from 0 to 100. */
export function parsePercent(text: string): number | null | undefined {
  const clean = text.replace('%', '').replace(/\s/g, '');
  if (clean === '') return null;
  if (!/^\d{1,3}(,\d{1,2})?$/.test(clean)) return undefined;
  const [whole = '0', fraction = ''] = clean.split(',');
  const value = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));

  return value > 10000 ? undefined : value;
}

/** The ISO date some days after another ("2026-12-26" + 30). */
export function addDays(iso: string, days: number): string {
  const date = new Date(`${iso}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);

  return date.toISOString().slice(0, 10);
}
