import { isApiError, type LoginRequest } from '@odontoapp/api-client';
import { Button, ErrorBox, Field, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useSearch } from '@tanstack/react-router';
import { useRef, useState, type FormEvent } from 'react';
import { useApi } from '../api';
import { solveProofOfWork } from '../captcha';
import { fieldErrors, NETWORK_ERROR, waitText } from '../forms';
import { LOGIN_PATH } from '../session';
import { Brand } from './brand';
import { PublicCard, PublicTitle, Rings } from './PublicShell';

type Credentials = Pick<LoginRequest, 'email' | 'password'>;

const CAPTCHA_CODES = new Set(['CAPTCHA_REQUIRED', 'CAPTCHA_INVALID']);

/** Message of a refused login, by code (ADR-0002: the screen never reads the text to decide). */
function loginError(error: unknown): string | null {
  if (!isApiError(error)) {
    return NETWORK_ERROR;
  }

  switch (error.code) {
    case 'INVALID_CREDENTIALS':
      return 'E-mail ou senha incorretos.';
    case 'TOO_MANY_REQUESTS':
      return `Muitas tentativas seguidas. ${waitText(error.retryAfter)} e tente de novo.`;
    case 'CAPTCHA_REQUIRED':
    case 'CAPTCHA_INVALID':
      return 'A verificação de segurança expirou. Tente de novo.';
    case 'ACCOUNT_NOT_ACTIVE':
      return error.detail ?? 'Esta conta não está ativa. Fale com o suporte do OdontoApp.';
    default:
      return error.violations.length > 0 ? null : (error.detail ?? error.title);
  }
}

/**
 * Login (RN-IAM-017, RN-IAM-018). After failures the API asks for the
 * proof-of-work captcha (D-032): the screen gets a challenge, solves it in the
 * browser and sends the same credentials again; later attempts carry it.
 */
export function LoginPage() {
  const api = useApi();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const { sessao } = useSearch({ from: LOGIN_PATH });
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [verifying, setVerifying] = useState(false);
  const needsCaptcha = useRef(false);

  const solveCaptcha = async (): Promise<NonNullable<LoginRequest['captcha']>> => {
    setVerifying(true);

    try {
      const { data } = await api.GET('/auth/captcha');

      if (data === undefined) {
        throw new Error('Resposta vazia de /auth/captcha.');
      }

      return { challenge: data.data.challenge, solution: await solveProofOfWork(data.data.challenge, data.data.difficulty) };
    } finally {
      setVerifying(false);
    }
  };

  const login = useMutation({
    meta: { login: true },
    mutationFn: async (credentials: Credentials) => {
      await api.prepareSession();
      const send = (captcha?: LoginRequest['captcha']) => api.POST('/auth/login', { body: captcha ? { ...credentials, captcha } : credentials });

      if (needsCaptcha.current) {
        await send(await solveCaptcha());

        return;
      }

      try {
        await send();
      } catch (error) {
        if (!isApiError(error) || !CAPTCHA_CODES.has(error.code)) {
          throw error;
        }

        needsCaptcha.current = true;
        await send(await solveCaptcha());
      }
    },
    onSuccess: async () => {
      queryClient.clear();
      await navigate({ to: '/' });
    },
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    login.mutate({ email, password });
  };

  const errors = fieldErrors(login.error);
  const message = login.isError ? loginError(login.error) : null;

  return (
    <div className="relative flex min-h-screen flex-wrap overflow-hidden bg-gradient-dark text-text">
      <Rings />
      <aside className="relative flex flex-[1_1_420px] flex-col justify-between gap-8 px-6 py-10 text-surface wide:gap-12 wide:px-14 wide:py-12">
        <Brand size="lg" />
        <div className="flex max-w-[460px] flex-col gap-4">
          <p className="m-0 text-[30px] font-bold leading-[1.1] tracking-[-0.025em] wide:text-[44px]">Agenda, prontuário e financeiro da sua clínica num só lugar.</p>
          <p className="m-0 text-base leading-relaxed text-[#D5ECF0] wide:text-lg">
            Cada clínica vê só os próprios dados. Tudo o que é clínico fica registrado, com autor e data.
          </p>
        </div>
        <span aria-hidden="true" />
      </aside>

      <main className="relative flex flex-[1_1_420px] items-center justify-center px-4 py-10 wide:px-6 wide:py-12">
        <PublicCard className="max-w-[460px] gap-6">
          <PublicTitle lead="Use o e-mail e a senha do seu usuário na clínica.">Entrar</PublicTitle>

          {sessao === 'expirada' && !login.isError ? (
            <Notice live>Sua sessão expirou. Entre de novo para continuar.</Notice>
          ) : null}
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
            <Field
              label="Senha"
              type={showPassword ? 'text' : 'password'}
              autoComplete="current-password"
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              error={errors.password ?? errors.captcha}
              labelAside={
                <Link to="/recuperar-senha" className="inline-flex min-h-11 items-center text-[13px] font-medium text-primary underline-offset-2 hover:underline wide:min-h-0">
                  Esqueci minha senha
                </Link>
              }
              trailing={
                <button
                  type="button"
                  className="min-w-11 border-l border-border px-3.5 text-[13px] font-semibold text-primary"
                  aria-label={showPassword ? 'Ocultar senha' : 'Mostrar senha'}
                  onClick={() => setShowPassword(!showPassword)}
                >
                  {showPassword ? 'Ocultar' : 'Mostrar'}
                </button>
              }
            />
            <Button type="submit" busy={login.isPending} className="h-12 w-full text-[15px] wide:h-12">
              {verifying ? 'Verificando que você não é um robô…' : login.isPending ? 'Entrando…' : 'Entrar'}
            </Button>
          </form>

          <p className="m-0 text-[13px] leading-normal text-text-muted">Recebeu um convite? Use o link do e-mail para criar sua senha.</p>
        </PublicCard>
      </main>
    </div>
  );
}
