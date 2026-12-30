import { isApiError, NETWORK_ERROR, waitText } from '@odontoapp/api-client';
import { Button, ErrorBox, Notice } from '@odontoapp/ui';
import { useState } from 'react';
import type { SiteApi } from '../api';

function resendError(error: unknown): string {
  if (!isApiError(error)) {
    return NETWORK_ERROR;
  }

  switch (error.code) {
    case 'TOO_MANY_REQUESTS':
      return `Muitos pedidos seguidos. ${waitText(error.retryAfter)} e tente de novo.`;
    case 'SIGNUP_NOT_FOUND':
      return 'Este cadastro já foi confirmado ou não existe mais. Se você ainda não recebeu o nosso e-mail, faça o cadastro de novo.';
    default:
      return error.detail ?? error.title;
  }
}

/** Asks for another link, always to the e-mail of the request (RN-ASS-021). */
export function ResendLink({ api, signupId, primary = false }: { api: SiteApi; signupId: string; primary?: boolean }) {
  const [state, setState] = useState<'idle' | 'busy' | 'sent' | 'unsent'>('idle');
  const [error, setError] = useState<string | null>(null);

  const resend = async () => {
    setState('busy');
    setError(null);

    try {
      const { data } = await api.POST('/public/signups/confirmation-email', { body: { signup_id: signupId } });
      setState(data?.data.emailed === true ? 'sent' : 'unsent');
    } catch (failure) {
      setState('idle');
      setError(resendError(failure));
    }
  };

  return (
    <div className="flex w-full flex-col items-start gap-3">
      {state === 'sent' ? <Notice tone="success" live>Enviamos outro link. O anterior não vale mais.</Notice> : null}
      {state === 'unsent' ? <ErrorBox title="O e-mail não saiu. Espere alguns minutos e peça outro link." /> : null}
      {error ? <ErrorBox title={error} /> : null}
      <Button variant={primary ? 'primary' : 'secondary'} busy={state === 'busy'} onClick={() => void resend()}>
        {state === 'busy' ? 'Enviando…' : 'Enviar outro link'}
      </Button>
    </div>
  );
}
