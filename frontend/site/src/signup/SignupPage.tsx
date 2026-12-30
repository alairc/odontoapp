import { fieldErrors, isApiError, NETWORK_ERROR, solveProofOfWork, UF_CODES, waitText, type CaptchaAnswer, type ContractorType, type SignupReceipt, type SitePlan, type SitePlans } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, SelectField } from '@odontoapp/ui';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { loadPlans, type SiteApi } from '../api';
import { limitTexts, periodText, priceText } from '../plans';
import { emptyDraft, missingFields, signupInput, stepOf, suggestedTradeName, type AddressDraft, type Draft, type Step } from './draft';
import { Brand, ResultIcon, Rings, Support } from './parts';
import { ResendLink } from './resend';

type Errors = Record<string, string>;

const STEPS = ['Quem contrata', 'Dados da clínica', 'Seu acesso', 'Confirmação'] as const;
const CAPTCHA_CODES = new Set(['CAPTCHA_REQUIRED', 'CAPTCHA_INVALID']);

function Title({ children }: { children: ReactNode }) {
  return (
    <h1 tabIndex={-1} className="m-0 text-2xl font-bold leading-[1.15] tracking-[-0.02em] outline-none wide:text-[30px]">
      {children}
    </h1>
  );
}

function PlanPicker({ plans, chosen, error, onChoose }: { plans: SitePlan[]; chosen: string | null; error: string | null; onChoose: (planId: string) => void }) {
  return (
    <div className="flex flex-col gap-5">
      <Title>Escolha o plano</Title>
      {error ? <ErrorBox title={error} /> : null}
      {plans.length === 0 ? (
        <p className="m-0 text-text-muted">Nenhum plano aberto para cadastro no momento.</p>
      ) : (
        <ul className="m-0 flex list-none flex-col gap-3 p-0">
          {plans.map((plan) => (
            <li key={plan.plan_id} className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border px-5 py-4">
              <span className="flex min-w-0 flex-col gap-1">
                <strong className="text-[17px] font-semibold">{plan.name}</strong>
                <span className="text-sm text-text-muted">{limitTexts(plan).join(' · ')}</span>
                <span className="text-[15px] font-semibold">
                  {priceText(plan.price_cents)} {periodText(plan.billing_period)}
                </span>
              </span>
              <Button variant={plan.plan_id === chosen ? 'primary' : 'secondary'} aria-label={`Escolher o plano ${plan.name}`} onClick={() => onChoose(plan.plan_id)}>
                {plan.plan_id === chosen ? 'Manter este' : 'Escolher'}
              </Button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function ContractorChoice({ value, onChange }: { value: ContractorType; onChange: (type: ContractorType) => void }) {
  const options: [ContractorType, string, string][] = [
    ['company', 'Clínica (pessoa jurídica)', 'Com CNPJ e inscrição municipal'],
    ['individual', 'Dentista autônomo (pessoa física)', 'Com CPF'],
  ];

  return (
    <fieldset className="m-0 flex flex-wrap gap-3.5 border-0 p-0">
      <legend className="sr-only">Tipo de contratante</legend>
      {options.map(([type, title, lead]) => (
        <label
          key={type}
          className="flex flex-[1_1_240px] cursor-pointer flex-col gap-1 rounded-xl border-2 border-border bg-surface p-5 has-[:checked]:border-primary has-[:checked]:bg-[#F2F8F9] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primary"
        >
          <input type="radio" name="contractor_type" value={type} checked={value === type} onChange={() => onChange(type)} className="sr-only" />
          <span className="text-[17px] font-semibold">{title}</span>
          <span className="text-sm text-text-muted">{lead}</span>
        </label>
      ))}
    </fieldset>
  );
}

function AddressFields({ title, name, value, errors, onChange }: { title: string; name: 'fiscal_address' | 'commercial_address'; value: AddressDraft; errors: Errors; onChange: (address: AddressDraft) => void }) {
  const field = (key: keyof AddressDraft) => ({
    value: value[key],
    error: errors[`${name}.${key}`],
    onChange: (event: { target: { value: string } }) => onChange({ ...value, [key]: event.target.value }),
  });

  return (
    <fieldset className="m-0 flex min-w-0 flex-col gap-3.5 border-0 p-0">
      <legend className="mb-3.5 p-0 text-lg font-semibold tracking-[-0.01em]">{title}</legend>
      {errors[name] ? <span className="text-[13px] font-medium text-danger">{errors[name]}</span> : null}
      <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-6">
        <Field className="wide:col-span-2" label="CEP" inputMode="numeric" {...field('cep')} />
        <Field className="wide:col-span-3" label="Logradouro" {...field('street')} />
        <Field label="Número" {...field('number')} />
        <Field className="wide:col-span-3" label="Complemento (opcional)" {...field('complement')} />
        <Field className="wide:col-span-3" label="Bairro" {...field('district')} />
        <Field className="wide:col-span-4" label="Cidade" {...field('city')} />
        <SelectField className="wide:col-span-2" label="UF" value={value.state} error={errors[`${name}.state`]} onChange={(state) => onChange({ ...value, state })}>
          <option value="">Escolha</option>
          {UF_CODES.map((uf) => (
            <option key={uf} value={uf}>
              {uf}
            </option>
          ))}
        </SelectField>
      </div>
    </fieldset>
  );
}

function Checkbox({ checked, onChange, error, children }: { checked: boolean; onChange: (checked: boolean) => void; error?: string | undefined; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <label className="flex min-h-11 items-center gap-2.5 text-[15px] leading-normal">
        <input type="checkbox" checked={checked} aria-invalid={error ? true : undefined} onChange={(event) => onChange(event.target.checked)} className="size-5 shrink-0 accent-primary" />
        <span>{children}</span>
      </label>
      {error ? (
        <span role="alert" className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : null}
    </div>
  );
}

function Sent({ api, receipt, supportEmail }: { api: SiteApi; receipt: SignupReceipt; supportEmail: string | null }) {
  return (
    <div className="flex flex-col items-start gap-4">
      <ResultIcon name={receipt.emailed ? 'mail' : 'alert'} />
      <Title>Confirme seu e-mail</Title>
      {receipt.emailed ? (
        <p className="m-0 text-base leading-relaxed text-text-muted">
          Enviamos um link para <strong className="break-words font-semibold text-text">{receipt.email}</strong>. Ele vale por 24 horas. Depois da confirmação, o cadastro vai para análise da nossa equipe, e você recebe
          outro e-mail quando a conta for aprovada.
        </p>
      ) : (
        <ErrorBox title={`Guardamos o seu cadastro, mas o e-mail para ${receipt.email} não saiu. Peça outro link.`} />
      )}
      <ResendLink api={api} signupId={receipt.signup_id} primary={!receipt.emailed} />
      <Support email={supportEmail}>Não chegou? Veja a caixa de spam ou escreva para</Support>
    </div>
  );
}

/**
 * Sign-up of the site (RN-ASS-020 to RN-ASS-023): the plan, who hires, the
 * data of the clinic and the titular, with no password (D-094). It is a
 * request: the answer is to confirm the e-mail.
 */
export function SignupPage({ api, initialPlan }: { api: SiteApi; initialPlan: string | null }) {
  const [site, setSite] = useState<SitePlans | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [planId, setPlanId] = useState(initialPlan);
  const [choosing, setChoosing] = useState(false);
  const [planError, setPlanError] = useState<string | null>(null);
  const [step, setStep] = useState<Step>(1);
  const [draft, setDraft] = useState<Draft>(emptyDraft);
  const [ownTradeName, setOwnTradeName] = useState(false);
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState<{ title: string; support: boolean } | null>(null);
  const [sending, setSending] = useState<'no' | 'verifying' | 'sending'>('no');
  const [receipt, setReceipt] = useState<SignupReceipt | null>(null);
  const [focus, setFocus] = useState<{ target: 'title' | 'error' } | null>(null);
  const main = useRef<HTMLElement>(null);

  useEffect(() => {
    loadPlans(api).then(setSite, () => setLoadFailed(true));
  }, [api]);

  // A new step is read from its title; a refused one, from the first wrong field.
  useEffect(() => {
    if (focus !== null) {
      main.current?.querySelector<HTMLElement>(focus.target === 'error' ? '[aria-invalid="true"]' : 'h1')?.focus();
    }
  }, [focus]);

  const reload = async () => {
    setLoadFailed(false);

    try {
      setSite(await loadPlans(api));
    } catch {
      setLoadFailed(true);
    }
  };

  const plan = site?.data.find((candidate) => candidate.plan_id === planId) ?? null;
  const picking = site !== null && (choosing || plan === null);
  const company = draft.contractorType === 'company';

  const set = (change: Partial<Draft>, ...fields: string[]) => {
    setDraft((current) => ({ ...current, ...change }));
    setErrors((current) => Object.fromEntries(Object.entries(current).filter(([field]) => !fields.includes(field))));
  };

  const goTo = (next: Step) => {
    setStep(next);
    setFailure(null);
    setFocus({ target: 'title' });
  };

  const showErrors = (found: Errors) => {
    setErrors(found);
    setFocus({ target: 'error' });
  };

  const refused = async (error: unknown) => {
    if (!isApiError(error)) {
      setFailure({ title: NETWORK_ERROR, support: false });

      return;
    }

    const codes = new Set([error.code, ...error.violations.map((violation) => violation.code)]);
    const found = fieldErrors(error);

    if ([...codes].some((code) => CAPTCHA_CODES.has(code))) {
      setFailure({ title: 'A verificação de segurança expirou. Tente de novo.', support: false });

      return;
    }

    if (error.code === 'TOO_MANY_REQUESTS') {
      setFailure({ title: `Muitas tentativas seguidas. ${waitText(error.retryAfter)} e tente de novo.`, support: false });

      return;
    }

    if (error.violations.length === 0) {
      setFailure({ title: error.detail ?? error.title, support: error.code === 'SIGNUP_NOT_POSSIBLE' });

      return;
    }

    if (codes.has('TERMS_OUTDATED')) {
      // The new versions come with the plans; what was typed stays.
      await reload();
      setDraft((current) => ({ ...current, accepted: false }));
      delete found.privacy_version;
      found.terms_version = 'Os textos mudaram desde que você abriu a página. Leia e aceite de novo.';
    }

    if (found.plan_id !== undefined) {
      setPlanError(found.plan_id);
      setChoosing(true);
      await reload();
      delete found.plan_id;
    }

    if (draft.sameAddress) {
      // The copy repeats the errors of the fiscal address, which is the one on the screen.
      for (const field of Object.keys(found).filter((name) => name.startsWith('commercial_address'))) {
        delete found[field];
      }
    }

    const fields = Object.keys(found);

    if (fields.length > 0) {
      setStep(Math.min(...fields.map(stepOf)) as Step);
      setFailure({ title: 'Corrija os campos indicados.', support: false });
      showErrors(found);
    }
  };

  const solveCaptcha = async (): Promise<CaptchaAnswer> => {
    const { data } = await api.GET('/public/captcha');

    if (data === undefined) {
      throw new Error('Resposta vazia de /public/captcha.');
    }

    return { challenge: data.data.challenge, solution: await solveProofOfWork(data.data.challenge, data.data.difficulty) };
  };

  const send = async (chosen: SitePlan, texts: SitePlans['meta']) => {
    setFailure(null);
    setSending('verifying');

    try {
      const captcha = await solveCaptcha();
      setSending('sending');
      const { data } = await api.POST('/public/signups', { body: signupInput(draft, chosen.plan_id, texts, captcha) });

      if (data === undefined) {
        throw new Error('Resposta vazia de /public/signups.');
      }

      setReceipt(data.data);
      goTo(4);
    } catch (error) {
      await refused(error);
    } finally {
      setSending('no');
    }
  };

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const missing = missingFields(step, draft);

    if (Object.keys(missing).length > 0) {
      showErrors(missing);
    } else if (step < 3) {
      setErrors({});
      goTo((step + 1) as Step);
    } else if (site !== null && plan !== null) {
      void send(plan, site.meta);
    }
  };

  const choosePlan = (chosen: string) => {
    setPlanId(chosen);
    setChoosing(false);
    setPlanError(null);
    setFocus({ target: 'title' });
  };

  const setContractorName = (legalName: string) =>
    set(!company && !ownTradeName ? { legalName, tradeName: suggestedTradeName(legalName) } : { legalName }, 'legal_name', ...(!company && !ownTradeName ? ['trade_name'] : []));

  const setContractorType = (contractorType: ContractorType) => {
    setErrors({});
    setDraft((current) => ({
      ...current,
      contractorType,
      // The other type has another document, name and registration.
      ...(current.contractorType === contractorType ? {} : { legalName: '', document: '', municipalRegistration: '', ...(ownTradeName ? {} : { tradeName: '' }) }),
    }));
  };

  return (
    <div className="flex min-h-screen flex-col bg-background text-text wide:flex-row">
      <aside className="on-dark relative flex shrink-0 flex-col gap-5 overflow-hidden bg-gradient-dark-alt px-5 py-6 text-surface wide:w-[380px] wide:gap-9 wide:p-8">
        <Rings />
        <Brand />
        {plan ? (
          <div className="relative flex flex-col gap-1.5 rounded-card border border-white/15 bg-white/10 p-5">
            <span className="text-xs font-semibold tracking-[0.06em] text-on-dark">PLANO ESCOLHIDO</span>
            <strong className="text-[22px] font-bold tracking-[-0.02em]">{plan.name}</strong>
            <span className="text-sm text-on-dark">
              {priceText(plan.price_cents)} {periodText(plan.billing_period)}, depois de 60 dias grátis
            </span>
            {step < 4 && !picking ? (
              <button
                type="button"
                disabled={sending !== 'no'}
                className="min-h-11 self-start text-sm font-semibold underline underline-offset-2 wide:min-h-0"
                onClick={() => {
                  setChoosing(true);
                  setFocus({ target: 'title' });
                }}
              >
                Trocar plano
              </button>
            ) : null}
          </div>
        ) : null}
        <span className="relative text-sm font-medium text-on-dark wide:hidden">
          Passo {step} de {STEPS.length}: {STEPS[step - 1]}
        </span>
        <ol className="relative m-0 hidden list-none flex-col gap-1.5 p-0 wide:flex">
          {STEPS.map((label, index) => {
            const number = index + 1;
            const current = number === step;
            const reached = number <= step;

            return (
              <li key={label} aria-current={current ? 'step' : undefined} className={`flex min-h-11 items-center gap-3 rounded-[10px] px-3 py-2 text-[15px] ${current ? 'bg-white/15 font-semibold' : 'text-on-dark'}`}>
                <span className={`flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-bold ${reached ? 'bg-accent text-deep' : 'bg-white/10 text-surface'}`}>{number < step ? '✓' : number}</span>
                {label}
              </li>
            );
          })}
        </ol>
      </aside>

      <div className="flex min-w-0 flex-1 items-start justify-center px-4 py-6 wide:px-10 wide:py-12">
        <main ref={main} className="flex w-full max-w-[780px] flex-col gap-6 rounded-card border border-border bg-surface p-5 shadow-soft wide:p-9">
          {loadFailed ? (
            <div className="flex flex-col items-start gap-4">
              <Title>Cadastro</Title>
              <ErrorBox title="Não foi possível carregar os planos agora." />
              <Button onClick={() => void reload()}>Tentar de novo</Button>
            </div>
          ) : site === null ? (
            <p role="status" className="m-0 text-text-muted">
              Carregando…
            </p>
          ) : receipt !== null ? (
            <Sent api={api} receipt={receipt} supportEmail={site.meta.support_email} />
          ) : picking ? (
            <PlanPicker plans={site.data} chosen={plan?.plan_id ?? null} error={planError} onChoose={choosePlan} />
          ) : (
            <form className="flex flex-col gap-6" onSubmit={submit} noValidate>
              {step === 1 ? (
                <>
                  <Title>Quem vai contratar?</Title>
                  <ContractorChoice value={draft.contractorType} onChange={setContractorType} />
                </>
              ) : null}

              {step === 2 ? (
                <>
                  <Title>{company ? 'Dados da clínica' : 'Seus dados profissionais'}</Title>
                  <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-2">
                    <Field
                      className="wide:col-span-2"
                      label={company ? 'Razão social' : 'Nome completo'}
                      autoComplete={company ? 'organization' : 'name'}
                      value={draft.legalName}
                      error={errors.legal_name}
                      onChange={(event) => setContractorName(event.target.value)}
                    />
                    <Field label={company ? 'CNPJ' : 'CPF'} value={draft.document} error={errors.document} onChange={(event) => set({ document: event.target.value }, 'document')} />
                    <Field
                      label={company ? 'Inscrição municipal' : 'Inscrição municipal (opcional)'}
                      value={draft.municipalRegistration}
                      error={errors.municipal_registration}
                      onChange={(event) => set({ municipalRegistration: event.target.value }, 'municipal_registration')}
                    />
                    <Field
                      className="wide:col-span-2"
                      label="Nome fantasia"
                      hint="É o nome que os pacientes veem, também nas receitas e nos atestados."
                      value={draft.tradeName}
                      error={errors.trade_name}
                      onChange={(event) => {
                        setOwnTradeName(event.target.value !== '');
                        set({ tradeName: event.target.value }, 'trade_name');
                      }}
                    />
                    <Field label="Telefone comercial" type="tel" autoComplete="tel" value={draft.commercialPhone} error={errors.commercial_phone} onChange={(event) => set({ commercialPhone: event.target.value }, 'commercial_phone')} />
                    <Field
                      label="E-mail para a nota fiscal (opcional)"
                      type="email"
                      hint="Em branco, vale o e-mail do titular, no próximo passo."
                      value={draft.invoiceEmail}
                      error={errors.invoice_email}
                      onChange={(event) => set({ invoiceEmail: event.target.value }, 'invoice_email')}
                    />
                  </div>
                  <AddressFields
                    title="Endereço fiscal"
                    name="fiscal_address"
                    value={draft.fiscal}
                    errors={errors}
                    onChange={(fiscal) => set({ fiscal }, 'fiscal_address', ...changed('fiscal_address', draft.fiscal, fiscal))}
                  />
                  <div className="flex flex-col gap-1">
                    <Checkbox checked={draft.sameAddress} onChange={(sameAddress) => set(sameAddress ? { sameAddress } : { sameAddress, commercial: draft.fiscal })}>
                      O endereço de atendimento é o mesmo do fiscal
                    </Checkbox>
                    <span className="text-[13px] leading-normal text-text-muted">O endereço de atendimento aparece nas receitas e nos atestados e define os feriados da agenda.</span>
                  </div>
                  {draft.sameAddress ? null : (
                    <AddressFields
                      title="Endereço de atendimento"
                      name="commercial_address"
                      value={draft.commercial}
                      errors={errors}
                      onChange={(commercial) => set({ commercial }, 'commercial_address', ...changed('commercial_address', draft.commercial, commercial))}
                    />
                  )}
                </>
              ) : null}

              {step === 3 ? (
                <>
                  <div className="flex flex-col gap-2">
                    <Title>Seu acesso</Title>
                    <p className="m-0 text-[15px] leading-relaxed text-text-muted">
                      Quem se cadastra aqui é o titular da conta: tem todas as permissões e convida o restante da equipe. Você cria a sua senha quando a conta for aprovada.
                    </p>
                  </div>
                  <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-2">
                    <Field className="wide:col-span-2" label="Seu nome" autoComplete="name" value={draft.titularName} error={errors['titular.name']} onChange={(event) => set({ titularName: event.target.value }, 'titular.name')} />
                    <Field label="E-mail" type="email" autoComplete="email" value={draft.titularEmail} error={errors['titular.email']} onChange={(event) => set({ titularEmail: event.target.value }, 'titular.email')} />
                    <Field label="Celular" type="tel" autoComplete="tel" value={draft.titularMobile} error={errors['titular.mobile']} onChange={(event) => set({ titularMobile: event.target.value }, 'titular.mobile')} />
                  </div>
                  <Checkbox checked={draft.accepted} error={errors.terms_version ?? errors.privacy_version} onChange={(accepted) => set({ accepted }, 'terms_version', 'privacy_version')}>
                    Li e aceito os <LegalLink href="/termos">Termos de Uso</LegalLink> e a <LegalLink href="/privacidade">Política de Privacidade</LegalLink>.
                  </Checkbox>
                </>
              ) : null}

              {failure ? (
                <div className="flex flex-col gap-2">
                  <ErrorBox title={failure.title} />
                  {failure.support ? <Support email={site.meta.support_email}>Escreva para</Support> : null}
                </div>
              ) : null}

              <div className="flex justify-between gap-3 border-t border-neutral-soft pt-5">
                <Button variant="secondary" className="h-12 wide:h-12" disabled={step === 1 || sending !== 'no'} onClick={() => goTo((step - 1) as Step)}>
                  Voltar
                </Button>
                <Button type="submit" className="h-12 px-6 wide:h-12" busy={sending !== 'no'}>
                  {sending === 'verifying' ? 'Verificando que você não é um robô…' : sending === 'sending' ? 'Enviando…' : step === 3 ? 'Concluir cadastro' : 'Continuar'}
                </Button>
              </div>
            </form>
          )}
        </main>
      </div>
    </div>
  );
}

function LegalLink({ href, children }: { href: string; children: ReactNode }) {
  return (
    <a href={href} target="_blank" rel="noopener" className="font-medium text-primary underline underline-offset-2">
      {children}
    </a>
  );
}

/** The fields of an address that changed, by the names of the API. */
function changed(name: string, before: AddressDraft, after: AddressDraft): string[] {
  return (Object.keys(after) as (keyof AddressDraft)[]).filter((key) => before[key] !== after[key]).map((key) => `${name}.${key}`);
}
