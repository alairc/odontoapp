import type { AnamnesisAnswers, AnamnesisQuestionnaire, AnamnesisVersion, IssuedAnamnesisLink, Patient, PatientAnamnesis } from '@odontoapp/api-client';
import { Button, ErrorBox, Notice, Tag } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { instantText } from '../agenda';
import { anamnesisKey, answerText, cleanAnswers, isAnswered, sourceText, useAnamnesis, useAnamnesisVersion, useQuestionnaire } from '../anamnesis';
import { useApi } from '../api';
import { fieldErrors } from '../forms';
import { formatInstant } from '../patients';
import { AnamnesisQuestionField } from './AnamnesisQuestion';
import { errorText } from './PatientsPage';

interface Props {
  patient: Patient;
  /** clinical.write on an active patient (D-081): fill and send the link. */
  canWrite: boolean;
  timeZone: string;
}

type View = { kind: 'current' } | { kind: 'form' } | { kind: 'versions' } | { kind: 'version'; id: string };

function ReviewTag({ version, timeZone }: { version: AnamnesisVersion; timeZone: string }) {
  if (version.reviewed !== null) return <Tag tone="success">Revisada por {version.reviewed.by_name ?? 'usuário removido'} em {formatInstant(version.reviewed.at, timeZone)}</Tag>;

  return version.needs_review ? <Tag tone="warning">Não revisada</Tag> : null;
}

function Alerts({ alerts }: { alerts: string[] }) {
  if (alerts.length === 0) return <span className="text-[13px] text-text-muted">Nenhum alerta.</span>;

  return (
    <ul aria-label="Alertas desta versão" className="m-0 flex list-none flex-wrap gap-1.5 p-0">
      {alerts.map((alert) => (
        <li key={alert}>
          <Tag tone="warning">{alert}</Tag>
        </li>
      ))}
    </ul>
  );
}

/** The answered questions of a version: "sim", choices and texts; the rest was "não" or blank (prototype AnamneseClinica). */
function Answers({ questionnaire, answers }: { questionnaire: AnamnesisQuestionnaire; answers: AnamnesisAnswers }) {
  return (
    <div className="flex flex-col gap-3">
      {questionnaire.sections.map((section) => {
        const answered = section.questions.filter((question) => isAnswered(question, answers));

        return (
          <section key={section.key} aria-labelledby={`an-${section.key}`} className="overflow-hidden rounded-[14px] border border-[#E3EAEE]">
            <h3 id={`an-${section.key}`} className="m-0 border-b border-[#EEF2F5] bg-[#FAFCFD] px-4 py-3 text-[15px] font-semibold text-primary-strong">
              {section.title}
            </h3>
            {answered.length === 0 ? (
              <p className="m-0 px-4 py-3 text-sm text-text-muted">Nada respondido nesta parte.</p>
            ) : (
              <dl className="m-0">
                {answered.map((question) => (
                  <div key={question.key} className="flex flex-wrap justify-between gap-x-4 gap-y-1.5 border-b border-[#EEF2F5] px-4 py-3 last:border-b-0">
                    <dt className="text-sm text-text-muted">{question.label}</dt>
                    <dd className="m-0 text-sm font-semibold">{answerText(question, answers)}</dd>
                  </div>
                ))}
              </dl>
            )}
          </section>
        );
      })}
    </div>
  );
}

function VersionAnswers({ version }: { version: AnamnesisVersion & { answers: AnamnesisAnswers } }) {
  const questionnaire = useQuestionnaire(version.questionnaire_version);

  if (questionnaire.isPending) return <p role="status" className="m-0 text-text-muted">Carregando…</p>;
  if (questionnaire.isError) return <ErrorBox title={errorText(questionnaire.error)} />;

  return <Answers questionnaire={questionnaire.data} answers={version.answers} />;
}

/** "5511987654321" for wa.me: the mobile of the record with the country code. */
export function whatsappNumber(mobile: string): string {
  const digits = mobile.replace(/\D/g, '');

  return digits.length <= 11 ? `55${digits}` : digits;
}

/** The patient's link (RN-PRO-016, D-081): generate, copy, WhatsApp, e-mail and revoke. */
function LinkPanel({ patient, link, timeZone }: { patient: Patient; link: PatientAnamnesis['link']; timeZone: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [issued, setIssued] = useState<IssuedAnamnesisLink | null>(null);
  const [copied, setCopied] = useState(false);

  const issue = useMutation({
    mutationFn: async (sendEmail: boolean) => {
      const { data } = await api.POST('/patients/{patient}/anamnesis-links', { params: { path: { patient: patient.patient_id } }, body: { send_email: sendEmail } });
      if (data === undefined) throw new Error('Resposta vazia do link.');

      return data.data;
    },
    onSuccess: async (created) => {
      setIssued(created);
      setCopied(false);
      await queryClient.invalidateQueries({ queryKey: anamnesisKey(patient.patient_id) });
    },
  });

  const revoke = useMutation({
    mutationFn: async (id: string) => {
      await api.POST('/anamnesis-links/{link}/revoke', { params: { path: { link: id } } });
    },
    onSuccess: async () => {
      setIssued(null);
      await queryClient.invalidateQueries({ queryKey: anamnesisKey(patient.patient_id) });
    },
  });

  const copy = async (url: string) => {
    await navigator.clipboard.writeText(url);
    setCopied(true);
  };

  const first = patient.name.trim().split(/\s+/)[0] ?? patient.name;
  const open = link !== null && !link.expired ? link : null;
  const current = issued !== null && open !== null && open.id === issued.id ? issued : null;
  const error = issue.error ?? revoke.error;
  const emailError = fieldErrors(issue.error)['send_email'];

  return (
    <section aria-labelledby="an-link" className="flex flex-col gap-3 rounded-[14px] border border-[#E3EAEE] px-4 py-3.5">
      <div className="flex flex-col gap-0.5">
        <h3 id="an-link" className="m-0 text-[15px] font-semibold">
          Link para o paciente responder
        </h3>
        <span className="text-[13px] text-text-muted">O paciente responde pelo celular, sem login. O link vale uma vez e por 72 horas.</span>
      </div>

      {error ? <ErrorBox title={emailError ?? errorText(error)} /> : null}

      {current !== null ? (
        <div role="status" className="flex flex-col gap-2.5">
          {current.emailed_to !== null ? <Notice tone="success">Link enviado para {current.emailed_to}.</Notice> : null}
          {current.email_failed ? <ErrorBox title={patient.mobile !== null ? 'O link foi criado, mas o e-mail não saiu. Copie o link ou abra no WhatsApp.' : 'O link foi criado, mas o e-mail não saiu. Copie o link.'} /> : null}
          <label htmlFor="an-link-url" className="text-[13px] font-medium">
            Link de {first}, vale até {instantText(current.expires_at, timeZone)}
          </label>
          <input id="an-link-url" readOnly value={current.url} onFocus={(event) => event.target.select()} className="h-10 w-full rounded-control border border-border-input bg-background px-3 text-sm" />
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" onClick={() => void copy(current.url)}>
              {copied ? 'Link copiado' : 'Copiar link'}
            </Button>
            {patient.mobile !== null ? (
              <a
                href={`https://wa.me/${whatsappNumber(patient.mobile)}?text=${encodeURIComponent(`Olá, ${first}. Antes da consulta, responda o questionário de saúde pelo link: ${current.url}`)}`}
                target="_blank"
                rel="noreferrer"
                className="inline-flex h-11 items-center rounded-control border border-border-input bg-surface px-4 text-sm font-medium text-text no-underline hover:bg-background wide:h-10"
              >
                Abrir no WhatsApp
              </a>
            ) : null}
          </div>
        </div>
      ) : open !== null ? (
        <p className="m-0 text-sm">
          Link enviado em {instantText(open.issued_at, timeZone)}, vale até {instantText(open.expires_at, timeZone)}. Para copiar de novo, gere outro: o atual deixa de valer.
        </p>
      ) : link !== null ? (
        <p className="m-0 text-sm text-text-muted">O último link venceu em {instantText(link.expires_at, timeZone)} sem resposta.</p>
      ) : null}

      <div className="flex flex-wrap gap-2">
        <Button busy={issue.isPending && issue.variables === false} disabled={issue.isPending} onClick={() => issue.mutate(false)}>
          {open === null ? 'Gerar link' : 'Gerar outro link'}
        </Button>
        {patient.email !== null ? (
          <Button variant="secondary" busy={issue.isPending && issue.variables === true} disabled={issue.isPending} onClick={() => issue.mutate(true)}>
            Gerar e enviar para {patient.email}
          </Button>
        ) : null}
        {open !== null ? (
          <Button variant="secondary" busy={revoke.isPending} onClick={() => revoke.mutate(open.id)}>
            Cancelar o link
          </Button>
        ) : null}
      </div>
    </section>
  );
}

/** A new version, starting from the answers of the current one when the questionnaire is the same (prototype AnamneseClinica). */
function AnamnesisForm({ patientId, current, onDone, onCancel }: { patientId: string; current: AnamnesisVersion | null; onDone: () => void; onCancel: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const questionnaire = useQuestionnaire();
  const [answers, setAnswers] = useState<AnamnesisAnswers | null>(null);
  const [declared, setDeclared] = useState(false);

  const record = useMutation({
    mutationFn: async (input: { answers: AnamnesisAnswers; declared: boolean }) => {
      await api.POST('/patients/{patient}/anamnesis', { params: { path: { patient: patientId } }, body: input });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: anamnesisKey(patientId) });
      onDone();
    },
  });

  if (questionnaire.isPending) return <p role="status" className="m-0 text-text-muted">Carregando…</p>;
  if (questionnaire.isError) return <ErrorBox title={errorText(questionnaire.error)} />;

  const form = questionnaire.data;
  const start = current?.answers !== undefined && current.questionnaire_version === form.version ? current.answers : {};
  const values = answers ?? start;
  const errors = fieldErrors(record.error);

  return (
    <form
      noValidate
      className="flex flex-col gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        record.mutate({ answers: cleanAnswers(form, values), declared });
      }}
    >
      <div className="flex flex-col gap-0.5">
        <h3 className="m-0 text-lg font-semibold">Nova versão da anamnese</h3>
        <span className="text-[13px] text-text-muted">
          Questionário v{form.version}
          {current !== null && start === current.answers ? ` · começa com as respostas da versão de ${formatInstant(current.filled_at)}` : ''}. Todas as perguntas são opcionais.
        </span>
      </div>

      {record.isError ? <ErrorBox title={Object.keys(errors).length > 0 ? 'Corrija os campos indicados.' : errorText(record.error)} /> : null}

      {form.sections.map((section) => (
        <section key={section.key} aria-labelledby={`anf-${section.key}`} className="overflow-hidden rounded-[14px] border border-[#E3EAEE]">
          <h4 id={`anf-${section.key}`} className="m-0 border-b border-[#EEF2F5] bg-[#FAFCFD] px-5 py-3 text-base font-semibold text-primary-strong">
            {section.title}
          </h4>
          {section.questions.map((question) => (
            <AnamnesisQuestionField key={question.key} question={question} answers={values} onChange={setAnswers} errors={errors} />
          ))}
        </section>
      ))}

      <div className="flex flex-col gap-1.5 rounded-[14px] border border-[#E3EAEE] px-5 py-4">
        <label className="flex cursor-pointer items-center gap-2.5 text-[15px] font-medium">
          <input type="checkbox" checked={declared} onChange={(event) => setDeclared(event.target.checked)} className="size-5 accent-primary" />O paciente declarou que as informações acima são verdadeiras.
        </label>
        <span className="pl-[30px] text-xs text-text-muted">O aceite fica registrado na versão, com data, hora e quem registrou. Sem assinatura desenhada.</span>
        {errors['declared'] ? <span className="pl-[30px] text-[13px] text-danger">{errors['declared']}</span> : null}
      </div>

      <div className="sticky bottom-3 z-30 flex flex-wrap items-center gap-2.5 rounded-[14px] border border-border bg-surface py-3 pl-5 pr-4 shadow-[0_12px_32px_rgba(16,40,48,.16)]">
        <span className="flex-[1_1_260px] text-sm font-semibold">Nova versão ainda não salva</span>
        <Button variant="secondary" onClick={onCancel}>
          Cancelar
        </Button>
        <Button type="submit" busy={record.isPending}>
          Salvar nova versão
        </Button>
      </div>
    </form>
  );
}

/**
 * Tab Anamnese of the record (RN-PRO-010 to 018, D-081): the current version
 * with its alerts, a new version filled at the clinic, the versions, one old
 * version, the review of the patient's version and the patient's link.
 */
export function AnamnesisTab({ patient, canWrite, timeZone }: Props) {
  const api = useApi();
  const queryClient = useQueryClient();
  const anamnesis = useAnamnesis(patient.patient_id);
  const [view, setView] = useState<View>({ kind: 'current' });
  const [saved, setSaved] = useState(false);
  const opened = useAnamnesisVersion(view.kind === 'version' ? view.id : null);

  const review = useMutation({
    mutationFn: async (id: string) => {
      await api.POST('/anamnesis/{anamnesis}/review', { params: { path: { anamnesis: id } } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: anamnesisKey(patient.patient_id) });
    },
  });

  if (anamnesis.isPending) return <p role="status" className="m-0 px-5 py-[18px] text-text-muted">Carregando…</p>;
  if (anamnesis.isError) return <div className="px-5 py-[18px]"><ErrorBox title={errorText(anamnesis.error)} /></div>;

  const { current, versions, link } = anamnesis.data;
  const tabs: ['current' | 'form' | 'versions', string][] = [['current', 'Atual'], ...(canWrite ? [['form', 'Preencher nova versão'] as ['form', string]] : []), ['versions', `Versões (${versions.length})`]];
  const reviewButton = (version: AnamnesisVersion, primary = false) =>
    version.may_review ? (
      <Button variant={primary ? 'primary' : 'secondary'} busy={review.isPending && review.variables === version.id} onClick={() => review.mutate(version.id)}>
        Marcar como revisada
      </Button>
    ) : null;

  return (
    <div className="flex flex-col gap-4 px-5 py-[18px]">
      <div className="flex flex-wrap items-center gap-3">
        <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-1">
          <h2 className="m-0 text-lg font-semibold">Anamnese</h2>
          <span className="flex flex-wrap items-center gap-2 text-sm text-text-muted">
            {current === null ? 'Ainda não há anamnese.' : `Versão atual de ${formatInstant(current.filled_at, timeZone)}, ${sourceText(current)}`}
            {current === null ? null : <ReviewTag version={current} timeZone={timeZone} />}
          </span>
        </div>
        {current === null ? null : reviewButton(current, true)}
      </div>

      {review.isError ? <ErrorBox title={errorText(review.error)} /> : null}
      {saved ? <Notice tone="success">Versão salva. A versão anterior continua no histórico.</Notice> : null}

      <div role="tablist" aria-label="Anamnese" className="flex gap-1 border-b border-[#E3EAEE]">
        {tabs.map(([key, label]) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={view.kind === key || (key === 'versions' && view.kind === 'version')}
            onClick={() => {
              setSaved(false);
              setView({ kind: key });
            }}
            className={`-mb-px min-h-11 border-0 border-b-2 bg-transparent px-3.5 text-sm ${view.kind === key || (key === 'versions' && view.kind === 'version') ? 'border-primary font-semibold text-primary-strong' : 'border-transparent font-medium text-neutral-strong hover:text-text'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {view.kind === 'current' ? (
        <>
          {current === null ? (
            <p className="m-0 text-sm text-text-muted">{canWrite ? 'Preencha na clínica ou gere o link para o paciente responder pelo celular.' : 'O paciente ainda não tem anamnese.'}</p>
          ) : (
            <>
              <div className="flex flex-col gap-1.5">
                <span className="text-xs font-semibold uppercase tracking-[.06em] text-warning-strong">Alertas desta versão</span>
                <Alerts alerts={current.alerts} />
                <span className="text-xs text-text-muted">Aparecem no topo da ficha e no agendamento do paciente.</span>
              </div>
              {current.answers === undefined ? null : <VersionAnswers version={{ ...current, answers: current.answers }} />}
            </>
          )}
          {canWrite ? <LinkPanel patient={patient} link={link} timeZone={timeZone} /> : null}
        </>
      ) : null}

      {view.kind === 'form' ? (
        <AnamnesisForm
          patientId={patient.patient_id}
          current={current}
          onCancel={() => setView({ kind: 'current' })}
          onDone={() => {
            setSaved(true);
            setView({ kind: 'current' });
          }}
        />
      ) : null}

      {view.kind === 'versions' ? (
        versions.length === 0 ? (
          <p className="m-0 text-sm text-text-muted">Nenhuma versão ainda.</p>
        ) : (
          <div className="flex flex-col gap-2.5">
            <span className="text-[13px] text-text-muted">Cada preenchimento vira uma versão nova. Nenhuma é apagada nem sobrescrita.</span>
            <ol aria-label="Versões da anamnese" className="m-0 flex list-none flex-col gap-2.5 p-0">
              {versions.map((version) => (
                <li key={version.id} className={`flex flex-wrap items-center gap-x-5 gap-y-3 rounded-[14px] px-4 py-3.5 ${version.current ? 'border-2 border-primary' : 'border border-[#E3EAEE]'}`}>
                  <div className="flex flex-[1_1_200px] flex-col gap-1">
                    <span className="flex items-center gap-2 text-[15px] font-semibold">
                      {formatInstant(version.filled_at, timeZone)}
                      {version.current ? <Tag tone="primary">atual</Tag> : null}
                    </span>
                    <span className="text-[13px] text-text-muted">
                      {version.source === 'patient' ? 'Pelo paciente (link)' : `Na clínica · ${version.filled_by_name ?? 'usuário removido'}`} · questionário v{version.questionnaire_version}
                    </span>
                  </div>
                  <span className="flex flex-[1_1_180px] flex-wrap gap-1.5">
                    <Tag tone={version.alerts.length > 0 ? 'warning' : 'neutral'}>{version.alerts.length > 0 ? version.alerts.join(' · ') : 'Sem alertas'}</Tag>
                    <ReviewTag version={version} timeZone={timeZone} />
                  </span>
                  <span className="flex gap-2">
                    {reviewButton(version)}
                    <Button variant="secondary" aria-label={`Ver a versão de ${formatInstant(version.filled_at, timeZone)}`} onClick={() => setView({ kind: 'version', id: version.id })}>
                      Ver
                    </Button>
                  </span>
                </li>
              ))}
            </ol>
            <span className="text-xs text-text-muted">A versão enviada pelo paciente vale na hora, e os alertas já aparecem. Ela fica "não revisada" até um profissional confirmar. A revisão não muda as respostas.</span>
          </div>
        )
      ) : null}

      {view.kind === 'version' ? (
        <div className="flex flex-col gap-3.5">
          {opened.isPending ? <p role="status" className="m-0 text-text-muted">Carregando…</p> : null}
          {opened.isError ? <ErrorBox title={errorText(opened.error)} /> : null}
          {opened.data ? (
            <>
              <div role="note" className="flex flex-wrap items-center gap-3 rounded-[14px] border border-[#D5E3E8] bg-[#EEF4F6] px-4 py-3.5">
                <span className="flex-[1_1_300px] text-sm leading-normal">
                  Você está vendo a versão de <strong>{formatInstant(opened.data.filled_at, timeZone)}</strong>, preenchida {sourceText(opened.data)}.
                  {opened.data.current ? ' É a versão atual.' : ' Ela não é a atual e não pode ser editada.'}
                </span>
                <Button variant="secondary" onClick={() => setView({ kind: 'versions' })}>
                  Voltar às versões
                </Button>
              </div>
              <Alerts alerts={opened.data.alerts} />
              {opened.data.answers === undefined ? null : <VersionAnswers version={{ ...opened.data, answers: opened.data.answers }} />}
            </>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
