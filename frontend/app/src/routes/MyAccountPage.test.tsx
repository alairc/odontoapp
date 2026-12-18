import type { CurrentUser } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

type Handlers = Parameters<typeof fakeApi>[0];

function renderAccount(user: CurrentUser, handlers: Handlers = {}, permissions: string[] = []) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: permissions }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/minha-conta'] })} api={fake.api} />);

  return fake;
}

const sent = (requests: Request[], method: string, path: string) =>
  requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

async function fill(current: string, password: string, confirmation: string) {
  await userEvent.type(await screen.findByLabelText('Senha atual'), current);
  await userEvent.type(screen.getByLabelText('Nova senha'), password);
  await userEvent.type(screen.getByLabelText('Confirmar nova senha'), confirmation);
  await userEvent.click(screen.getByRole('button', { name: 'Trocar senha' }));
}

describe('RN-IAM-031: my account', () => {
  it('RN-IAM-031: shows the own data read only, with role, CRO and agenda colour of a professional', async () => {
    renderAccount(MARIA);

    const identity = await screen.findByRole('region', { name: 'Dra. Maria Teles' });
    expect(within(identity).getByText('Titular da conta')).toBeInTheDocument();
    expect(within(identity).getByText('Profissional')).toBeInTheDocument();
    expect(within(identity).getByText('maria.teles@exemplo.com · Clínica Sorriso Vivo')).toBeInTheDocument();
    expect(within(identity).getByText('CRO-SP 12345')).toBeInTheDocument();
    expect(within(identity).getByText('Verde escuro')).toBeInTheDocument();
    expect(within(identity).getByText(/o e-mail de acesso não muda/)).toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: /e-mail/i })).not.toBeInTheDocument();
  });

  it('RN-IAM-031: a collaborator has no CRO nor colour, and no "Editar" without users.edit', async () => {
    renderAccount(JULIANA, {}, ['users.view']);

    const identity = await screen.findByRole('region', { name: 'Juliana Prado' });
    expect(within(identity).getByText('Colaborador')).toBeInTheDocument();
    expect(within(identity).queryByText('CRO/UF')).not.toBeInTheDocument();
    expect(within(identity).queryByText('Titular da conta')).not.toBeInTheDocument();
    expect(within(identity).queryByRole('link', { name: 'Editar seus dados' })).not.toBeInTheDocument();
  });

  it('RN-IAM-016: with users.view and users.edit, "Editar" opens the own user screen', async () => {
    renderAccount(JULIANA, {}, ['users.view', 'users.edit']);

    expect(await screen.findByRole('link', { name: 'Editar seus dados' })).toHaveAttribute('href', `/configuracoes/usuarios/${JULIANA.id}`);
  });

  it('RN-IAM-018: changes the password and says the other sessions ended', async () => {
    const { requests } = renderAccount(MARIA, { 'PUT /me/password': () => new Response(null, { status: 204 }) });

    await fill('senha-atual-ficticia', 'nova-senha-ficticia', 'nova-senha-ficticia');

    const done = await screen.findByRole('status');
    expect(done).toHaveTextContent('Senha trocada');
    expect(done).toHaveTextContent('As outras sessões do seu usuário foram encerradas.');
    expect(await bodyOf(sent(requests, 'PUT', '/me/password')[0])).toEqual({
      current_password: 'senha-atual-ficticia',
      password: 'nova-senha-ficticia',
      password_confirmation: 'nova-senha-ficticia',
    });

    await userEvent.click(screen.getByRole('button', { name: 'Trocar de novo' }));
    expect(screen.getByLabelText('Senha atual')).toHaveValue('');
    expect(screen.getByLabelText('Nova senha')).toHaveValue('');
  });

  it('RN-IAM-018: shows every violation at once, in the box and under each field', async () => {
    renderAccount(MARIA, {
      'PUT /me/password': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'password', code: 'PASSWORD_TOO_COMMON', message: 'Esta senha aparece em listas de senhas vazadas. Escolha outra.' },
          { field: 'password_confirmation', code: 'PASSWORD_CONFIRMATION_MISMATCH', message: 'A confirmação não é igual à senha.' },
        ]),
    });

    await fill('senha-atual-ficticia', '12345678', '1234567');

    const box = await screen.findByRole('alert');
    expect(box).toHaveTextContent('Não foi possível trocar a senha. Corrija 2 campos:');
    expect(screen.getByLabelText('Nova senha')).toHaveAccessibleDescription(/Esta senha aparece em listas de senhas vazadas/);
    expect(screen.getByLabelText('Confirmar nova senha')).toHaveAccessibleDescription('A confirmação não é igual à senha.');
    expect(screen.getByLabelText('Senha atual')).not.toHaveAttribute('aria-invalid', 'true');
  });

  it('RN-IAM-018: a wrong current password is marked on its field', async () => {
    renderAccount(MARIA, {
      'PUT /me/password': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'current_password', code: 'CURRENT_PASSWORD_INVALID', message: 'A senha atual não confere.' }]),
    });

    await fill('errada', 'nova-senha-ficticia', 'nova-senha-ficticia');

    expect(await screen.findByRole('alert')).toHaveTextContent('Corrija 1 campo:');
    expect(screen.getByLabelText('Senha atual')).toHaveAccessibleDescription('A senha atual não confere.');
  });

  it('RN-IAM-018: "Mostrar" shows both new passwords, never the current one', async () => {
    renderAccount(MARIA);

    await userEvent.click(await screen.findByRole('button', { name: 'Mostrar senhas novas' }));

    expect(screen.getByLabelText('Nova senha')).toHaveAttribute('type', 'text');
    expect(screen.getByLabelText('Confirmar nova senha')).toHaveAttribute('type', 'text');
    expect(screen.getByLabelText('Senha atual')).toHaveAttribute('type', 'password');
    expect(screen.getByRole('button', { name: 'Ocultar senhas novas' })).toBeInTheDocument();
  });

  it('RN-IAM-017: the security card states the lock and the idle session', async () => {
    renderAccount(MARIA);

    const security = await screen.findByRole('region', { name: 'Segurança' });
    expect(security).toHaveTextContent('A sessão termina depois de 4 horas sem uso.');
    expect(security).toHaveTextContent('Depois de 5 senhas erradas em 1 minuto, o login fica bloqueado por um tempo.');
  });
});
