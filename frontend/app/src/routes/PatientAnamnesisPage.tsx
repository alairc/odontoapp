import { isApiError, type AnamnesisAnswers, type AnamnesisLinkPage } from '@odontoapp/api-client';
import { ErrorBox } from '@odontoapp/ui';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useParams } from '@tanstack/react-router';
import { useState } from 'react';
import { answerText, cleanAnswers, isAnswered, patientSteps } from '../anamnesis';
import { useApi } from '../api';
import { fieldErrors, NETWORK_ERROR } from '../forms';
import { AnamnesisQuestionField } from './AnamnesisQuestion';
import { PublicCard, PublicShell, PublicTitle } from './PublicShell';

export const ANAMNESIS_LINK_PATH = '/anamnese/$token' as const;

/** Any failure of the link is the same "expirou" (T-200): used, revoked, past the 72 h or unknown. */
const isExpired = (error: unknown) => isApiError(error) && error.status === 404;

const cta = 'flex h-14 flex-1 items-center justify-center gap-2 rounded-2xl border-0 bg-primary px-5 text-[17px] font-bold text-surface hover:bg-primary-strong disabled:opacity-60';
const back = 'flex size-14 shrink-0 items-center justify-center rounded-2xl border border-border-input bg-surface text-text';

/** "11/12 às 16:40", in the clinic's time zone, as the API sends it (T-200). */
function until(iso: string): string {
  const match = /^\d{4}-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso);

  return match === null ? '' : `${match[2]}/${match[1]} às ${match[3]}:${match[4]}`;
}

/** The page without clinic nor patient (prototype LinkAnamneseInvalido, D-081). */
export function ExpiredLink() {
  return (
    <PublicShell>
      <PublicCard>
        <PublicTitle lead="O link já foi usado, foi cancelado ou passou do prazo. Peça um novo link à clínica.">Este link expirou</PublicTitle>
      </PublicCard>
    </PublicShell>
  );
}

function Header({ clinic, step, title, lead, progress }: { clinic: string; step: string; title: string; lead: string; progress: number }) {
  return (
    <header className="flex flex-col gap-2.5 rounded-b-3xl bg-gradient-dark px-5 pb-[22px] pt-[18px] text-surface">
      <div className="flex items-center justify-between text-[13px] text-[#D5ECF0]">
        <span>{clinic}</span>
        <span>{step}</span>
      </div>
      <h1 className="m-0 text-2xl font-bold tracking-[-0.02em]">{title}</h1>
      <span className="text-sm leading-normal text-[#D5ECF0]">{lead}</span>
      <div role="progressbar" aria-label="Progresso" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress} className="h-1.5 overflow-hidden rounded-full bg-[rgba(255,255,255,.18)]">
        <span className="block h-full rounded-full bg-[#7FD9CB]" style={{ width: `${progress}%` }} />
      </div>
    </header>
  );
}

function Questionnaire({ token, page }: { token: string; page: AnamnesisLinkPage }) {
  const api = useApi();
  const steps = patientSteps(page.questionnaire);
  const [step, setStep] = useState(-1);
  const [answers, setAnswers] = useState<AnamnesisAnswers>({});
  const [declared, setDeclared] = useState(false);
  const [missing, setMissing] = useState(false);

  const submit = useMutation({
    mutationFn: async () => {
      await api.prepareSession();
      await api.POST('/anamnesis-link/submit', { body: { token, answers: cleanAnswers(page.questionnaire, answers), declared } });
    },
  });

  if (isExpired(submit.error)) return <ExpiredLink />;

  if (submit.isSuccess) {
    return (
      <div role="status" className="mx-auto flex min-h-screen max-w-[480px] flex-col items-center justify-center gap-4 px-7 py-8 text-center">
        <span aria-hidden="true" className="flex size-[88px] items-center justify-center rounded-full bg-success-soft text-success-strong">
          <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round">
            <path d="M5 12l5 5 9-10" />
          </svg>
        </span>
        <h1 className="m-0 text-[28px] font-bold tracking-[-0.02em]">Obrigado, {page.first_name}!</h1>
        <p className="m-0 text-base leading-normal text-text-muted">Suas respostas chegaram à {page.clinic_name}. Você já pode fechar esta página.</p>
        <p className="m-0 rounded-xl border border-border bg-surface px-3.5 py-2.5 text-[13px] leading-normal text-text-muted">Este link já foi usado e não abre de novo. Se precisar corrigir algo, avise a clínica.</p>
      </div>
    );
  }

  if (step < 0) {
    return (
      <PublicShell>
        <PublicCard>
          <PublicTitle lead="Antes da consulta, conte um pouco sobre sua saúde. Assim o dentista cuida de você com mais segurança.">
            Olá, {page.first_name}!
          </PublicTitle>
          <ul className="m-0 flex list-none flex-col gap-2 p-0 text-[15px]">
            <li>Leva uns 3 minutos, em {steps.length} etapas curtas.</li>
            <li>Suas respostas vão só para a {page.clinic_name}.</li>
            <li>No final você confere tudo antes de enviar.</li>
          </ul>
          <button type="button" className={cta} onClick={() => setStep(0)}>
            Começar
          </button>
          <span className="text-center text-[13px] text-text-muted">Este link é pessoal, vale uma vez e expira em {until(page.expires_at)}.</span>
        </PublicCard>
      </PublicShell>
    );
  }

  const errors = fieldErrors(submit.error);
  const total = steps.length;
  const review = step >= total;
  const current = steps[Math.min(step, total - 1)];

  return (
    <div className="mx-auto flex min-h-screen max-w-[560px] flex-col bg-background">
      {review ? (
        <Header clinic={page.clinic_name} step="Última etapa" title="Confira suas respostas" lead='Toque em "Alterar" se quiser corrigir algo.' progress={100} />
      ) : current ? (
        <Header clinic={page.clinic_name} step={`Etapa ${step + 1} de ${total}`} title={current.title} lead={current.lead} progress={Math.round(((step + 1) / (total + 1)) * 100)} />
      ) : null}

      <div className="flex flex-1 flex-col gap-3.5 px-4 pb-6 pt-[18px]">
        {submit.isError ? <ErrorBox title={Object.keys(errors).length > 0 ? 'Algumas respostas precisam de ajuste. Toque em "Alterar" para corrigir.' : isApiError(submit.error) ? (submit.error.detail ?? submit.error.title) : NETWORK_ERROR} /> : null}

        {review ? (
          <>
            {steps.map((item, index) => {
              const answered = item.questions.filter((question) => isAnswered(question, cleanAnswers(page.questionnaire, answers)));

              return (
                <section key={item.title} aria-labelledby={`pa-${index}`} className="flex flex-col gap-2 rounded-2xl border border-border bg-surface px-4 py-3.5">
                  <div className="flex items-center justify-between">
                    <h2 id={`pa-${index}`} className="m-0 text-[15px] font-semibold text-primary-strong">
                      {item.title}
                    </h2>
                    <button type="button" aria-label={`Alterar ${item.title}`} onClick={() => setStep(index)} className="min-h-9 border-0 bg-transparent text-sm font-semibold text-primary">
                      Alterar
                    </button>
                  </div>
                  {answered.length === 0 ? (
                    <span className="border-t border-[#F0F3F5] pt-1.5 text-sm text-text-muted">Sem respostas.</span>
                  ) : (
                    answered.map((question) => (
                      <div key={question.key} className="flex justify-between gap-3 border-t border-[#F0F3F5] pt-1.5 text-sm leading-snug">
                        <span className="text-text-muted">{question.label}</span>
                        <span className="text-right font-semibold">{answerText(question, cleanAnswers(page.questionnaire, answers))}</span>
                      </div>
                    ))
                  )}
                </section>
              );
            })}
            <label className={`flex cursor-pointer items-start gap-3 rounded-2xl p-4 text-[15px] leading-normal ${missing ? 'border-2 border-danger' : declared ? 'border-2 border-primary bg-primary-soft' : 'border border-border-input bg-surface'}`}>
              <input
                type="checkbox"
                checked={declared}
                onChange={(event) => {
                  setDeclared(event.target.checked);
                  setMissing(false);
                }}
                className="mt-0.5 size-5 shrink-0 accent-primary"
              />
              Declaro que as informações que dei são verdadeiras.
            </label>
            {missing ? (
              <span role="alert" className="text-sm text-danger">
                Marque a declaração para enviar.
              </span>
            ) : null}
          </>
        ) : current ? (
          current.questions.map((question) => <AnamnesisQuestionField key={question.key} question={question} answers={answers} onChange={setAnswers} errors={errors} patient />)
        ) : null}
      </div>

      <div className="sticky bottom-0 flex gap-2.5 border-t border-border bg-[rgba(245,248,250,.94)] px-4 pb-4 pt-3">
        <button type="button" aria-label="Voltar" className={back} onClick={() => setStep(review ? total - 1 : step - 1)}>
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>
        {review ? (
          <button type="button" className={cta} disabled={submit.isPending} onClick={() => (declared ? submit.mutate() : setMissing(true))}>
            {submit.isPending ? 'Enviando…' : 'Enviar respostas'}
          </button>
        ) : (
          <button type="button" className={cta} onClick={() => setStep(step + 1)}>
            Continuar
          </button>
        )}
      </div>
    </div>
  );
}

/** The patient's anamnesis by the link, without login (RN-PRO-016, prototype AnamneseLink). */
export function PatientAnamnesisPage() {
  const { token } = useParams({ strict: false }) as { token: string };
  const api = useApi();

  const page = useQuery({
    queryKey: ['anamnesis-link', token],
    retry: false,
    staleTime: Infinity,
    queryFn: async (): Promise<AnamnesisLinkPage> => {
      await api.prepareSession();
      const { data } = await api.POST('/anamnesis-link/inspect', { body: { token } });
      if (data === undefined) throw new Error('Resposta vazia do link.');

      return data.data;
    },
  });

  if (page.isPending) {
    return (
      <PublicShell>
        <PublicCard>
          <p role="status" className="m-0 text-text-muted">
            Carregando…
          </p>
        </PublicCard>
      </PublicShell>
    );
  }

  if (isExpired(page.error)) return <ExpiredLink />;

  if (page.isError) {
    return (
      <PublicShell>
        <PublicCard>
          <ErrorBox title={isApiError(page.error) ? (page.error.detail ?? page.error.title) : NETWORK_ERROR} />
        </PublicCard>
      </PublicShell>
    );
  }

  return <Questionnaire token={token} page={page.data} />;
}
