import { isApiError } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Notice } from '@odontoapp/ui';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Link, useParams } from '@tanstack/react-router';
import { useState, type FormEvent } from 'react';
import { useApi } from '../api';
import { fieldErrors, NETWORK_ERROR, waitText } from '../forms';
import { LOGIN_PATH, RECOVER_PASSWORD_PATH } from '../session';
import { PublicCard, PublicShell, PublicTitle } from './PublicShell';

export const RESET_PASSWORD_PATH = '/redefinir-senha/$token' as const;

const linkButton = 'flex h-12 items-center justify-center rounded-control px-4 text-[15px] font-semibold no-underline';
const primaryLink = `${linkButton} bg-primary text-surface hover:bg-primary-strong`;
const textLink = 'inline-flex min-h-11 items-center self-start text-sm font-medium text-primary underline-offset-2 hover:underline';

const STEPS = ['Pedir link', 'Abrir e-mail', 'Nova senha'] as const;

/** "1. Pedir link › 2. Abrir e-mail › 3. Nova senha", with the current step marked. */
function Steps({ current }: { current: 0 | 1 | 2 }) {
  return (
    <ol aria-label="Etapas" className="m-0 flex list-none flex-wrap items-center gap-1.5 p-0 text-xs text-text-muted">
      {STEPS.map((step, index) => (
        <li key={step} className="flex items-center gap-1.5">
          {index > 0 ? <span aria-hidden="true">›</span> : null}
          <span aria-current={index === current ? 'step' : undefined} className={index === current ? 'font-bold text-primary' : ''}>
            {index + 1}. {step}
          </span>
        </li>
      ))}
    </ol>
  );
}

/** Message of a refused request, by code (ADR-0002). Violations go to the fields. */
function requestError(error: unknown): string | null {
  if (!isApiError(error)) {
    return NETWORK_ERROR;
  }

  if (error.code === 'TOO_MANY_REQUESTS') {
    return `Muitos pedidos seguidos. ${waitText(error.retryAfter)} e tente de novo.`;
  }

  return error.violations.length > 0 ? null : (error.detail ?? error.title);
}

/**
 * Password recovery, steps 1 and 2 (RN-IAM-035). The answer is the same whether
 * the e-mail exists or not, so the screen never says which.
 */
export function RecoverPasswordPage() {
  const api = useApi();
  const [email, setEmail] = useState('');

  const request = useMutation({
    mutationFn: async () => {
      await api.prepareSession();
      await api.POST('/auth/password/forgot', { body: { email } });
    },
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    request.mutate();
  };

  if (request.isSuccess) {
    return (
      <PublicShell>
        <PublicCard>
          <Steps current={1} />
          <div role="status" className="flex flex-col gap-4">
            <span className="flex size-14 items-center justify-center rounded-2xl bg-primary-soft text-primary" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                <rect x="3" y="5" width="18" height="14" rx="2" />
                <path d="m3 7 9 6 9-6" />
              </svg>
            </span>
            <PublicTitle lead="Se houver um usuário com este e-mail, ele vai receber um link para criar uma nova senha. O link vale por 60 minutos. Veja também a caixa de spam.">
              Confira seu e-mail
            </PublicTitle>
          </div>
          <Link to={LOGIN_PATH} className={textLink}>
            Voltar para o login
          </Link>
        </PublicCard>
      </PublicShell>
    );
  }

  const errors = fieldErrors(request.error);
  const message = request.isError ? requestError(request.error) : null;

  return (
    <PublicShell>
      <PublicCard>
        <Steps current={0} />
        <PublicTitle lead="Informe o e-mail do seu usuário. Enviaremos um link para criar uma nova senha.">Recuperar senha</PublicTitle>

        {message ? <ErrorBox title={message} /> : null}

        <form className="flex flex-col gap-4" onSubmit={submit} noValidate>
          <Field
            label="E-mail"
            type="email"
            autoComplete="username"
            required
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            error={errors.email}
          />
          <Button type="submit" busy={request.isPending} className="h-12 w-full text-[15px] wide:h-12">
            {request.isPending ? 'Enviando…' : 'Enviar link'}
          </Button>
        </form>

        <Link to={LOGIN_PATH} className={textLink}>
          Voltar para o login
        </Link>
      </PublicCard>
    </PublicShell>
  );
}

/** Unknown or malformed token (404) and used, expired or replaced link (422) lead to the same screen. */
const UNUSABLE = new Set(['PASSWORD_RESET_NOT_FOUND', 'PASSWORD_RESET_INVALID']);

const invalidLink = (error: unknown) => isApiError(error) && UNUSABLE.has(error.code);

function InvalidLink() {
  return (
    <PublicCard>
      <PublicTitle lead="O link já foi usado, passou do prazo de 60 minutos ou foi trocado por um pedido mais novo. Peça um novo link.">
        Este link não vale mais
      </PublicTitle>
      <Link to={RECOVER_PASSWORD_PATH} className={primaryLink}>
        Pedir novo link
      </Link>
      <Link to={LOGIN_PATH} className={textLink}>
        Voltar para o login
      </Link>
    </PublicCard>
  );
}

function ResetForm({ token, name }: { token: string; name: string }) {
  const api = useApi();
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');

  const reset = useMutation({
    mutationFn: async () => {
      await api.prepareSession();
      await api.POST('/auth/password/reset', { body: { token, password, password_confirmation: confirmation } });
    },
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    reset.mutate();
  };

  if (invalidLink(reset.error)) {
    return <InvalidLink />;
  }

  if (reset.isSuccess) {
    return (
      <PublicCard>
        <div role="status" className="flex flex-col gap-4">
          <PublicTitle lead="Entre com o seu e-mail e a senha nova. Os aparelhos em que você estava conectado saíram do sistema.">Senha criada</PublicTitle>
          <Link to={LOGIN_PATH} className={primaryLink}>
            Ir para o login
          </Link>
        </div>
      </PublicCard>
    );
  }

  const errors = fieldErrors(reset.error);
  const message = !reset.isError
    ? null
    : !isApiError(reset.error)
      ? NETWORK_ERROR
      : reset.error.violations.length > 0
        ? 'Corrija os campos indicados.'
        : (reset.error.detail ?? reset.error.title);

  return (
    <PublicCard>
      <Steps current={2} />
      <PublicTitle lead={`Para ${name}`}>Criar nova senha</PublicTitle>

      {message ? <ErrorBox title={message} /> : null}

      <form className="flex flex-col gap-4" onSubmit={submit} noValidate>
        <Field
          label="Nova senha"
          type="password"
          autoComplete="new-password"
          required
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          hint="Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas."
          error={errors.password}
        />
        <Field
          label="Repita a nova senha"
          type="password"
          autoComplete="new-password"
          required
          value={confirmation}
          onChange={(event) => setConfirmation(event.target.value)}
          error={errors.password_confirmation}
        />
        <Notice tone="neutral">Ao salvar, você sai de todos os aparelhos em que estava conectado.</Notice>
        <Button type="submit" busy={reset.isPending} className="h-12 w-full text-[15px] wide:h-12">
          {reset.isPending ? 'Salvando…' : 'Salvar nova senha'}
        </Button>
      </form>
    </PublicCard>
  );
}

/** Password recovery, step 3 (RN-IAM-035): the link of the e-mail opens /redefinir-senha/{token}. */
export function ResetPasswordPage() {
  const api = useApi();
  const { token } = useParams({ from: RESET_PASSWORD_PATH });

  const link = useQuery({
    queryKey: ['password-reset', token],
    queryFn: async () => {
      await api.prepareSession();
      const { data } = await api.POST('/auth/password/inspect', { body: { token } });

      if (data === undefined) {
        throw new Error('Resposta vazia de /auth/password/inspect.');
      }

      return data.data;
    },
    staleTime: Infinity,
  });

  return (
    <PublicShell>
      {link.isPending ? (
        <PublicCard>
          <p role="status" className="m-0 text-text-muted">
            Conferindo o link…
          </p>
        </PublicCard>
      ) : invalidLink(link.error) ? (
        <InvalidLink />
      ) : link.isError ? (
        <PublicCard>
          <ErrorBox title={isApiError(link.error) ? (link.error.detail ?? link.error.title) : NETWORK_ERROR} />
        </PublicCard>
      ) : (
        <ResetForm token={token} name={link.data.name} />
      )}
    </PublicShell>
  );
}
