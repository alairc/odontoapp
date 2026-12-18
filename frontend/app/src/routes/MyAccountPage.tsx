import { isApiError, type CurrentUser } from '@odontoapp/api-client';
import { agendaAvatar, agendaColors, Button, Card, ErrorBox, Field, Notice, Tag } from '@odontoapp/ui';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Link } from '@tanstack/react-router';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useApi } from '../api';
import { initials, useCurrentUser } from '../currentUser';
import { fieldErrors, NETWORK_ERROR } from '../forms';

export const MY_ACCOUNT_PATH = '/minha-conta' as const;

function Avatar({ user }: { user: CurrentUser }) {
  const avatar = user.kind === 'professional' && user.agenda_color ? agendaAvatar(user.agenda_color) : null;
  const style = avatar === null ? undefined : avatar.kind === 'fill' ? { background: avatar.hex, color: '#FFFFFF' } : { border: `3px solid ${avatar.hex}` };

  return (
    <span aria-hidden="true" style={style} className="flex size-16 shrink-0 items-center justify-center rounded-[18px] bg-primary-soft text-xl font-bold text-primary-strong">
      {initials(user.name)}
    </span>
  );
}

function SectionHead({ id, title, lead }: { id: string; title: string; lead: string }) {
  return (
    <div className="flex flex-col gap-0.5">
      <h2 id={id} className="m-0 text-lg font-semibold tracking-[-0.01em]">
        {title}
      </h2>
      <span className="text-[13px] leading-normal text-text-muted">{lead}</span>
    </div>
  );
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <dt className="text-xs text-text-muted">{term}</dt>
      <dd className="m-0 flex items-center gap-2 text-sm font-medium">{children}</dd>
    </div>
  );
}

/** Own data, read only (RN-IAM-031: the e-mail does not change in v1). */
function Identity({ user, canEdit }: { user: CurrentUser; canEdit: boolean }) {
  const professional = user.kind === 'professional';
  const color = professional && user.agenda_color ? agendaColors[user.agenda_color] : null;

  return (
    <Card aria-labelledby="minha-conta-dados" className="flex flex-wrap items-center gap-x-5 gap-y-4 px-6 py-5">
      <Avatar user={user} />
      <div className="flex min-w-0 flex-[1_1_260px] flex-col gap-1.5">
        <div className="flex flex-wrap items-center gap-2">
          <h2 id="minha-conta-dados" className="m-0 text-[22px] font-bold">
            {user.name}
          </h2>
          {user.titular ? <Tag tone="primary">Titular da conta</Tag> : null}
          <Tag tone={professional ? 'primary' : 'neutral'}>{professional ? 'Profissional' : 'Colaborador'}</Tag>
        </div>
        <span className="text-sm text-text-muted">
          {user.email} · {user.clinic.name}
        </span>
      </div>
      {professional ? (
        <dl className="m-0 flex flex-wrap gap-6">
          <Fact term="CRO/UF">{user.cro ? `CRO-${user.cro.state} ${user.cro.number}` : 'Não informado'}</Fact>
          <Fact term="Cor na agenda">
            {color ? (
              <>
                <span aria-hidden="true" className="size-3.5 rounded-[4px]" style={{ background: color.hex }} />
                {color.label}
              </>
            ) : (
              'Não definida'
            )}
          </Fact>
        </dl>
      ) : null}
      {canEdit ? (
        <Link
          to="/configuracoes/usuarios/$userId"
          params={{ userId: user.id }}
          aria-label="Editar seus dados"
          className="inline-flex min-h-11 items-center rounded-control border border-border-input bg-surface px-3.5 text-sm font-medium text-text no-underline hover:bg-background wide:min-h-[38px]"
        >
          Editar
        </Link>
      ) : null}
      <p className="m-0 w-full border-t border-border pt-3.5 text-xs leading-normal text-text-muted">
        Nome, cor e CRO são editados na tela do usuário, por quem tem a permissão "Editar dados de usuários". Na v1, o e-mail de acesso não muda.
      </p>
    </Card>
  );
}

/** PUT me/password (RN-IAM-018): the other sessions end; this one stays open. */
function ChangePassword() {
  const api = useApi();
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [show, setShow] = useState(false);

  const change = useMutation({
    mutationFn: async () => {
      await api.PUT('/me/password', { body: { current_password: current, password, password_confirmation: confirmation } });
    },
    onSuccess: () => {
      setCurrent('');
      setPassword('');
      setConfirmation('');
      setShow(false);
    },
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    change.mutate();
  };

  const errors = fieldErrors(change.error);
  const violations = isApiError(change.error) ? change.error.violations : [];
  const failure = !change.isError
    ? null
    : !isApiError(change.error)
      ? { title: NETWORK_ERROR, messages: [] }
      : violations.length > 0
        ? {
            title: violations.length === 1 ? 'Não foi possível trocar a senha. Corrija 1 campo:' : `Não foi possível trocar a senha. Corrija ${String(new Set(violations.map((v) => v.field)).size)} campos:`,
            messages: violations.map((violation) => violation.message),
          }
        : { title: change.error.detail ?? change.error.title, messages: [] };

  return (
    <Card aria-labelledby="minha-conta-senha" className="flex flex-[1_1_420px] flex-col gap-4 px-[22px] py-5">
      <SectionHead
        id="minha-conta-senha"
        title="Trocar senha"
        lead="Ao trocar a senha, você sai de todos os outros computadores e celulares. Esta sessão continua aberta."
      />

      {change.isSuccess ? (
        <>
          <Notice tone="success" live>
            <b className="block text-[15px]">Senha trocada</b>
            As outras sessões do seu usuário foram encerradas.
          </Notice>
          <Button variant="secondary" className="self-start" onClick={() => change.reset()}>
            Trocar de novo
          </Button>
        </>
      ) : (
        <>
          {failure ? <ErrorBox title={failure.title} messages={failure.messages} /> : null}
          <form className="flex flex-col gap-3.5" onSubmit={submit} noValidate>
            <Field
              label="Senha atual"
              type="password"
              autoComplete="current-password"
              required
              value={current}
              onChange={(event) => setCurrent(event.target.value)}
              error={errors.current_password}
            />
            <Field
              label="Nova senha"
              type={show ? 'text' : 'password'}
              autoComplete="new-password"
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              hint="Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas."
              error={errors.password}
              trailing={
                <button
                  type="button"
                  className="min-w-11 border-l border-border px-3.5 text-[13px] font-semibold text-primary"
                  aria-label={show ? 'Ocultar senhas novas' : 'Mostrar senhas novas'}
                  onClick={() => setShow(!show)}
                >
                  {show ? 'Ocultar' : 'Mostrar'}
                </button>
              }
            />
            <Field
              label="Confirmar nova senha"
              type={show ? 'text' : 'password'}
              autoComplete="new-password"
              required
              value={confirmation}
              onChange={(event) => setConfirmation(event.target.value)}
              error={errors.password_confirmation}
            />
            <div className="flex justify-end">
              <Button type="submit" busy={change.isPending}>
                {change.isPending ? 'Trocando…' : 'Trocar senha'}
              </Button>
            </div>
          </form>
        </>
      )}
    </Card>
  );
}

/** Rules of every user: lock of the login (RN-IAM-017) and idle session (RN-IAM-018). */
function Security() {
  return (
    <Card aria-labelledby="minha-conta-seguranca" className="flex flex-[1_1_420px] flex-col gap-4 px-[22px] py-5">
      <SectionHead id="minha-conta-seguranca" title="Segurança" lead="Regras que valem para todos os usuários." />
      <ul className="m-0 flex list-none flex-wrap gap-2.5 p-0">
        <li className="flex-[1_1_220px] rounded-xl bg-background px-3.5 py-3 text-[13px] leading-normal text-text-muted">
          A sessão termina depois de <b className="text-text">4 horas sem uso</b>.
        </li>
        <li className="flex-[1_1_220px] rounded-xl bg-background px-3.5 py-3 text-[13px] leading-normal text-text-muted">
          Depois de <b className="text-text">5 senhas erradas em 1 minuto</b>, o login fica bloqueado por um tempo.
        </li>
      </ul>
    </Card>
  );
}

/** Minha conta: own data and password change (RN-IAM-018, RN-IAM-031). */
export function MyAccountPage() {
  const api = useApi();
  const me = useCurrentUser();
  const mine = useQuery({
    queryKey: ['my-permissions'],
    queryFn: async () => {
      const { data } = await api.GET('/me/permissions');

      if (data === undefined) {
        throw new Error('Resposta vazia de /me/permissions.');
      }

      return data.data;
    },
  });
  const canEdit = mine.data?.includes('users.edit') === true && mine.data.includes('users.view');

  return (
    <>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Minha conta</h1>
        <span className="text-sm text-text-muted">Seus dados de acesso nesta clínica.</span>
      </div>
      {me.data ? <Identity user={me.data.user} canEdit={canEdit} /> : null}
      <div className="flex flex-wrap items-start gap-6">
        <ChangePassword />
        <Security />
      </div>
    </>
  );
}
