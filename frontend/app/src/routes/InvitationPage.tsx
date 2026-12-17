import { isApiError, type InvitationView } from '@odontoapp/api-client';
import { Button, ErrorBox, Field } from '@odontoapp/ui';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Link, useParams } from '@tanstack/react-router';
import { useState, type FormEvent } from 'react';
import { useApi } from '../api';
import { roleLabel } from '../currentUser';
import { fieldErrors, NETWORK_ERROR } from '../forms';
import { LOGIN_PATH } from '../session';
import { PublicCard, PublicShell, PublicTitle } from './PublicShell';

export const INVITATION_PATH = '/convite/$token' as const;

const UNUSABLE = new Set(['INVITATION_NOT_FOUND', 'INVITATION_EXPIRED', 'INVITATION_REVOKED', 'INVITATION_ALREADY_USED']);

/** Code of an invitation that can no longer be used, if that is the error. */
function unusableCode(error: unknown): string | null {
  return isApiError(error) && UNUSABLE.has(error.code) ? error.code : null;
}

/** The deadline in the browser's time zone; the clinic's is not known before the login. */
const deadline = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' });

const linkButton =
  'flex h-12 items-center justify-center rounded-control px-4 text-[15px] font-semibold no-underline';

function Unusable({ code }: { code: string }) {
  if (code === 'INVITATION_ALREADY_USED') {
    return (
      <PublicCard>
        <PublicTitle lead="Entre com o seu e-mail e a senha que você criou.">Este convite já foi usado</PublicTitle>
        <Link to={LOGIN_PATH} className={`${linkButton} bg-primary text-surface hover:bg-primary-strong`}>
          Ir para o login
        </Link>
      </PublicCard>
    );
  }

  return (
    <PublicCard>
      <PublicTitle lead="O link já foi usado, foi cancelado ou passou do prazo de 72 horas. Peça um novo convite a quem convidou você.">
        Este convite não vale mais
      </PublicTitle>
      <Link to={LOGIN_PATH} className={`${linkButton} border border-border-input bg-surface text-text hover:bg-background`}>
        Já tenho acesso: entrar
      </Link>
    </PublicCard>
  );
}

function Created({ invitation }: { invitation: InvitationView }) {
  const firstName = invitation.name.split(/\s+/).find((word) => !/^(dra?|sr|sra)\.?$/i.test(word)) ?? invitation.name;

  return (
    <PublicCard>
      <div role="status" className="flex flex-col gap-4">
        <PublicTitle lead={`Pronto, ${firstName}. Entre com ${invitation.email} e a senha que você acabou de criar.`}>Acesso criado</PublicTitle>
        <Link to={LOGIN_PATH} className={`${linkButton} bg-primary text-surface hover:bg-primary-strong`}>
          Ir para o login
        </Link>
      </div>
    </PublicCard>
  );
}

function AcceptForm({ token, invitation }: { token: string; invitation: InvitationView }) {
  const api = useApi();
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');

  const accept = useMutation({
    mutationFn: async () => {
      await api.prepareSession();
      await api.POST('/invitations/accept', { body: { token, password, password_confirmation: confirmation } });
    },
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    accept.mutate();
  };

  const gone = unusableCode(accept.error);

  if (gone !== null) {
    return <Unusable code={gone} />;
  }

  if (accept.isSuccess) {
    return <Created invitation={invitation} />;
  }

  const errors = fieldErrors(accept.error);
  const message = !accept.isError
    ? null
    : !isApiError(accept.error)
      ? NETWORK_ERROR
      : accept.error.violations.length > 0
        ? 'Corrija os campos indicados.'
        : (accept.error.detail ?? accept.error.title);

  return (
    <PublicCard>
      <PublicTitle
        lead={
          <>
            Você entra como <b className="text-text">{roleLabel(invitation)}</b>. Crie sua senha para entrar.
          </>
        }
      >
        Você foi convidado para a {invitation.clinic_name}
      </PublicTitle>

      {message ? <ErrorBox title={message} /> : null}

      <form className="flex flex-col gap-4" onSubmit={submit} noValidate>
        <Field label="Seu nome" value={invitation.name} readOnly autoComplete="name" />
        <Field label="E-mail de acesso" type="email" value={invitation.email} readOnly autoComplete="username" />
        <Field
          label="Senha"
          type="password"
          autoComplete="new-password"
          required
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          hint="Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas."
          error={errors.password}
        />
        <Field
          label="Confirme a senha"
          type="password"
          autoComplete="new-password"
          required
          value={confirmation}
          onChange={(event) => setConfirmation(event.target.value)}
          error={errors.password_confirmation}
        />
        <Button type="submit" busy={accept.isPending} className="h-12 w-full text-[15px] wide:h-12">
          {accept.isPending ? 'Criando acesso…' : 'Criar acesso'}
        </Button>
      </form>

      <p className="m-0 text-center text-xs text-text-muted">
        Este link é de uso único e vale até {deadline.format(new Date(invitation.expires_at))}.
      </p>
    </PublicCard>
  );
}

/** Invitation acceptance (RN-IAM-010, RN-IAM-012): the link of the e-mail opens /convite/{token}. */
export function InvitationPage() {
  const api = useApi();
  const { token } = useParams({ from: INVITATION_PATH });

  const invitation = useQuery({
    queryKey: ['invitation', token],
    queryFn: async () => {
      await api.prepareSession();
      const { data } = await api.POST('/invitations/inspect', { body: { token } });

      if (data === undefined) {
        throw new Error('Resposta vazia de /invitations/inspect.');
      }

      return data.data;
    },
    staleTime: Infinity,
  });

  const gone = unusableCode(invitation.error);

  return (
    <PublicShell>
      {invitation.isPending ? (
        <PublicCard>
          <p role="status" className="m-0 text-text-muted">
            Carregando convite…
          </p>
        </PublicCard>
      ) : gone !== null ? (
        <Unusable code={gone} />
      ) : invitation.isError ? (
        <PublicCard>
          <ErrorBox title={isApiError(invitation.error) ? (invitation.error.detail ?? invitation.error.title) : NETWORK_ERROR} />
        </PublicCard>
      ) : (
        <AcceptForm token={token} invitation={invitation.data} />
      )}
    </PublicShell>
  );
}
