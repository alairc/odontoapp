import type { AnamnesisAnswers, AnamnesisQuestion, AnamnesisQuestionnaire, AnamnesisVersion, PatientAnamnesis } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

export const anamnesisKey = (patientId: string) => ['anamnesis', patientId] as const;
export const anamnesisVersionKey = (id: string) => ['anamnesis', 'version', id] as const;
export const questionnaireKey = (version: number) => ['anamnesis-questionnaire', version] as const;

/** The anamnesis of a patient: the current version, the history and the open link (RN-PRO-012, RN-PRO-016). */
export function useAnamnesis(patientId: string, enabled = true) {
  const api = useApi();

  return useQuery({
    queryKey: anamnesisKey(patientId),
    enabled,
    queryFn: async (): Promise<PatientAnamnesis> => {
      const { data } = await api.GET('/patients/{patient}/anamnesis', { params: { path: { patient: patientId } } });
      if (data === undefined) throw new Error('Resposta vazia da anamnese.');

      return data.data;
    },
  });
}

/** One version with its answers (RN-PRO-012). */
export function useAnamnesisVersion(id: string | null) {
  const api = useApi();

  return useQuery({
    queryKey: anamnesisVersionKey(id ?? ''),
    enabled: id !== null,
    queryFn: async (): Promise<AnamnesisVersion> => {
      const { data } = await api.GET('/anamnesis/{anamnesis}', { params: { path: { anamnesis: id ?? '' } } });
      if (data === undefined) throw new Error('Resposta vazia da versão.');

      return data.data;
    },
  });
}

/** A version of the questionnaire, or the current one without a version; it does not change, so it is kept for the session (RN-PRO-010). */
export function useQuestionnaire(version?: number) {
  const api = useApi();

  return useQuery({
    queryKey: questionnaireKey(version ?? 0),
    staleTime: Infinity,
    queryFn: async (): Promise<AnamnesisQuestionnaire> => {
      const { data } = await api.GET('/anamnesis-questionnaire', { params: { query: version === undefined ? {} : { version } } });
      if (data === undefined) throw new Error('Resposta vazia do questionário.');

      return data.data;
    },
  });
}

/** "Nenhuma destas": only on the patient's page; it clears the list and is never sent (prototype AnamneseLink). */
export const NONE_OPTION = '__none__';

export const YES_NO = [
  ['no', 'Não'],
  ['yes', 'Sim'],
] as const;

/** Whether the question has an answer worth showing. */
export function isAnswered(question: AnamnesisQuestion, answers: AnamnesisAnswers): boolean {
  const value = answers[question.key];

  return Array.isArray(value) ? value.length > 0 : value !== undefined && value !== '';
}

/** "Sim: penicilina", "Problemas cardíacos, Diabetes", "Alta" or the text, as the record shows an answer. */
export function answerText(question: AnamnesisQuestion, answers: AnamnesisAnswers): string {
  const value = answers[question.key];
  const label = (code: string) => question.options.find((option) => option.code === code)?.label ?? code;

  if (Array.isArray(value)) return value.map(label).join(', ');
  if (value === undefined) return '—';
  if (question.kind === 'yes_no') {
    const detail = question.detail_key === null ? undefined : answers[question.detail_key];

    return value === 'yes' ? (typeof detail === 'string' && detail !== '' ? `Sim: ${detail}` : 'Sim') : 'Não';
  }
  if (question.kind === 'choice') return label(value);

  return value;
}

/** "na clínica por Dra. Maria Teles" or "pelo paciente (link)" (RN-PRO-012). */
export function sourceText(version: AnamnesisVersion): string {
  return version.source === 'patient' ? 'pelo paciente (link)' : `na clínica por ${version.filled_by_name ?? 'usuário removido'}`;
}

/** Steps of the patient's page (prototype AnamneseLink): one per group, the oral health in two. */
export function patientSteps(questionnaire: AnamnesisQuestionnaire): { title: string; lead: string; questions: AnamnesisQuestion[] }[] {
  const all = questionnaire.sections.flatMap((section) => section.questions);
  const group = (key: string) => all.filter((question) => question.group === key);
  const oral = group('oral');
  const half = Math.ceil(oral.length / 2);

  return [
    { title: 'Sua saúde hoje', lead: 'Tratamentos, remédios e alergias.', questions: group('treatment') },
    { title: 'Doenças', lead: 'Toque em todas que você tem ou já teve.', questions: group('diseases') },
    { title: 'Pressão e gravidez', lead: 'Duas perguntas rápidas.', questions: group('pressure') },
    { title: 'Saúde dos ossos', lead: 'Algumas condições pedem cuidado extra no dentista.', questions: group('bones') },
    { title: 'Boca e dentes', lead: 'Agora sobre sua saúde bucal.', questions: oral.slice(0, half) },
    { title: 'Quase lá', lead: 'Últimas perguntas.', questions: oral.slice(half) },
  ].filter((step) => step.questions.length > 0);
}

/** The answers without blanks and without a detail whose question is not "yes", as the API keeps them. */
export function cleanAnswers(questionnaire: AnamnesisQuestionnaire, answers: AnamnesisAnswers): AnamnesisAnswers {
  const clean: AnamnesisAnswers = {};

  for (const question of questionnaire.sections.flatMap((section) => section.questions)) {
    const raw = answers[question.key];
    const value = Array.isArray(raw) ? raw.filter((code) => code !== NONE_OPTION) : raw;

    if (Array.isArray(value) ? value.length > 0 : value !== undefined && value.trim() !== '') {
      clean[question.key] = value ?? '';
    }

    if (question.detail_key !== null && answers[question.key] === 'yes') {
      const detail = answers[question.detail_key];
      if (typeof detail === 'string' && detail.trim() !== '') clean[question.detail_key] = detail;
    }
  }

  return clean;
}
