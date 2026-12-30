import { isApiError, type AgendaColorName, type Member, type PendingInvitation, type UserKind } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice, Tag, type Tone } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from '@tanstack/react-router';
import { useState, type FormEvent } from 'react';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { fieldErrors, NETWORK_ERROR } from '../forms';
import { AgendaColorField, CroFields, UserAvatar } from './userParts';

const USERS_KEY = ['users'] as const;
const MY_PERMISSIONS_KEY = ['my-permissions'] as const;

type Filter = 'all' | 'professional' | 'collaborator' | 'invitation' | 'removed';

type Row = { type: 'member'; member: Member } | { type: 'invitation'; invitation: PendingInvitation };

function errorText(error: unknown): string {
  return isApiError(error) ? (error.detail ?? error.title) : NETWORK_ERROR;
}

function kindTag(kind: UserKind) {
  return <Tag tone={kind === 'professional' ? 'primary' : 'neutral'}>{kind === 'professional' ? 'Profissional' : 'Colaborador'}</Tag>;
}

function Status({ tone, label, note }: { tone: Tone; label: string; note?: string }) {
  return (
    <span className="flex flex-col items-start gap-0.5">
      <Tag tone={tone}>{label}</Tag>
      {note ? <span className="text-xs text-text-muted">{note}</span> : null}
    </span>
  );
}

const rowClass = 'flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[#EEF2F5] px-5 py-3.5 last:border-b-0';
const actionClass = 'flex flex-wrap gap-2 wide:ml-auto';
const linkButton =
  'inline-flex min-h-11 items-center rounded-control border border-border-input bg-surface px-3.5 text-sm font-medium text-text no-underline hover:bg-background wide:min-h-10';

interface RowActions {
  meId: string;
  canDelete: boolean;
  canInvite: boolean;
  format: (iso: string) => string;
  onRemove: (member: Member) => void;
  onReactivate: (member: Member) => void;
  onResend: (invitation: PendingInvitation) => void;
  onCancel: (invitation: PendingInvitation) => void;
  busy: boolean;
}

function MemberRow({ member, actions }: { member: Member; actions: RowActions }) {
  const removed = member.removed_at !== null;
  const cro = member.cro_number && member.cro_state ? `${member.cro_number}/${member.cro_state}` : '—';

  return (
    <li className={`${rowClass} ${member.titular ? 'bg-[#F7FBFC]' : ''}`}>
      <UserAvatar name={member.name} kind={member.kind} agendaColor={member.agenda_color} />
      <span className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
        <span className="flex flex-wrap items-center gap-1.5">
          <b className={`text-[15px] ${removed ? 'text-text-muted' : ''}`}>{member.name}</b>
          {member.titular ? <Tag tone="primary">Titular da conta</Tag> : null}
        </span>
        <span className="text-[13px] text-text-muted">
          {member.email}
          {member.user_id === actions.meId ? ' · você' : ''}
        </span>
      </span>
      <span className="w-[120px]">{kindTag(member.kind)}</span>
      <span className="w-[100px] text-[13px] text-text-muted">
        <span className="sr-only">CRO/UF: </span>
        {cro}
      </span>
      <span className="w-[150px]">
        {removed ? <Status tone="danger" label="Removido" note={`em ${actions.format(member.removed_at ?? '')}`} /> : <Status tone="success" label="Ativo" />}
      </span>
      <span className={actionClass}>
        <Link to="/configuracoes/usuarios/$userId" params={{ userId: member.user_id }} aria-label={`Abrir ${member.name}`} className={linkButton}>
          Abrir
        </Link>
        {actions.canDelete && member.may_remove ? (
          <Button variant="danger" disabled={actions.busy} aria-label={`Remover ${member.name}`} onClick={() => actions.onRemove(member)}>
            Remover
          </Button>
        ) : null}
        {member.may_reactivate ? (
          <Button variant="secondary" disabled={actions.busy} aria-label={`Reativar ${member.name}`} onClick={() => actions.onReactivate(member)}>
            Reativar
          </Button>
        ) : null}
      </span>
    </li>
  );
}

function InvitationRow({ invitation, actions }: { invitation: PendingInvitation; actions: RowActions }) {
  return (
    <li className={rowClass}>
      <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-[12px] border border-dashed border-[#9AA8B3] bg-surface text-sm font-bold text-text-muted">
        @
      </span>
      <span className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
        <b className="text-[15px] text-text-muted">{invitation.name}</b>
        <span className="text-[13px] text-text-muted">
          {invitation.email} · convidado em {actions.format(invitation.issued_at)}
        </span>
      </span>
      <span className="w-[120px]">{kindTag(invitation.kind)}</span>
      <span className="w-[100px] text-[13px] text-text-muted" aria-hidden="true">
        —
      </span>
      <span className="w-[150px]">
        {invitation.expired ? (
          <Status tone="danger" label="Convite vencido" note={`venceu em ${actions.format(invitation.expires_at)}`} />
        ) : (
          <Status tone="warning" label="Convite pendente" note={`vale até ${actions.format(invitation.expires_at)}`} />
        )}
      </span>
      {actions.canInvite ? (
        <span className={actionClass}>
          <Button variant="secondary" disabled={actions.busy} aria-label={`Reenviar convite de ${invitation.email}`} onClick={() => actions.onResend(invitation)}>
            Reenviar
          </Button>
          <Button variant="danger" disabled={actions.busy} aria-label={`Cancelar convite de ${invitation.email}`} onClick={() => actions.onCancel(invitation)}>
            Cancelar
          </Button>
        </span>
      ) : null}
    </li>
  );
}

const KINDS: { kind: UserKind; label: string; description: string }[] = [
  { kind: 'professional', label: 'Profissional', description: 'Dentista: tem agenda, emite receitas e atestados e pode gerir permissões.' },
  { kind: 'collaborator', label: 'Colaborador', description: 'Recepção, financeiro e outras funções.' },
];

/** POST users/invitations (RN-IAM-010, RN-IAM-013, RN-IAM-016). */
function InviteDialog({ onClose, onSent }: { onClose: () => void; onSent: (email: string, emailed: boolean) => void }) {
  const api = useApi();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [kind, setKind] = useState<UserKind>('collaborator');
  const [color, setColor] = useState<AgendaColorName | null>(null);
  const [croNumber, setCroNumber] = useState('');
  const [croState, setCroState] = useState('');

  const invite = useMutation({
    mutationFn: async () => {
      const professional = kind === 'professional';
      const { data } = await api.POST('/users/invitations', {
        body: {
          name: name.trim(),
          email: email.trim(),
          kind,
          agenda_color: professional ? color : null,
          cro_number: professional && croNumber.trim() !== '' ? croNumber.trim() : null,
          cro_state: professional && croState !== '' ? croState : null,
        },
      });

      return data?.data.emailed !== false;
    },
    onSuccess: (emailed) => onSent(email.trim(), emailed),
  });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    invite.mutate();
  };

  const errors = fieldErrors(invite.error);
  const emailInUse = isApiError(invite.error) && invite.error.code === 'EMAIL_IN_USE';
  const emailError = errors.email ?? (emailInUse ? errorText(invite.error) : undefined);
  const message = !invite.isError || emailInUse ? null : isApiError(invite.error) && invite.error.violations.length > 0 ? 'Corrija os campos indicados.' : errorText(invite.error);

  return (
    <Modal
      title="Convidar usuário"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button type="submit" form="convidar-usuario" busy={invite.isPending}>
            {invite.isPending ? 'Enviando…' : 'Enviar convite'}
          </Button>
        </>
      }
    >
      <form id="convidar-usuario" className="flex flex-col gap-4" onSubmit={submit} noValidate>
        <p className="m-0 text-[13px] text-text-muted">A pessoa recebe um link por e-mail para criar a senha.</p>
        {message ? <ErrorBox title={message} /> : null}
        <Field label="Nome" autoComplete="off" required value={name} onChange={(event) => setName(event.target.value)} error={errors.name} />
        <Field label="E-mail" type="email" autoComplete="off" required value={email} onChange={(event) => setEmail(event.target.value)} error={emailError} />
        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
          <legend className="mb-2 p-0 text-[13px] font-medium">Tipo</legend>
          <div className="grid gap-2.5 wide:grid-cols-2">
            {KINDS.map((option) => (
              <label
                key={option.kind}
                className={`flex cursor-pointer flex-col gap-1 rounded-xl border p-3.5 ${kind === option.kind ? 'border-2 border-primary bg-[#F2F8F9]' : 'border-border'}`}
              >
                <span className="flex items-center justify-between gap-2">
                  <b className="text-[15px]">{option.label}</b>
                  <input type="radio" name="kind" checked={kind === option.kind} onChange={() => setKind(option.kind)} className="size-4 accent-primary" />
                </span>
                <span className="text-[13px] leading-snug text-text-muted">{option.description}</span>
              </label>
            ))}
          </div>
          {errors.kind ? <span className="text-[13px] font-medium text-danger">{errors.kind}</span> : null}
        </fieldset>
        {kind === 'professional' ? (
          <div className="flex flex-col gap-3.5 border-t border-[#EEF2F5] pt-3.5">
            <AgendaColorField value={color} onChange={setColor} error={errors.agenda_color} />
            <CroFields number={croNumber} state={croState} onNumber={setCroNumber} onState={setCroState} errors={errors} />
          </div>
        ) : null}
        <Notice tone="neutral">O link é de uso único e vale por 72 horas. A pessoa começa com todas as permissões; você pode restringir depois.</Notice>
      </form>
    </Modal>
  );
}

const notSentText = (email: string) => `Convite criado, mas o e-mail para ${email} não saiu. Use "Reenviar convite" na lista.`;

/** Usuários (RN-IAM-010, RN-IAM-015, RN-IAM-036): people of the account and open invitations. */
export function UsersPage() {
  const api = useApi();
  const queryClient = useQueryClient();
  const me = useCurrentUser();
  const [filter, setFilter] = useState<Filter>('all');
  const [inviting, setInviting] = useState(false);
  const [removing, setRemoving] = useState<Member | null>(null);
  const [done, setDone] = useState<string | null>(null);
  // The invitation is valid, but its e-mail did not go out (RN-NOT-006).
  const [notSent, setNotSent] = useState<string | null>(null);
  const clearMessages = () => {
    setDone(null);
    setNotSent(null);
  };

  const list = useQuery({
    queryKey: USERS_KEY,
    queryFn: async () => {
      const { data } = await api.GET('/users');

      if (data === undefined) {
        throw new Error('Resposta vazia de /users.');
      }

      return data.data;
    },
  });
  const mine = useQuery({
    queryKey: MY_PERMISSIONS_KEY,
    queryFn: async () => {
      const { data } = await api.GET('/me/permissions');

      if (data === undefined) {
        throw new Error('Resposta vazia de /me/permissions.');
      }

      return data.data;
    },
  });

  const action = useMutation({
    mutationFn: async (run: { call: () => Promise<unknown>; message: string; notSent?: string }) => {
      const result = await run.call();

      return { run, emailed: result !== false };
    },
    onMutate: clearMessages,
    onSuccess: async ({ run, emailed }) => {
      setRemoving(null);
      if (emailed) setDone(run.message);
      else setNotSent(run.notSent ?? null);
      await queryClient.invalidateQueries({ queryKey: USERS_KEY });
    },
    onError: () => setRemoving(null),
  });

  const timeZone = me.data?.timeZone ?? 'America/Sao_Paulo';
  const dateTime = new Intl.DateTimeFormat('pt-BR', { timeZone, dateStyle: 'short', timeStyle: 'short' });
  const clinicName = me.data?.user.clinic.name ?? 'clínica';
  const granted = mine.data ?? [];

  const rowActions: RowActions = {
    meId: me.data?.user.id ?? '',
    canDelete: granted.includes('users.delete'),
    canInvite: granted.includes('users.create'),
    format: (iso) => dateTime.format(new Date(iso)),
    busy: action.isPending,
    onRemove: (member) => setRemoving(member),
    onReactivate: (member) =>
      action.mutate({
        call: () => api.POST('/users/{user}/reactivation', { params: { path: { user: member.user_id } } }),
        message: `${member.name} foi reativado, com as permissões que tinha.`,
      }),
    onResend: (invitation) =>
      action.mutate({
        call: async () => {
          const { data } = await api.POST('/users/invitations/{invitation}/resend', { params: { path: { invitation: invitation.invitation_id } } });

          return data?.data.emailed !== false;
        },
        message: `Convite reenviado para ${invitation.email}. O link anterior deixa de valer.`,
        notSent: notSentText(invitation.email),
      }),
    onCancel: (invitation) =>
      action.mutate({
        call: () => api.DELETE('/users/invitations/{invitation}', { params: { path: { invitation: invitation.invitation_id } } }),
        message: `Convite para ${invitation.email} cancelado. O link deixa de funcionar.`,
      }),
  };

  const members = list.data?.users ?? [];
  const invitations = list.data?.invitations ?? [];
  const active = members.filter((member) => member.removed_at === null);
  const removed = members.filter((member) => member.removed_at !== null);
  const rows: Record<Filter, Row[]> = {
    all: [...active.map((member): Row => ({ type: 'member', member })), ...invitations.map((invitation): Row => ({ type: 'invitation', invitation })), ...removed.map((member): Row => ({ type: 'member', member }))],
    professional: active.filter((member) => member.kind === 'professional').map((member) => ({ type: 'member', member })),
    collaborator: active.filter((member) => member.kind === 'collaborator').map((member) => ({ type: 'member', member })),
    invitation: invitations.map((invitation) => ({ type: 'invitation', invitation })),
    removed: removed.map((member) => ({ type: 'member', member })),
  };
  const filters: { key: Filter; label: string }[] = [
    { key: 'all', label: 'Todos' },
    { key: 'professional', label: 'Profissionais' },
    { key: 'collaborator', label: 'Colaboradores' },
    { key: 'invitation', label: 'Convites' },
    ...(removed.length > 0 ? [{ key: 'removed' as const, label: 'Removidos' }] : []),
  ];

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Usuários</h1>
          <span className="text-sm text-text-muted">Quem acessa a {clinicName} e o que pode fazer</span>
        </div>
        {rowActions.canInvite ? (
          <Button
            onClick={() => {
              clearMessages();
              setInviting(true);
            }}
          >
            Convidar usuário
          </Button>
        ) : null}
      </div>

      {done ? (
        <Notice tone="success" live>
          <span className="flex items-center gap-3">
            <span className="flex-1">{done}</span>
            <button type="button" className="min-h-11 text-[13px] font-medium text-success-strong underline wide:min-h-0" onClick={() => setDone(null)}>
              Fechar
            </button>
          </span>
        </Notice>
      ) : null}
      {notSent !== null ? <ErrorBox title={notSent} /> : null}
      {action.isError ? <ErrorBox title={errorText(action.error)} /> : null}

      <Card aria-labelledby="pessoas-da-conta" className="overflow-hidden">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-4">
          <h2 id="pessoas-da-conta" className="m-0 text-[17px] font-semibold">
            Pessoas da conta
          </h2>
          <div role="group" aria-label="Filtrar usuários" className="flex flex-wrap gap-1 rounded-xl bg-background p-1">
            {filters.map(({ key, label }) => (
              <button
                key={key}
                type="button"
                aria-pressed={filter === key}
                onClick={() => setFilter(key)}
                className={`min-h-11 rounded-[9px] px-3 text-[13px] font-medium wide:min-h-8 ${filter === key ? 'bg-surface text-text shadow-soft' : 'text-text-muted'}`}
              >
                {label} <b>{rows[key].length}</b>
              </button>
            ))}
          </div>
        </div>
        {list.isPending ? (
          <p role="status" className="m-0 px-5 py-4 text-text-muted">
            Carregando usuários…
          </p>
        ) : list.isError ? (
          <div className="p-5">
            <ErrorBox title={errorText(list.error)} />
          </div>
        ) : rows[filter].length === 0 ? (
          <p className="m-0 px-5 py-4 text-sm text-text-muted">Nada nesta lista.</p>
        ) : (
          <ul className="m-0 list-none p-0">
            {rows[filter].map((row) =>
              row.type === 'member' ? (
                <MemberRow key={row.member.user_id} member={row.member} actions={rowActions} />
              ) : (
                <InvitationRow key={row.invitation.invitation_id} invitation={row.invitation} actions={rowActions} />
              ),
            )}
          </ul>
        )}
      </Card>

      <p className="m-0 text-xs leading-normal text-text-muted">
        Remover um usuário encerra as sessões dele na hora. O nome continua em tudo o que ele registrou, e o titular pode reativá-lo depois. O titular da conta não pode ser removido; a troca de titular é feita pelo suporte.
      </p>

      {inviting ? (
        <InviteDialog
          onClose={() => setInviting(false)}
          onSent={(email, emailed) => {
            setInviting(false);
            setFilter('all');
            if (emailed) setDone(`Convite enviado para ${email}. O link vale por 72 horas.`);
            else setNotSent(notSentText(email));
            void queryClient.invalidateQueries({ queryKey: USERS_KEY });
          }}
        />
      ) : null}

      {removing ? (
        <Modal
          alert
          title={`Remover ${removing.name}?`}
          onClose={() => setRemoving(null)}
          actions={
            <>
              <Button variant="secondary" onClick={() => setRemoving(null)}>
                Cancelar
              </Button>
              <Button
                variant="danger"
                busy={action.isPending}
                onClick={() =>
                  action.mutate({
                    call: () => api.DELETE('/users/{user}', { params: { path: { user: removing.user_id } } }),
                    message: `${removing.name} foi removido. As sessões dele foram encerradas.`,
                  })
                }
              >
                Remover
              </Button>
            </>
          }
        >
          <p className="m-0 text-sm leading-normal">
            O acesso termina agora e as sessões abertas são encerradas. O nome continua em tudo o que a pessoa registrou, e o e-mail fica reservado. O titular pode reativar o usuário depois, com as mesmas permissões.
          </p>
        </Modal>
      ) : null}
    </>
  );
}
