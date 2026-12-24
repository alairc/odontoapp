import type { AnamnesisAnswers, AnamnesisQuestion } from '@odontoapp/api-client';
import { useId } from 'react';
import { NONE_OPTION as NONE, YES_NO } from '../anamnesis';

interface Props {
  question: AnamnesisQuestion;
  answers: AnamnesisAnswers;
  onChange: (answers: AnamnesisAnswers) => void;
  /** Violation messages by field ("answers.allergy"…). */
  errors?: Record<string, string>;
  /** The patient's phone: big buttons, a "Nenhuma destas" chip and no alert marks. */
  patient?: boolean;
}

const input = 'h-11 w-full rounded-control border bg-surface px-3 text-[15px] text-text outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary wide:h-10 wide:text-sm';

/** One question of the questionnaire, as the clinic fills it (prototype AnamneseClinica) or the patient (AnamneseLink). */
export function AnamnesisQuestionField({ question, answers, onChange, errors = {}, patient = false }: Props) {
  const id = useId();
  const value = answers[question.key];
  const set = (key: string, next: string | string[]) => onChange({ ...answers, [key]: next });
  const error = errors[`answers.${question.key}`];
  const detailError = question.detail_key === null ? undefined : errors[`answers.${question.detail_key}`];
  const choices: readonly (readonly [string, string])[] = question.kind === 'yes_no' ? (patient ? [YES_NO[1], YES_NO[0]] : YES_NO) : question.options.map((option) => [option.code, option.label] as const);

  const segment = (pressed: boolean) =>
    patient
      ? `h-14 flex-1 rounded-2xl border text-base font-semibold ${pressed ? 'border-2 border-primary bg-primary text-surface' : 'border-border-input bg-surface text-text'}`
      : `h-10 border-0 px-4 text-sm font-medium ${pressed ? 'bg-primary text-surface' : 'bg-surface text-text hover:bg-background'}`;
  const chip = (pressed: boolean) =>
    `inline-flex items-center gap-1.5 rounded-full px-3 font-medium ${patient ? 'min-h-11 text-[15px]' : 'min-h-[34px] text-[13.5px]'} ${pressed ? 'border-2 border-primary bg-primary-soft text-primary-strong' : 'border border-border-input bg-surface text-text hover:bg-background'}`;

  return (
    <fieldset className={`m-0 flex min-w-0 flex-col gap-2.5 border-0 ${patient ? 'rounded-2xl border border-border bg-surface p-4' : 'border-b border-[#EEF2F5] px-5 py-3.5'}`}>
      <div className={`flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5 ${patient ? 'flex-col items-stretch' : ''}`}>
        <legend id={`${id}-label`} className={`float-left p-0 ${patient ? 'text-[17px] font-semibold leading-snug' : 'flex-[1_1_260px] text-[14.5px] font-medium'}`}>
          {question.label}
        </legend>
        {question.kind === 'yes_no' || question.kind === 'choice' ? (
          <div role="group" aria-labelledby={`${id}-label`} className={patient ? 'flex gap-2.5' : 'inline-flex overflow-hidden rounded-[10px] border border-border-input'}>
            {choices.map(([code, label]) => (
              <button key={code} type="button" aria-pressed={value === code} onClick={() => set(question.key, value === code ? '' : code)} className={segment(value === code)}>
                {label}
              </button>
            ))}
          </div>
        ) : null}
      </div>

      {question.kind === 'multi' ? (
        <div role="group" aria-labelledby={`${id}-label`} className="flex flex-wrap gap-2">
          {[...choices, ...(patient ? [[NONE, question.key === 'bisphosphonates' ? 'Nenhum destes' : 'Nenhuma destas'] as const] : [])].map(([code, label]) => {
            const list = Array.isArray(value) ? value : [];
            const on = list.includes(code);
            const next = code === NONE ? (on ? [] : [NONE]) : on ? list.filter((item) => item !== code) : [...list.filter((item) => item !== NONE), code];
            const alert = !patient && question.options.find((option) => option.code === code)?.alert === true;

            return (
              <button key={code} type="button" aria-pressed={on} onClick={() => set(question.key, next)} className={chip(on)}>
                {on ? (
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M5 12l5 5 9-10" />
                  </svg>
                ) : null}
                {label}
                {alert ? <span className="text-[10.5px] font-semibold text-warning-strong">· alerta</span> : null}
              </button>
            );
          })}
        </div>
      ) : null}

      {question.kind === 'yes_no' && question.detail_key !== null && value === 'yes' ? (
        <div className={`flex gap-2.5 ${patient ? 'flex-col' : 'max-w-[520px] items-center'}`}>
          <label htmlFor={`${id}-detail`} className="shrink-0 text-[13px] font-medium">
            {question.detail_label ?? 'Qual?'}
          </label>
          <input
            id={`${id}-detail`}
            maxLength={200}
            value={typeof answers[question.detail_key] === 'string' ? (answers[question.detail_key] as string) : ''}
            onChange={(event) => set(question.detail_key ?? '', event.target.value)}
            aria-invalid={detailError ? true : undefined}
            className={`${input} ${detailError ? 'border-danger' : 'border-border-input'}`}
          />
        </div>
      ) : null}

      {question.kind === 'text' ? (
        <input
          aria-labelledby={`${id}-label`}
          maxLength={500}
          value={typeof value === 'string' ? value : ''}
          onChange={(event) => set(question.key, event.target.value)}
          aria-invalid={error ? true : undefined}
          className={`${input} ${patient ? '' : 'max-w-[520px]'} ${error ? 'border-danger' : 'border-border-input'}`}
        />
      ) : null}

      {error || detailError ? <span className="text-[13px] text-danger">{error ?? detailError}</span> : null}
    </fieldset>
  );
}
