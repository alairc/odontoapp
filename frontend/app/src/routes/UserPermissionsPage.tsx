import { isApiError, type AgendaColorName, type Member, type PermissionArea, type UserKind, type UserPermissions } from '@odontoapp/api-client';
import { agendaAvatar, agendaColors, Button, Card, ErrorBox, Field, Notice, SaveBar, Tag, type SaveState } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from '@tanstack/react-router';
import { useId, useState, type ReactNode } from 'react';
import { useApi, type AppApi } from '../api';
import { UF_CODES } from '../brazil';
import { CURRENT_USER_KEY, initials, roleLabel, useCurrentUser } from '../currentUser';
import { fieldErrors, NETWORK_ERROR } from '../forms';

/** Child path under /configuracoes: the screen of one user (RN-IAM-022 to 024, RN-IAM-016). */
export const USER_PERMISSIONS_PATH = '/usuarios/$userId' as const;

const USERS_KEY = ['users'] as const;
const CATALOG_KEY = ['permission-catalog'] as const;
const MY_PERMISSIONS_KEY = ['my-permissions'] as const;
const userPermissionsKey = (userId: string) => ['user-permissions', userId] as const;

const KINDS: { value: UserKind; label: string }[] = [
  { value: 'professional', label: 'Profissional' },
  { value: 'collaborator', label: 'Colaborador' },
];

async function required<T>(call: Promise<{ data?: T }>, what: string): Promise<T> {
  const { data } = await call;

  if (data === undefined) {
    throw new Error(`Resposta vazia de ${what}.`);
  }

  return data;
}

function useScreenData(api: AppApi, userId: string) {
  const users = useQuery({ queryKey: USERS_KEY, queryFn: async () => (await required(api.GET('/users'), '/users')).data });
  const catalog = useQuery({
    queryKey: CATALOG_KEY,
    queryFn: async () => (await required(api.GET('/permissions'), '/permissions')).data,
    staleTime: Infinity,
  });
  const permissions = useQuery({
    queryKey: userPermissionsKey(userId),
    queryFn: async () =>
      (await required(api.GET('/users/{user}/permissions', { params: { path: { user: userId } } }), '/users/{user}/permissions')).data,
  });
  const mine = useQuery({
    queryKey: MY_PERMISSIONS_KEY,
    queryFn: async () => (await required(api.GET('/me/permissions'), '/me/permissions')).data,
  });

  return { users, catalog, permissions, mine };
}

/** The values the form edits, as the server has them. */
interface Draft {
  granted: ReadonlySet<string>;
  kind: UserKind;
  name: string;
  color: AgendaColorName | null;
  croNumber: string;
  croState: string;
}

function draftOf(member: Member, permissions: UserPermissions): Draft {
  return {
    granted: new Set(permissions.permissions),
    kind: member.kind,
    name: member.name,
    color: member.agenda_color,
    croNumber: member.cro_number ?? '',
    croState: member.cro_state ?? '',
  };
}

function changesBetween(saved: Draft, draft: Draft, keys: readonly string[]): number {
  const permissions = keys.filter((key) => saved.granted.has(key) !== draft.granted.has(key)).length;
  const fields = [
    saved.kind !== draft.kind,
    saved.name !== draft.name,
    saved.color !== draft.color,
    saved.croNumber !== draft.croNumber || saved.croState !== draft.croState,
  ].filter(Boolean).length;

  return permissions + fields;
}

function Switch({ label, permissionKey, on, locked, onToggle }: { label: string; permissionKey: string; on: boolean; locked: boolean; onToggle: () => void }) {
  const track = on ? (locked ? 'bg-[#7FB3BD]' : 'bg-primary') : locked ? 'bg-[#C9D3DA]' : 'bg-[#7D8FA0]';

  return (
    <button
      type="button"
      role="switch"
      aria-checked={on}
      aria-disabled={locked || undefined}
      onClick={locked ? undefined : onToggle}
      className={`flex min-h-12 w-full items-center gap-3 border-t border-[#F0F3F5] py-1.5 text-left ${locked ? 'cursor-default' : 'cursor-pointer'}`}
    >
      <span className="flex flex-1 flex-col gap-px">
        <span className="text-sm text-text">{label}</span>
        <span className="text-[11.5px] text-text-muted">{permissionKey}</span>
      </span>
      <span aria-hidden="true" className={`relative h-[22px] w-10 shrink-0 rounded-full transition-colors motion-reduce:transition-none ${track}`}>
        <i
          className={`absolute left-[3px] top-[3px] size-4 rounded-full bg-surface shadow-[0_1px_2px_rgba(0,0,0,.25)] transition-transform motion-reduce:transition-none ${on ? 'translate-x-[18px]' : ''}`}
        />
      </span>
    </button>
  );
}

function AreaGroup({ area, granted, locked, onSet }: { area: PermissionArea; granted: ReadonlySet<string>; locked: boolean; onSet: (keys: string[], on: boolean) => void }) {
  const keys = area.permissions.map((permission) => permission.key);
  const count = keys.filter((key) => granted.has(key)).length;
  const full = count === keys.length;

  return (
    <div role="group" aria-label={area.area} className="flex min-w-0 flex-col gap-1 rounded-[12px] border border-border px-4 pb-2 pt-3.5">
      <div className="flex items-center justify-between gap-2">
        <span className="flex items-center gap-2">
          <b className="text-[15px]">{area.area}</b>
          <Tag tone={full ? 'primary' : count === 0 ? 'danger' : 'warning'}>
            {count} de {keys.length}
          </Tag>
        </span>
        {locked ? null : (
          <button
            type="button"
            aria-label={`${full ? 'Desmarcar todas' : 'Marcar todas'} de ${area.area}`}
            className="min-h-11 text-[12.5px] font-medium text-primary wide:min-h-0"
            onClick={() => onSet(keys, !full)}
          >
            {full ? 'Desmarcar todas' : 'Marcar todas'}
          </button>
        )}
      </div>
      {area.permissions.map((permission) => (
        <Switch
          key={permission.key}
          label={permission.description}
          permissionKey={permission.key}
          on={granted.has(permission.key)}
          locked={locked}
          onToggle={() => onSet([permission.key], !granted.has(permission.key))}
        />
      ))}
    </div>
  );
}

function Avatar({ member }: { member: Member }) {
  const avatar = member.kind === 'professional' && member.agenda_color ? agendaAvatar(member.agenda_color) : null;
  const style = avatar === null ? undefined : avatar.kind === 'fill' ? { background: avatar.hex, color: '#FFFFFF' } : { border: `3px solid ${avatar.hex}` };

  return (
    <span aria-hidden="true" style={style} className="flex size-14 shrink-0 items-center justify-center rounded-[16px] bg-primary-soft text-lg font-bold text-primary-strong">
      {initials(member.name)}
    </span>
  );
}

function SelectField({ label, value, onChange, disabled, error, children }: { label: string; value: string; onChange: (value: string) => void; disabled?: boolean; error?: string | undefined; children: ReactNode }) {
  const id = useId();

  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-[13px] font-medium text-text">
        {label}
      </label>
      <select
        id={id}
        value={value}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        onChange={(event) => onChange(event.target.value)}
        className={`h-11 w-full rounded-control border bg-surface px-2.5 text-[15px] text-text disabled:bg-background disabled:text-text-muted wide:h-10 ${error ? 'border-danger' : 'border-border-input'}`}
      >
        {children}
      </select>
      {error ? (
        <span id={`${id}-error`} className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : null}
    </div>
  );
}

interface FormProps {
  member: Member;
  permissions: UserPermissions;
  catalog: PermissionArea[];
  canEditProfile: boolean;
  justSaved: boolean;
  onSaved: () => Promise<void>;
}

function UserForm({ member, permissions, catalog, canEditProfile, justSaved, onSaved }: FormProps) {
  const api = useApi();
  const saved = draftOf(member, permissions);
  const [draft, setDraft] = useState<Draft>(saved);
  const keys = catalog.flatMap((area) => area.permissions.map((permission) => permission.key));
  const lockedPermissions = permissions.titular || !permissions.may_change_permissions;
  const kindChanged = draft.kind !== saved.kind;
  const professionalFieldsEditable = canEditProfile || (kindChanged && draft.kind === 'professional');
  const editable = !lockedPermissions || permissions.may_change_kind || canEditProfile;
  const changes = changesBetween(saved, draft, keys);

  const save = useMutation({
    mutationFn: async () => {
      const path = { params: { path: { user: member.user_id } } };
      const professional = draft.kind === 'professional';
      const professionalData = {
        agenda_color: professional ? draft.color : null,
        cro_number: professional && draft.croNumber !== '' ? draft.croNumber : null,
        cro_state: professional && draft.croState !== '' ? draft.croState : null,
      };
      const professionalChanged = draft.color !== saved.color || draft.croNumber !== saved.croNumber || draft.croState !== saved.croState;

      if (kindChanged) {
        await api.PUT('/users/{user}/kind', { ...path, body: professional ? { kind: draft.kind, ...professionalData } : { kind: draft.kind } });
      }

      if (draft.name !== saved.name || (!kindChanged && professionalChanged)) {
        await api.PUT('/users/{user}/profile', { ...path, body: { name: draft.name, ...(professional ? professionalData : {}) } });
      }

      if (keys.some((key) => saved.granted.has(key) !== draft.granted.has(key))) {
        await api.PUT('/users/{user}/permissions', { ...path, body: { permissions: keys.filter((key) => draft.granted.has(key)) } });
      }
    },
    onSuccess: onSaved,
  });

  const errors = fieldErrors(save.error);
  const failure = !save.isError
    ? null
    : !isApiError(save.error)
      ? { title: NETWORK_ERROR, messages: [] }
      : save.error.violations.length > 0
        ? {
            title: 'Corrija os campos indicados.',
            messages: save.error.violations.filter((violation) => violation.field.startsWith('permissions')).map((violation) => violation.message),
          }
        : { title: save.error.detail ?? save.error.title, messages: [] };

  const setPermissions = (changed: string[], on: boolean) => {
    const granted = new Set(draft.granted);

    for (const key of changed) {
      if (on) {
        granted.add(key);
      } else {
        granted.delete(key);
      }
    }

    setDraft({ ...draft, granted });
  };

  const total = keys.length;
  const on = keys.filter((key) => draft.granted.has(key)).length;
  const state: SaveState = !editable ? 'readonly' : changes > 0 ? 'dirty' : justSaved ? 'saved' : 'idle';
  const message = {
    readonly: permissions.titular ? 'As permissões do titular não mudam.' : 'Só consulta: você não gere este usuário.',
    dirty: changes === 1 ? '1 alteração não salva' : `${changes} alterações não salvas`,
    saved: 'Alterações salvas. Já valem, sem novo login.',
    idle: 'Nenhuma alteração.',
  }[state];
  const colorLabel = draft.color ? agendaColors[draft.color].label : 'Nenhuma cor escolhida';

  return (
    <>
      <div className="flex flex-wrap items-start gap-6">
        <Card aria-labelledby="h-perm" className="min-w-0 flex-[3_1_560px] overflow-hidden">
          <div className="flex flex-col gap-2.5 border-b border-[#EEF2F5] px-5 py-[18px]">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="h-perm" className="m-0 text-[19px] font-semibold">
                Permissões
              </h2>
              <b className="text-[15px] text-primary-strong">{permissions.titular ? `Todas as ${total}, sempre` : `${on} de ${total} concedidas`}</b>
            </div>
            <span aria-hidden="true" className="block h-2 overflow-hidden rounded-full bg-border">
              <i className="block h-full rounded-full bg-primary" style={{ width: `${total === 0 ? 0 : (on / total) * 100}%` }} />
            </span>
            <span className="text-[13px] text-text-muted">Todo usuário novo começa com todas. A mudança vale na hora, sem novo login, e fica registrada.</span>
          </div>
          <div className="grid grid-cols-[repeat(auto-fill,minmax(min(300px,100%),1fr))] gap-4 px-5 py-5">
            {catalog.map((area) => (
              <AreaGroup key={area.area} area={area} granted={draft.granted} locked={lockedPermissions} onSet={setPermissions} />
            ))}
          </div>
        </Card>

        <Card aria-labelledby="h-dados" className="flex min-w-0 flex-[2_1_340px] flex-col gap-4 px-5 py-5">
          <h2 id="h-dados" className="m-0 text-[19px] font-semibold">
            Dados
          </h2>
          <Field label="Nome" value={draft.name} readOnly={!canEditProfile} onChange={(event) => setDraft({ ...draft, name: event.target.value })} error={errors.name} />
          <Field label="E-mail de acesso" type="email" value={member.email} readOnly hint="O e-mail não muda na v1." />

          <fieldset disabled={!permissions.may_change_kind} className="m-0 flex flex-col gap-2 border-0 p-0">
            <legend className="mb-2 p-0 text-[13px] font-medium">Tipo</legend>
            <div className="flex gap-2">
              {KINDS.map((option) => (
                <label
                  key={option.value}
                  className={`flex h-11 flex-1 items-center gap-2 rounded-[10px] px-3 text-sm font-medium ${
                    draft.kind === option.value ? 'border-2 border-primary bg-[#F2F8F9]' : 'border border-border bg-surface'
                  } ${permissions.may_change_kind ? 'cursor-pointer' : 'text-text-muted'}`}
                >
                  <input
                    type="radio"
                    name="kind"
                    value={option.value}
                    checked={draft.kind === option.value}
                    onChange={() => setDraft({ ...draft, kind: option.value })}
                    className="size-[18px] accent-primary"
                  />
                  {option.label}
                </label>
              ))}
            </div>
            {errors.kind ? <span className="text-[13px] font-medium text-danger">{errors.kind}</span> : null}
            <span className="text-xs leading-snug text-text-muted">
              {permissions.may_change_kind
                ? 'O tipo diz o que a pessoa é: Profissional tem agenda e emite documentos clínicos.'
                : 'Você não muda o tipo deste usuário: o de um Profissional só o titular muda.'}
            </span>
          </fieldset>

          {draft.kind === 'professional' ? (
            <div className="flex flex-col gap-3.5 border-t border-[#EEF2F5] pt-3.5">
              <fieldset disabled={!professionalFieldsEditable} className="m-0 flex flex-col gap-2 border-0 p-0">
                <legend className="mb-2 p-0 text-[13px] font-medium">Cor na agenda</legend>
                <div className="flex flex-wrap gap-2">
                  {(Object.keys(agendaColors) as AgendaColorName[]).map((color) => (
                    <input
                      key={color}
                      type="radio"
                      name="agenda_color"
                      aria-label={agendaColors[color].label}
                      checked={draft.color === color}
                      onChange={() => setDraft({ ...draft, color })}
                      style={{ background: agendaColors[color].hex }}
                      className="size-11 cursor-pointer appearance-none rounded-full border-[3px] border-surface shadow-[0_0_0_1px_#D9E1E6] checked:border-text disabled:cursor-default wide:size-10"
                    />
                  ))}
                </div>
                <span className="text-xs text-text-muted">{colorLabel} · as 6 cores vêm do sistema atual</span>
                {errors.agenda_color ? <span className="text-[13px] font-medium text-danger">{errors.agenda_color}</span> : null}
              </fieldset>
              <div className="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-3">
                <Field
                  label="CRO"
                  inputMode="numeric"
                  value={draft.croNumber}
                  readOnly={!professionalFieldsEditable}
                  onChange={(event) => setDraft({ ...draft, croNumber: event.target.value })}
                  error={errors.cro_number}
                />
                <SelectField label="UF" value={draft.croState} disabled={!professionalFieldsEditable} onChange={(croState) => setDraft({ ...draft, croState })} error={errors.cro_state}>
                  <option value="">—</option>
                  {UF_CODES.map((uf) => (
                    <option key={uf} value={uf}>
                      {uf}
                    </option>
                  ))}
                </SelectField>
              </div>
              <span className="text-xs leading-snug text-text-muted">Sem CRO/UF o profissional não emite receita nem atestado. O número sai impresso nos documentos.</span>
            </div>
          ) : null}
        </Card>
      </div>

      {failure ? <ErrorBox title={failure.title} messages={failure.messages} /> : null}

      <SaveBar state={state} message={message}>
        {state === 'dirty' ? (
          <Button
            variant="secondary"
            onClick={() => {
              setDraft(saved);
              save.reset();
            }}
          >
            Descartar
          </Button>
        ) : null}
        {editable ? (
          <Button disabled={changes === 0} busy={save.isPending} onClick={() => save.mutate()}>
            Salvar alterações
          </Button>
        ) : null}
      </SaveBar>
    </>
  );
}

function Header({ member, members, timeZone }: { member: Member; members: Member[]; timeZone: string }) {
  const navigate = useNavigate();
  const joined = new Intl.DateTimeFormat('pt-BR', { timeZone, dateStyle: 'short' }).format(new Date(member.joined_at));

  return (
    <Card className="flex flex-wrap items-center gap-4 px-6 py-5">
      <Avatar member={member} />
      <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-1">
        <div className="flex flex-wrap items-center gap-2.5">
          <h1 className="m-0 text-[28px] font-bold leading-tight tracking-[-0.02em]">{member.name}</h1>
          <Tag tone={member.kind === 'professional' || member.titular ? 'primary' : 'neutral'}>{roleLabel(member)}</Tag>
          {member.removed_at ? <Tag tone="danger">Removido</Tag> : null}
        </div>
        <span className="text-sm text-text-muted">
          {member.email} · entrou em {joined}
        </span>
      </div>
      <div className="w-full wide:w-[220px]">
        <SelectField
          label="Ver outro usuário"
          value={member.user_id}
          onChange={(userId) => void navigate({ to: '/configuracoes/usuarios/$userId', params: { userId } })}
        >
          {members.map((other) => (
            <option key={other.user_id} value={other.user_id}>
              {other.name}
              {other.removed_at ? ' (removido)' : ''}
            </option>
          ))}
        </SelectField>
      </div>
    </Card>
  );
}

function Screen({ userId }: { userId: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const me = useCurrentUser();
  const { users, catalog, permissions, mine } = useScreenData(api, userId);
  const [version, setVersion] = useState(0);
  const [justSaved, setJustSaved] = useState(false);

  const failed = [users, catalog, permissions, mine].find((query) => query.isError)?.error;

  if (failed) {
    const notFound = isApiError(failed) && failed.code === 'USER_NOT_FOUND';

    return (
      <Card className="flex flex-col gap-3 p-6">
        <h1 className="m-0 text-[28px] font-bold">{notFound ? 'Usuário não encontrado' : 'Não foi possível abrir este usuário'}</h1>
        {notFound ? <p className="m-0 text-text-muted">O usuário não existe ou não é desta clínica.</p> : <ErrorBox title={isApiError(failed) ? (failed.detail ?? failed.title) : NETWORK_ERROR} />}
      </Card>
    );
  }

  if (!users.data || !catalog.data || !permissions.data || !mine.data || !me.data) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando…
      </p>
    );
  }

  const member = users.data.users.find((candidate) => candidate.user_id === userId);

  if (member === undefined) {
    return (
      <Card className="flex flex-col gap-3 p-6">
        <h1 className="m-0 text-[28px] font-bold">Usuário não encontrado</h1>
        <p className="m-0 text-text-muted">O usuário não existe ou não é desta clínica.</p>
      </Card>
    );
  }

  const removedOn = member.removed_at ? new Intl.DateTimeFormat('pt-BR', { timeZone: me.data.timeZone, dateStyle: 'short' }).format(new Date(member.removed_at)) : null;

  const onSaved = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: USERS_KEY }),
      queryClient.invalidateQueries({ queryKey: userPermissionsKey(userId) }),
      queryClient.invalidateQueries({ queryKey: MY_PERMISSIONS_KEY }),
      queryClient.invalidateQueries({ queryKey: CURRENT_USER_KEY }),
    ]);
    setVersion((current) => current + 1);
    setJustSaved(true);
  };

  return (
    <>
      <Header member={member} members={users.data.users} timeZone={me.data.timeZone} />

      {permissions.data.titular ? (
        <Notice>Este é o titular da conta: tem todas as permissões, sempre, e ninguém pode retirá-las, nem ele mesmo. A troca de titular é feita pelo suporte.</Notice>
      ) : !permissions.data.may_change_permissions ? (
        <Notice tone="neutral">
          <b>Só consulta: você não gere as permissões deste usuário.</b> Permissões de Colaboradores: o titular e os Profissionais alteram. Permissões e tipo de
          Profissionais: só o titular. Ninguém altera as próprias permissões.
        </Notice>
      ) : null}
      {removedOn ? <Notice tone="neutral">Usuário removido em {removedOn}. O nome continua em tudo o que registrou.</Notice> : null}

      <UserForm
        key={version}
        member={member}
        permissions={permissions.data}
        catalog={catalog.data}
        canEditProfile={mine.data.includes('users.edit')}
        justSaved={justSaved}
        onSaved={onSaved}
      />
    </>
  );
}

/** Permissions, kind and data of one user of the clinic. What may change, the server says (RN-IAM-020). */
export function UserPermissionsPage() {
  const { userId } = useParams({ strict: false });

  return (
    <>
      <Link to="/configuracoes/usuarios" className="inline-flex min-h-11 items-center gap-1.5 self-start text-[13px] font-medium text-primary wide:min-h-0">
        <span aria-hidden="true">‹</span> Voltar para Usuários
      </Link>
      {userId ? <Screen key={userId} userId={userId} /> : null}
    </>
  );
}
