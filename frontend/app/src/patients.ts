import type { Gender, MaritalStatus, Professional } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Paths of the patient screens (PRD-002). */
export const PATIENTS_PATH = '/pacientes' as const;
export const NEW_PATIENT_PATH = '/pacientes/novo' as const;
export const PATIENT_PATH = '/pacientes/$patientId' as const;
export const EDIT_PATIENT_PATH = '/pacientes/$patientId/editar' as const;

export const PATIENTS_KEY = ['patients'] as const;
export const patientKey = (id: string) => ['patients', 'record', id] as const;
export const MY_PERMISSIONS_KEY = ['my-permissions'] as const;

export const GENDER_LABELS: Record<Gender, string> = {
  female: 'Feminino',
  male: 'Masculino',
  other: 'Outro',
  not_informed: 'Prefere não informar',
};

export const MARITAL_LABELS: Record<MaritalStatus, string> = {
  single: 'Solteiro(a)',
  married: 'Casado(a)',
  stable_union: 'União estável',
  divorced: 'Divorciado(a)',
  widowed: 'Viúvo(a)',
};

/** Choices of the prototype for the guardian; the server keeps free text up to 50 (RN-PAC-011). */
export const RELATIONSHIPS = ['Mãe', 'Pai', 'Avó ou avô', 'Tutor(a) legal', 'Outro'] as const;

const digits = (value: string) => value.replace(/\D/g, '');

/** 000.000.000-00 from the 11 stored digits; anything else as it came. */
export function formatCpf(value: string | null): string {
  if (value === null) return '';
  const d = digits(value);

  return d.length === 11 ? `${d.slice(0, 3)}.${d.slice(3, 6)}.${d.slice(6, 9)}-${d.slice(9)}` : value;
}

/** ***.456.789-** from the 11 stored digits, as lists and events show it (T-139). */
export function maskCpf(value: string | null): string {
  if (value === null) return '';
  const d = digits(value);

  return d.length === 11 ? `***.${d.slice(3, 6)}.${d.slice(6, 9)}-**` : value;
}

/** (11) 98765-4321 or (11) 3456-7890 from the stored digits (RN-PAC-004). */
export function formatPhone(value: string | null): string {
  if (value === null) return '';
  const d = digits(value);

  if (d.length === 11) return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
  if (d.length === 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;

  return value;
}

/** 01310-100 from the 8 stored digits (RN-PAC-005). */
export function formatCep(value: string | null): string {
  if (value === null) return '';
  const d = digits(value);

  return d.length === 8 ? `${d.slice(0, 5)}-${d.slice(5)}` : value;
}

/** dd/mm/aaaa from an ISO date (RN-GER-003). */
export function formatDate(iso: string | null): string {
  const match = iso === null ? null : /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);

  return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
}

/** dd/mm/aaaa of an instant (registration, change), on the local day (RN-GER-003). */
export function formatInstant(iso: string | null, timeZone?: string): string {
  if (iso === null) return '';
  const instant = new Date(iso);

  return Number.isNaN(instant.getTime()) ? '' : new Intl.DateTimeFormat('pt-BR', { timeZone, day: '2-digit', month: '2-digit', year: 'numeric' }).format(instant);
}

/**
 * The ISO date of what was typed as dd/mm/aaaa; null when empty. Anything
 * else goes as typed, so the server answers with its own message.
 */
export function parseDate(typed: string): string | null {
  const text = typed.trim();
  if (text === '') return null;
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text);

  return match ? `${match[3]}-${match[2]}-${match[1]}` : text;
}

/**
 * Age on a day, for the hint beside the birth date while typing. The record
 * shows the age the server calculated on the clinic's today (RN-PAC-006).
 */
export function ageOn(iso: string, today: Date): number | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
  if (!match) return null;
  const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
  const probe = new Date(year, month - 1, day);
  if (probe.getFullYear() !== year || probe.getMonth() !== month - 1 || probe.getDate() !== day) return null;

  let age = today.getFullYear() - year;
  if (today.getMonth() + 1 < month || (today.getMonth() + 1 === month && today.getDate() < day)) age -= 1;

  return age;
}

export function ageText(age: number): string {
  return age === 1 ? '1 ano' : `${age} anos`;
}

/** "38 anos · nasc. 14/03/1988", "Sem data de nascimento" */
export function birthLine(age: number | null, birthDate: string | null): string {
  return age === null || birthDate === null ? 'Sem data de nascimento' : `${ageText(age)} · nasc. ${formatDate(birthDate)}`;
}

/** The keys of the user (GET /me/permissions), shared with the users screens. */
export function useMyPermissions() {
  const api = useApi();

  return useQuery({
    queryKey: MY_PERMISSIONS_KEY,
    queryFn: async () => {
      const { data } = await api.GET('/me/permissions');

      if (data === undefined) {
        throw new Error('Resposta vazia de /me/permissions.');
      }

      return data.data;
    },
  });
}

/** Active professionals of the clinic, for the dentist of reference (RN-PAC-009, T-151). */
export function useProfessionals() {
  const api = useApi();

  return useQuery({
    queryKey: ['professionals'],
    queryFn: async (): Promise<Professional[]> => {
      const { data } = await api.GET('/professionals');

      if (data === undefined) {
        throw new Error('Resposta vazia de /professionals.');
      }

      return data.data;
    },
  });
}
