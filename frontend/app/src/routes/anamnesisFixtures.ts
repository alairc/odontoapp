import type { AnamnesisQuestion, AnamnesisQuestionnaire, AnamnesisVersion } from '@odontoapp/api-client';
import { MARIA } from '../fakeApi';
import { MARIANA_RECORD } from './patientFixtures';

const yesNo = (key: string, group: string, label: string, detail: string | null = null, alert = false): AnamnesisQuestion => ({
  key,
  group,
  kind: 'yes_no',
  label,
  options: [],
  detail_key: detail === null ? null : `${key}_detail`,
  detail_label: detail,
  alert,
});

/** A short questionnaire with every kind of question, as GET anamnesis-questionnaire answers. */
export const QUESTIONNAIRE: AnamnesisQuestionnaire = {
  version: 1,
  sections: [
    {
      key: 'general',
      title: 'Estado de saúde geral',
      questions: [
        yesNo('medication', 'treatment', 'Está tomando algum medicamento?', 'Qual?'),
        yesNo('allergy', 'treatment', 'Tem alergia a algum produto?', 'A quê?', true),
        {
          key: 'diseases',
          group: 'diseases',
          kind: 'multi',
          label: 'Doenças (marque as que tem ou teve)',
          options: [
            { code: 'heart_problems', label: 'Problemas cardíacos', alert: true },
            { code: 'gastritis', label: 'Gastrite', alert: false },
          ],
          detail_key: null,
          detail_label: null,
          alert: false,
        },
        {
          key: 'blood_pressure',
          group: 'pressure',
          kind: 'choice',
          label: 'Pressão arterial',
          options: [
            { code: 'normal', label: 'Normal', alert: false },
            { code: 'high', label: 'Alta', alert: false },
            { code: 'low', label: 'Baixa', alert: false },
          ],
          detail_key: null,
          detail_label: null,
          alert: false,
        },
      ],
    },
    {
      key: 'oral',
      title: 'Estado de saúde bucal',
      questions: [
        yesNo('smoker', 'oral', 'É fumante?'),
        { key: 'last_dental_visit', group: 'oral', kind: 'text', label: 'Última visita ao dentista', options: [], detail_key: null, detail_label: null, alert: false },
      ],
    },
  ],
};

export const PATIENT_VERSION: AnamnesisVersion = {
  id: '0193b4c2-0000-7000-8000-0000000aa001',
  patient_id: MARIANA_RECORD.patient_id,
  questionnaire_version: 1,
  source: 'patient',
  filled_by: null,
  filled_by_name: null,
  filled_at: '2026-12-02T13:00:00Z',
  declared_at: '2026-12-02T13:00:00Z',
  alerts: ['Alergia: penicilina'],
  reviewed: null,
  needs_review: true,
  may_review: true,
  current: true,
  version: 1,
  answers: { medication: 'yes', medication_detail: 'Anticoncepcional oral', allergy: 'yes', allergy_detail: 'penicilina', blood_pressure: 'normal', last_dental_visit: '06/2026' },
};

export const CLINIC_VERSION: AnamnesisVersion = {
  ...PATIENT_VERSION,
  id: '0193b4c2-0000-7000-8000-0000000aa002',
  source: 'clinic',
  filled_by: MARIA.id,
  filled_by_name: 'Dra. Maria Teles',
  filled_at: '2026-06-10T13:00:00Z',
  declared_at: '2026-06-10T13:00:00Z',
  alerts: [],
  needs_review: false,
  may_review: false,
  current: false,
  answers: { smoker: 'yes' },
};

/** The version as the history lists it: without answers. */
const summary = (version: AnamnesisVersion): AnamnesisVersion => Object.fromEntries(Object.entries(version).filter(([key]) => key !== 'answers')) as unknown as AnamnesisVersion;

export const SUMMARIES = [summary(PATIENT_VERSION), summary(CLINIC_VERSION)];
