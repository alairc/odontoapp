import type { NoteTemplateCategory } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Permission keys of the clinical record (PRD-001 §2.3). */
export const CLINICAL_VIEW = 'clinical.view';
export const CLINICAL_WRITE = 'clinical.write';
export const CATALOG_MANAGE = 'catalog.manage';

export const NOTE_TEMPLATES_PATH = '/modelos-prontuario' as const;
export const NOTE_TEMPLATES_KEY = ['note-templates'] as const;
export const clinicalNotesKey = (patientId: string) => ['clinical-notes', patientId] as const;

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
