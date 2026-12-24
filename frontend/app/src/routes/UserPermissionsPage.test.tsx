import type { Member, UserPermissions } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';

const CATALOG = [
  {
    area: 'Pacientes',
    permissions: [
      { key: 'patients.manage', description: 'Cadastrar e editar pacientes' },
      { key: 'patients.delete', description: 'Excluir pacientes' },
    ],
  },
  {
    area: 'Usuários',
    permissions: [
      { key: 'users.view', description: 'Ver usuários da conta' },
      { key: 'users.edit', description: 'Editar nome, cor e CRO' },
    ],
  },
];
const ALL_KEYS = ['patients.manage', 'patients.delete', 'users.view', 'users.edit'];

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
const MEMBER_JULIANA: Member = {
  user_id: '0193b4c2-0000-7000-8000-000000000003',
  name: 'Juliana Prado',
  email: 'juliana.prado@exemplo.com',
  kind: 'collaborator',
  titular: false,
  agenda_color: null,
  cro_number: null,
  cro_state: null,
  joined_at: '2026-02-03T13:00:00Z',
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
  may_remove: false,
  may_reactivate: false,
};

type Handlers = Parameters<typeof fakeApi>[0];

function permissionsOf(member: Member, granted: string[], flags: Partial<UserPermissions> = {}) {
  return () =>
    Response.json({
      data: { user_id: member.user_id, titular: member.titular, permissions: granted, may_change_permissions: true, may_change_kind: true, ...flags },
    });
}

function renderScreen(target: Member, handlers: Handlers, myPermissions = ALL_KEYS) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /users': () => Response.json({ data: { users: [MEMBER_MARIA, MEMBER_RAFAEL, MEMBER_JULIANA], invitations: [] } }),
    'GET /permissions': () => Response.json({ data: CATALOG }),
    'GET /me/permissions': () => Response.json({ data: myPermissions }),
    ...handlers,
  });
  const history = createMemoryHistory({ initialEntries: [`/configuracoes/usuarios/${target.user_id}`] });
  render(<App history={history} api={fake.api} />);

  return { ...fake, history };
}

const sent = (requests: Request[], method: string, path: string) =>
  requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

const saveBar = () => screen.getByRole('region', { name: 'Salvar alterações' });

describe('RN-IAM-022: permissions of a user', () => {
  it('RN-IAM-029: shows the user, the catalog by area and which keys are granted', async () => {
    renderScreen(MEMBER_JULIANA, { [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: permissionsOf(MEMBER_JULIANA, ['patients.manage', 'users.view']) });

    expect(await screen.findByRole('heading', { level: 1, name: 'Juliana Prado' })).toBeInTheDocument();
    expect(screen.getByText('juliana.prado@exemplo.com · entrou em 03/02/2026')).toBeInTheDocument();
    expect(screen.getByText('2 de 4 concedidas')).toBeInTheDocument();
    const patients = screen.getByRole('group', { name: 'Pacientes' });
    expect(within(patients).getByRole('switch', { name: /Cadastrar e editar pacientes/ })).toHaveAttribute('aria-checked', 'true');
    expect(within(patients).getByRole('switch', { name: /Excluir pacientes/ })).toHaveAttribute('aria-checked', 'false');
    expect(within(patients).getByText('1 de 2')).toBeInTheDocument();
    expect(within(saveBar()).getByRole('status')).toHaveTextContent('Nenhuma alteração.');
  });

  it('RN-IAM-022: switching keys counts the changes and saves them in catalog order, valid at once', async () => {
    let granted = ['patients.manage', 'users.view'];
    const { requests } = renderScreen(MEMBER_JULIANA, {
      [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: () => permissionsOf(MEMBER_JULIANA, granted)(),
      [`PUT /users/${MEMBER_JULIANA.user_id}/permissions`]: async (request) => {
        granted = ((await request.clone().json()) as { permissions: string[] }).permissions;

        return new Response(null, { status: 204 });
      },
    });

    await userEvent.click(await screen.findByRole('switch', { name: /Excluir pacientes/ }));
    await userEvent.click(within(screen.getByRole('group', { name: 'Usuários' })).getByRole('button', { name: 'Marcar todas de Usuários' }));
    expect(within(saveBar()).getByRole('status')).toHaveTextContent('2 alterações não salvas');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await within(saveBar()).findByText('Alterações salvas. Já valem, sem novo login.')).toBeInTheDocument();
    expect(await bodyOf(sent(requests, 'PUT', `/users/${MEMBER_JULIANA.user_id}/permissions`)[0])).toEqual({ permissions: ALL_KEYS });
    expect(screen.getByText('4 de 4 concedidas')).toBeInTheDocument();
    expect(sent(requests, 'PUT', `/users/${MEMBER_JULIANA.user_id}/kind`)).toHaveLength(0);
  });

  it('RN-IAM-022: discarding puts back what the server has', async () => {
    renderScreen(MEMBER_JULIANA, { [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: permissionsOf(MEMBER_JULIANA, ALL_KEYS) });

    const toggle = await screen.findByRole('switch', { name: /Excluir pacientes/ });
    await userEvent.click(toggle);
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    await userEvent.click(screen.getByRole('button', { name: 'Descartar' }));

    expect(screen.getByRole('switch', { name: /Excluir pacientes/ })).toHaveAttribute('aria-checked', 'true');
    expect(within(saveBar()).getByRole('status')).toHaveTextContent('Nenhuma alteração.');
  });

  it('RN-IAM-014: the titular has every key, always: the switches are read-only and say so', async () => {
    renderScreen(MEMBER_MARIA, {
      [`GET /users/${MARIA.id}/permissions`]: permissionsOf(MEMBER_MARIA, ALL_KEYS, { may_change_permissions: false, may_change_kind: true }),
    });

    expect(await screen.findByText(/Este é o titular da conta: tem todas as permissões, sempre/)).toBeInTheDocument();
    expect(screen.getByText('Todas as 4, sempre')).toBeInTheDocument();
    const toggle = screen.getByRole('switch', { name: /Excluir pacientes/ });
    expect(toggle).toHaveAttribute('aria-disabled', 'true');
    await userEvent.click(toggle);
    expect(toggle).toHaveAttribute('aria-checked', 'true');
    expect(screen.queryByRole('button', { name: /Marcar todas|Desmarcar todas/ })).not.toBeInTheDocument();
  });

  it('RN-IAM-020: what the server does not allow is only for reading, with the rule explained', async () => {
    renderScreen(
      MEMBER_RAFAEL,
      { [`GET /users/${MEMBER_RAFAEL.user_id}/permissions`]: permissionsOf(MEMBER_RAFAEL, ALL_KEYS, { may_change_permissions: false, may_change_kind: false }) },
      ['users.view'],
    );

    expect(await screen.findByText('Só consulta: você não gere as permissões deste usuário.')).toBeInTheDocument();
    expect(screen.getByRole('switch', { name: /Excluir pacientes/ })).toHaveAttribute('aria-disabled', 'true');
    expect(screen.getByRole('radio', { name: 'Colaborador' })).toBeDisabled();
    expect(screen.getByLabelText('Nome')).toHaveAttribute('readonly');
    expect(within(saveBar()).getByRole('status')).toHaveTextContent('Só consulta: você não gere este usuário.');
    expect(screen.queryByRole('button', { name: 'Salvar alterações' })).not.toBeInTheDocument();
  });

  it('RN-IAM-024: a Collaborator becomes a Professional with the agenda colour and CRO, in one change of kind', async () => {
    const { requests } = renderScreen(MEMBER_JULIANA, {
      [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: permissionsOf(MEMBER_JULIANA, ALL_KEYS),
      [`PUT /users/${MEMBER_JULIANA.user_id}/kind`]: () => new Response(null, { status: 204 }),
    });

    expect(await screen.findByRole('heading', { level: 1, name: 'Juliana Prado' })).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Cor na agenda' })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('radio', { name: 'Profissional' }));
    await userEvent.click(screen.getByRole('radio', { name: 'Azul' }));
    await userEvent.type(screen.getByLabelText('CRO'), '24680');
    await userEvent.selectOptions(screen.getByLabelText('UF'), 'RJ');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    await waitFor(() => expect(sent(requests, 'PUT', `/users/${MEMBER_JULIANA.user_id}/kind`)).toHaveLength(1));
    expect(await bodyOf(sent(requests, 'PUT', `/users/${MEMBER_JULIANA.user_id}/kind`)[0])).toEqual({
      kind: 'professional',
      agenda_color: 'blue',
      cro_number: '24680',
      cro_state: 'RJ',
    });
    expect(sent(requests, 'PUT', `/users/${MEMBER_JULIANA.user_id}/profile`)).toHaveLength(0);
  });

  it('ADR-0002: every violation of the change shows on its field at once', async () => {
    renderScreen(MEMBER_JULIANA, {
      [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: permissionsOf(MEMBER_JULIANA, ALL_KEYS),
      [`PUT /users/${MEMBER_JULIANA.user_id}/kind`]: () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'agenda_color', code: 'AGENDA_COLOR_REQUIRED', message: 'Escolha a cor da agenda do profissional.' },
          { field: 'cro_state', code: 'CRO_INCOMPLETE', message: 'Informe o número e a UF do CRO.' },
        ]),
    });

    await userEvent.click(await screen.findByRole('radio', { name: 'Profissional' }));
    await userEvent.type(screen.getByLabelText('CRO'), '24680');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await screen.findByText('Escolha a cor da agenda do profissional.')).toBeInTheDocument();
    expect(screen.getByLabelText('UF')).toHaveAccessibleDescription('Informe o número e a UF do CRO.');
    expect(screen.getByRole('alert')).toHaveTextContent('Corrija os campos indicados.');
  });

  it('RN-IAM-016: with users.edit, the name, colour and CRO of a Professional are saved as the profile', async () => {
    const { requests } = renderScreen(MEMBER_RAFAEL, {
      [`GET /users/${MEMBER_RAFAEL.user_id}/permissions`]: permissionsOf(MEMBER_RAFAEL, ALL_KEYS),
      [`PUT /users/${MEMBER_RAFAEL.user_id}/profile`]: () => new Response(null, { status: 204 }),
    });

    const name = await screen.findByLabelText('Nome');
    await userEvent.clear(name);
    await userEvent.type(name, 'Dr. Rafael Couto Lima');
    await userEvent.click(screen.getByRole('radio', { name: 'Vermelho' }));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    await waitFor(() => expect(sent(requests, 'PUT', `/users/${MEMBER_RAFAEL.user_id}/profile`)).toHaveLength(1));
    expect(await bodyOf(sent(requests, 'PUT', `/users/${MEMBER_RAFAEL.user_id}/profile`)[0])).toEqual({
      name: 'Dr. Rafael Couto Lima',
      agenda_color: 'red',
      cro_number: '67890',
      cro_state: 'MG',
    });
  });

  it('RN-IAM-020: a refusal of the server shows its reason', async () => {
    renderScreen(MEMBER_RAFAEL, {
      [`GET /users/${MEMBER_RAFAEL.user_id}/permissions`]: permissionsOf(MEMBER_RAFAEL, ALL_KEYS),
      [`PUT /users/${MEMBER_RAFAEL.user_id}/permissions`]: () =>
        problem(403, 'PERMISSION_MANAGEMENT_NOT_ALLOWED', 'Só o titular altera as permissões de outro profissional.'),
    });

    await userEvent.click(await screen.findByRole('switch', { name: /Excluir pacientes/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Só o titular altera as permissões de outro profissional.');
  });

  it('RN-IAM-022: another user is chosen in the header', async () => {
    const { history } = renderScreen(MEMBER_JULIANA, {
      [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: permissionsOf(MEMBER_JULIANA, ALL_KEYS),
      [`GET /users/${MEMBER_RAFAEL.user_id}/permissions`]: permissionsOf(MEMBER_RAFAEL, ALL_KEYS),
    });

    await userEvent.selectOptions(await screen.findByLabelText('Ver outro usuário'), MEMBER_RAFAEL.user_id);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dr. Rafael Couto' })).toBeInTheDocument();
    expect(history.location.pathname).toBe(`/configuracoes/usuarios/${MEMBER_RAFAEL.user_id}`);
    expect(screen.getByRole('link', { name: /Voltar para Usuários/ })).toHaveAttribute('href', '/configuracoes/usuarios');
  });

  it('ADR-0004: a user of another clinic, or that does not exist, is not found', async () => {
    renderScreen(MEMBER_JULIANA, {
      [`GET /users/${MEMBER_JULIANA.user_id}/permissions`]: () => problem(404, 'USER_NOT_FOUND', 'Usuário não encontrado.'),
    });

    expect(await screen.findByRole('heading', { level: 1, name: 'Usuário não encontrado' })).toBeInTheDocument();
  });
});
