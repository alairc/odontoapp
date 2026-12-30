import type { Member, PendingInvitation } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

type Handlers = Parameters<typeof fakeApi>[0];

const MEMBER_MARIA: Member = {
  user_id: MARIA.id,
  name: 'Dra. Maria Teles',
  email: 'maria.teles@exemplo.com',
  kind: 'professional',
  titular: true,
  agenda_color: 'dark_green',
  cro_number: '12345',
  cro_state: 'SP',
  joined_at: '2026-01-10T13:00:00Z',
  removed_at: null,
  may_remove: false,
  may_reactivate: false,
};
const MEMBER_RAFAEL: Member = {
  user_id: '0193b4c2-0000-7000-8000-000000000002',
  name: 'Dr. Rafael Couto',
  email: 'rafael.couto@exemplo.com',
  kind: 'professional',
  titular: false,
  agenda_color: 'blue',
  cro_number: '67890',
  cro_state: 'MG',
  joined_at: '2026-01-14T13:00:00Z',
  removed_at: null,
  may_remove: true,
  may_reactivate: false,
};
const MEMBER_JULIANA: Member = {
  user_id: JULIANA.id,
  name: 'Juliana Prado',
  email: 'juliana.prado@exemplo.com',
  kind: 'collaborator',
  titular: false,
  agenda_color: null,
  cro_number: null,
  cro_state: null,
  joined_at: '2026-02-03T13:00:00Z',
  removed_at: '2026-12-01T15:00:00Z',
  may_remove: false,
  may_reactivate: true,
};
const INVITATION: PendingInvitation = {
  invitation_id: '0193b4c2-0000-7000-8000-0000000000a1',
  name: 'Paulo Santos',
  email: 'paulo.santos@exemplo.com',
  kind: 'collaborator',
  issued_at: '2026-12-15T12:00:00Z',
  expires_at: '2026-12-18T12:00:00Z',
  expired: false,
};
const ALL_KEYS = ['users.view', 'users.create', 'users.edit', 'users.delete'];

function renderUsers(handlers: Handlers = {}, permissions: string[] = ALL_KEYS, users: Member[] = [MEMBER_MARIA, MEMBER_RAFAEL, MEMBER_JULIANA], invitations: PendingInvitation[] = [INVITATION]) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: permissions }),
    'GET /users': () => Response.json({ data: { users, invitations } }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/usuarios'] })} api={fake.api} />);

  return fake;
}

const sent = (requests: Request[], method: string, path: string) =>
  requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

const people = () => screen.getByRole('region', { name: 'Pessoas da conta' });
const item = async (text: string) =>
  (await within(await screen.findByRole('region', { name: 'Pessoas da conta' })).findByText(text)).closest('li') as HTMLElement;

describe('RN-IAM-036: users screen', () => {
  it('RN-IAM-036: lists the active users, the open invitations and the removed users, with their status', async () => {
    renderUsers();

    const maria = await item('Dra. Maria Teles');
    expect(within(maria).getByText('Titular da conta')).toBeInTheDocument();
    expect(within(maria).getByText('maria.teles@exemplo.com · você')).toBeInTheDocument();
    expect(within(maria).getByText('12345/SP')).toBeInTheDocument();
    expect(within(maria).getByText('Ativo')).toBeInTheDocument();
    expect(within(await item('Paulo Santos')).getByText('Convite pendente')).toBeInTheDocument();
    expect(within(await item('Paulo Santos')).getByText('vale até 18/12/2026, 09:00')).toBeInTheDocument();
    expect(within(await item('Juliana Prado')).getByText('Removido')).toBeInTheDocument();

    const names = within(people()).getAllByRole('listitem').map((row) => row.querySelector('b')?.textContent);
    expect(names).toEqual(['Dra. Maria Teles', 'Dr. Rafael Couto', 'Paulo Santos', 'Juliana Prado']);
  });

  it('RN-IAM-036: the filters count and narrow the list', async () => {
    renderUsers();

    const filters = await screen.findByRole('group', { name: 'Filtrar usuários' });
    expect(await within(filters).findByRole('button', { name: 'Todos 4' })).toHaveAttribute('aria-pressed', 'true');
    expect(within(filters).getByRole('button', { name: 'Profissionais 2' })).toBeInTheDocument();
    expect(within(filters).getByRole('button', { name: 'Removidos 1' })).toBeInTheDocument();

    await userEvent.click(within(filters).getByRole('button', { name: 'Convites 1' }));

    expect(within(people()).getAllByRole('listitem')).toHaveLength(1);
    expect(within(people()).getByText('Paulo Santos')).toBeInTheDocument();
  });

  it('RN-IAM-036: buttons follow the keys of the viewer and the flags of the server', async () => {
    renderUsers({}, ['users.view']);

    await item('Dr. Rafael Couto');
    expect(screen.queryByRole('button', { name: 'Convidar usuário' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Remover Dr. Rafael Couto' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Cancelar convite/ })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Abrir Dr. Rafael Couto' })).toHaveAttribute('href', `/configuracoes/usuarios/${MEMBER_RAFAEL.user_id}`);
    // Reactivation is a prerogative of the titular, not a key: the server flag decides.
    expect(screen.getByRole('button', { name: 'Reativar Juliana Prado' })).toBeInTheDocument();
  });

  it('RN-IAM-015: removing asks to confirm, then the list comes back from the server', async () => {
    let users = [MEMBER_MARIA, MEMBER_RAFAEL];
    const { requests } = renderUsers(
      {
        'GET /users': () => Response.json({ data: { users, invitations: [] } }),
        [`DELETE /users/${MEMBER_RAFAEL.user_id}`]: () => {
          users = [MEMBER_MARIA, { ...MEMBER_RAFAEL, removed_at: '2026-12-17T12:00:00Z', may_remove: false, may_reactivate: true }];

          return new Response(null, { status: 204 });
        },
      },
      ALL_KEYS,
    );

    expect(within(await item('Dra. Maria Teles')).queryByRole('button', { name: /Remover/ })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Remover Dr. Rafael Couto' }));

    const dialog = screen.getByRole('alertdialog', { name: 'Remover Dr. Rafael Couto?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remover' }));

    expect(await screen.findByText('Dr. Rafael Couto foi removido. As sessões dele foram encerradas.')).toBeInTheDocument();
    expect(sent(requests, 'DELETE', `/users/${MEMBER_RAFAEL.user_id}`)).toHaveLength(1);
    expect(await within(await item('Dr. Rafael Couto')).findByText('Removido')).toBeInTheDocument();
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
  });

  it('RN-IAM-036: canceling the confirmation removes nobody', async () => {
    const { requests } = renderUsers();

    await userEvent.click(await screen.findByRole('button', { name: 'Remover Dr. Rafael Couto' }));
    await userEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Cancelar' }));

    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(sent(requests, 'DELETE', `/users/${MEMBER_RAFAEL.user_id}`)).toHaveLength(0);
  });

  it('RN-IAM-036: the titular brings a removed user back', async () => {
    const { requests } = renderUsers({ [`POST /users/${JULIANA.id}/reactivation`]: () => new Response(null, { status: 204 }) });

    await userEvent.click(await screen.findByRole('button', { name: 'Reativar Juliana Prado' }));

    expect(await screen.findByText('Juliana Prado foi reativado, com as permissões que tinha.')).toBeInTheDocument();
    expect(sent(requests, 'POST', `/users/${JULIANA.id}/reactivation`)).toHaveLength(1);
  });

  it('RN-IAM-010: resends and cancels an open invitation', async () => {
    const id = INVITATION.invitation_id;
    const { requests } = renderUsers({
      [`POST /users/invitations/${id}/resend`]: () => Response.json({ data: { invitation_id: 'novo' } }, { status: 201 }),
      [`DELETE /users/invitations/${id}`]: () => new Response(null, { status: 204 }),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Reenviar convite de paulo.santos@exemplo.com' }));
    expect(await screen.findByText('Convite reenviado para paulo.santos@exemplo.com. O link anterior deixa de valer.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Cancelar convite de paulo.santos@exemplo.com' }));
    expect(await screen.findByText('Convite para paulo.santos@exemplo.com cancelado. O link deixa de funcionar.')).toBeInTheDocument();
    expect(sent(requests, 'POST', `/users/invitations/${id}/resend`)).toHaveLength(1);
    expect(sent(requests, 'DELETE', `/users/invitations/${id}`)).toHaveLength(1);
  });

  it('RN-NOT-006: says when the invitation was made but its e-mail did not go out, on inviting and on resending', async () => {
    const id = INVITATION.invitation_id;
    let emailed = false;
    renderUsers({
      'POST /users/invitations': () => Response.json({ data: { invitation_id: 'x', emailed: false } }, { status: 201 }),
      [`POST /users/invitations/${id}/resend`]: () => Response.json({ data: { invitation_id: 'novo', emailed } }, { status: 201 }),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Convidar usuário' }));
    const dialog = screen.getByRole('dialog', { name: 'Convidar usuário' });
    await userEvent.type(within(dialog).getByLabelText('Nome'), 'Ana Vieira');
    await userEvent.type(within(dialog).getByLabelText('E-mail'), 'ana.vieira@exemplo.com');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Convite criado, mas o e-mail para ana.vieira@exemplo.com não saiu. Use "Reenviar convite" na lista.');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.queryByText(/Convite enviado para/)).not.toBeInTheDocument();

    const resend = screen.getByRole('button', { name: 'Reenviar convite de paulo.santos@exemplo.com' });
    await userEvent.click(resend);
    expect(await screen.findByText(/o e-mail para paulo\.santos@exemplo\.com não saiu/)).toBeInTheDocument();

    emailed = true;
    await userEvent.click(resend);
    expect(await screen.findByText(/^Convite reenviado para paulo\.santos@exemplo\.com/)).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('RN-IAM-010: invites a collaborator, then a professional with colour and CRO', async () => {
    const { requests } = renderUsers({ 'POST /users/invitations': () => Response.json({ data: { invitation_id: 'x' } }, { status: 201 }) });

    await userEvent.click(await screen.findByRole('button', { name: 'Convidar usuário' }));
    let dialog = screen.getByRole('dialog', { name: 'Convidar usuário' });
    expect(within(dialog).queryByRole('group', { name: 'Cor na agenda' })).not.toBeInTheDocument();
    await userEvent.type(within(dialog).getByLabelText('Nome'), 'Ana Vieira');
    await userEvent.type(within(dialog).getByLabelText('E-mail'), 'ana.vieira@exemplo.com');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    expect(await screen.findByText('Convite enviado para ana.vieira@exemplo.com. O link vale por 72 horas.')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Convidar usuário' }));
    dialog = screen.getByRole('dialog', { name: 'Convidar usuário' });
    await userEvent.type(within(dialog).getByLabelText('Nome'), 'Dr. Bruno Lemos');
    await userEvent.type(within(dialog).getByLabelText('E-mail'), 'bruno.lemos@exemplo.com');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Profissional/ }));
    await userEvent.click(within(dialog).getByRole('radio', { name: 'Azul' }));
    await userEvent.type(within(dialog).getByLabelText('CRO'), '54321');
    await userEvent.selectOptions(within(dialog).getByLabelText('UF'), 'RJ');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    await screen.findByText('Convite enviado para bruno.lemos@exemplo.com. O link vale por 72 horas.');
    const bodies = await Promise.all(sent(requests, 'POST', '/users/invitations').map((request) => bodyOf(request)));
    expect(bodies).toEqual([
      { name: 'Ana Vieira', email: 'ana.vieira@exemplo.com', kind: 'collaborator', agenda_color: null, cro_number: null, cro_state: null },
      { name: 'Dr. Bruno Lemos', email: 'bruno.lemos@exemplo.com', kind: 'professional', agenda_color: 'blue', cro_number: '54321', cro_state: 'RJ' },
    ]);
  });

  it('RN-IAM-016: shows every violation of the invitation at once, and an e-mail in use on its field', async () => {
    let answer = () =>
      problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
        { field: 'name', code: 'NAME_REQUIRED', message: 'Informe o nome.' },
        { field: 'agenda_color', code: 'AGENDA_COLOR_REQUIRED', message: 'Escolha a cor da agenda do profissional.' },
      ]);
    renderUsers({ 'POST /users/invitations': () => answer() });

    await userEvent.click(await screen.findByRole('button', { name: 'Convidar usuário' }));
    const dialog = screen.getByRole('dialog', { name: 'Convidar usuário' });
    await userEvent.type(within(dialog).getByLabelText('E-mail'), 'rafael.couto@exemplo.com');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Profissional/ }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    expect(await within(dialog).findByText('Corrija os campos indicados.')).toBeInTheDocument();
    expect(within(dialog).getByLabelText('Nome')).toHaveAccessibleDescription('Informe o nome.');
    expect(within(dialog).getByText('Escolha a cor da agenda do profissional.')).toBeInTheDocument();

    answer = () => problem(409, 'EMAIL_IN_USE', 'Este e-mail já tem acesso ao OdontoApp. Use outro e-mail.');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    expect(await within(dialog).findByText('Este e-mail já tem acesso ao OdontoApp. Use outro e-mail.')).toBeInTheDocument();
    expect(within(dialog).getByLabelText('E-mail')).toHaveAccessibleDescription('Este e-mail já tem acesso ao OdontoApp. Use outro e-mail.');
    expect(within(dialog).queryByRole('alert')).not.toBeInTheDocument();
  });

  it('RN-ASS-008: an invitation above the limit of the plan says so, and the dialog stays open', async () => {
    const full = 'O plano da clínica permite 5 usuários, e não há vaga. Para abrir vaga, remova um usuário ou cancele um convite. O titular da conta também pode pedir a troca de plano.';
    renderUsers({ 'POST /users/invitations': () => problem(422, 'PLAN_LIMIT_REACHED', full) });

    await userEvent.click(await screen.findByRole('button', { name: 'Convidar usuário' }));
    const dialog = screen.getByRole('dialog', { name: 'Convidar usuário' });
    await userEvent.type(within(dialog).getByLabelText('E-mail'), 'rafael.couto@exemplo.com');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enviar convite' }));

    expect(await within(dialog).findByRole('alert')).toHaveTextContent(full);
  });

  it('RN-IAM-036: a refused action shows the reason of the server', async () => {
    renderUsers({
      [`DELETE /users/${MEMBER_RAFAEL.user_id}`]: () => problem(403, 'USER_REMOVAL_NOT_ALLOWED', 'Só o titular remove um profissional.'),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Remover Dr. Rafael Couto' }));
    await userEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Remover' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Só o titular remove um profissional.');
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
  });
});
