import { isApiError, NETWORK_ERROR, waitText } from '@odontoapp/api-client';
import { Button, ErrorBox } from '@odontoapp/ui';
import { useEffect, useState } from 'react';
import { loadPlans, type SiteApi } from '../api';
import { Brand, ResultIcon, Rings, Support } from './parts';
import { ResendLink } from './resend';

export interface LinkParts {
  signupId: string;
  token: string;
}

/** "#<request>.<secret>" of the e-mail (T-344); null when the link came broken. */
export function readLink(hash: string): LinkParts | null {
  const match = /^#([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.([^.\s]{1,100})$/i.exec(hash);

  return match?.[1] !== undefined && match[2] !== undefined ? { signupId: match[1], token: match[2] } : null;
}

type State = { kind: 'ready' | 'busy' | 'done' | 'invalid' | 'expired' } | { kind: 'refused' | 'failed'; message: string };

function outcome(error: unknown): State {
  if (!isApiError(error)) {
    return { kind: 'failed', message: NETWORK_ERROR };
  }

  switch (error.code) {
    case 'SIGNUP_LINK_EXPIRED':
      return { kind: 'expired' };
    case 'SIGNUP_LINK_INVALID':
    case 'VALIDATION_FAILED':
      return { kind: 'invalid' };
    case 'SIGNUP_NOT_POSSIBLE':
      return { kind: 'refused', message: error.detail ?? error.title };
    case 'TOO_MANY_REQUESTS':
      return { kind: 'failed', message: `Muitas tentativas seguidas. ${waitText(error.retryAfter)} e tente de novo.` };
    default:
      return { kind: 'failed', message: error.detail ?? error.title };
  }
}

const TITLES: Record<State['kind'], string> = {
  ready: 'Confirme seu e-mail',
  busy: 'Confirme seu e-mail',
  failed: 'Confirme seu e-mail',
  done: 'Cadastro recebido, em análise',
  invalid: 'Este link não vale mais',
  expired: 'Este link venceu',
  refused: 'Não foi possível concluir o cadastro',
};

/**
 * The link of the e-mail (RN-ASS-021, RN-ASS-024). The person confirms by the
 * button: a mail scanner that opens the page, even with JavaScript, confirms nothing.
 */
export function ConfirmPage({ api, link }: { api: SiteApi; link: LinkParts | null }) {
  const [state, setState] = useState<State>({ kind: link === null ? 'invalid' : 'ready' });
  const [supportEmail, setSupportEmail] = useState<string | null>(null);

  useEffect(() => {
    // Only the e-mail of the support; without it the page works all the same.
    loadPlans(api).then(({ meta }) => setSupportEmail(meta.support_email), () => undefined);
  }, [api]);

  const confirm = async ({ signupId, token }: LinkParts) => {
    setState({ kind: 'busy' });

    try {
      await api.POST('/public/signups/confirmation', { body: { signup_id: signupId, token } });
      setState({ kind: 'done' });
    } catch (error) {
      setState(outcome(error));
    }
  };

  const text = 'm-0 text-base leading-relaxed text-text-muted';
  const waiting = state.kind === 'ready' || state.kind === 'busy' || state.kind === 'failed';

  return (
    <div className="relative flex min-h-screen flex-col items-center gap-8 overflow-hidden bg-gradient-dark px-4 py-12 wide:py-20">
      <Rings />
      <span className="on-dark relative">
        <Brand />
      </span>
      <main aria-live="polite" className="relative flex w-full max-w-[560px] flex-col items-start gap-4 rounded-panel bg-surface p-6 text-text shadow-float wide:p-9">
        <ResultIcon name={state.kind === 'done' ? 'check' : waiting ? 'mail' : 'alert'} />
        <h1 className="m-0 text-[28px] font-bold leading-tight tracking-[-0.02em]">{TITLES[state.kind]}</h1>

        {waiting && link !== null ? (
          <>
            <p className={text}>Falta um passo para o cadastro ir para análise da nossa equipe.</p>
            {state.kind === 'failed' ? <ErrorBox title={state.message} /> : null}
            <Button className="h-12 px-6 wide:h-12" busy={state.kind === 'busy'} onClick={() => void confirm(link)}>
              {state.kind === 'busy' ? 'Confirmando…' : 'Confirmar meu e-mail'}
            </Button>
          </>
        ) : null}

        {state.kind === 'done' ? (
          <p className={text}>Nossa equipe vai conferir os dados. Quando a conta for aprovada, você recebe um e-mail com o link para criar a sua senha. Até lá, ainda não é possível entrar.</p>
        ) : null}

        {state.kind === 'expired' && link !== null ? (
          <>
            <p className={text}>O link vale por 24 horas. Peça outro: ele vai para o mesmo e-mail do cadastro.</p>
            <ResendLink api={api} signupId={link.signupId} primary />
          </>
        ) : null}

        {state.kind === 'invalid' ? (
          <>
            <p className={text}>Ele já foi usado, foi trocado por um mais recente ou veio incompleto. Abra o último e-mail que enviamos. Se você já confirmou, é só esperar a análise.</p>
            <a href="/#planos" className="font-medium text-primary underline underline-offset-2">
              Fazer um novo cadastro
            </a>
          </>
        ) : null}

        {state.kind === 'refused' ? <p className={text}>{state.message}</p> : null}
        {state.kind === 'done' ? null : <Support email={supportEmail}>Precisa de ajuda? Escreva para</Support>}
      </main>
    </div>
  );
}
