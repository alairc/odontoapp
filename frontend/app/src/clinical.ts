import type { ExamGroup, ExamStorage, NoteTemplateCategory } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Permission keys of the clinical record (PRD-001 §2.3). */
export const CLINICAL_VIEW = 'clinical.view';
export const CLINICAL_WRITE = 'clinical.write';
export const CATALOG_MANAGE = 'catalog.manage';

export const NOTE_TEMPLATES_PATH = '/modelos-prontuario' as const;
export const NOTE_TEMPLATES_KEY = ['note-templates'] as const;
export const clinicalNotesKey = (patientId: string) => ['clinical-notes', patientId] as const;
export const EXAM_GROUPS_KEY = ['exam-groups'] as const;
export const EXAM_STORAGE_KEY = ['exam-storage'] as const;
export const examRequestsKey = (patientId: string) => ['exam-requests', patientId] as const;

/** The 5,000 characters of RN-PRO-002. */
export const CLINICAL_TEXT_MAX = 5000;

/** The evolution template categories of the clinic (RN-PRO-003). */
export function useNoteTemplates() {
  const api = useApi();

  return useQuery({
    queryKey: NOTE_TEMPLATES_KEY,
    queryFn: async (): Promise<NoteTemplateCategory[]> => {
      const { data } = await api.GET('/note-templates');
      if (data === undefined) throw new Error('Resposta vazia dos modelos.');

      return data.data;
    },
  });
}

/** The text with the phrase as a new line at its end (prototype ModelosProntuario). */
export function appendLine(text: string, phrase: string): string {
  const trimmed = text.replace(/\s+$/, '');

  return trimmed === '' ? phrase : `${trimmed}\n${phrase}`;
}

/** "5.000" */
export const count = (value: number) => value.toLocaleString('pt-BR');

/** The exam catalog of the clinic, inactive exams included (RN-PRO-020). */
export function useExamGroups() {
  const api = useApi();

  return useQuery({
    queryKey: EXAM_GROUPS_KEY,
    queryFn: async (): Promise<ExamGroup[]> => {
      const { data } = await api.GET('/exam-groups');
      if (data === undefined) throw new Error('Resposta vazia do catálogo de exames.');

      return data.data;
    },
  });
}

/** How much of its exam storage the clinic uses (RN-PRO-034). */
export function useExamStorage(enabled = true) {
  const api = useApi();

  return useQuery({
    queryKey: EXAM_STORAGE_KEY,
    enabled,
    queryFn: async (): Promise<ExamStorage> => {
      const { data } = await api.GET('/exam-storage');
      if (data === undefined) throw new Error('Resposta vazia do armazenamento.');

      return data.data;
    },
  });
}
