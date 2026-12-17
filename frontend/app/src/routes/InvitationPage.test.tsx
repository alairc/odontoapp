import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, problem } from '../fakeApi';

const TOKEN = 'convite-ficticio-0193b4c2';

const JULIANA_INVITATION = {
  name: 'Juliana Prado',
  email: 'juliana.prado@exemplo.com',
  kind: 'collaborator',
  titular: false,
  clinic_name: 'Clínica Sorriso Vivo',
  expires_at: '2026-12-19T14:30:00Z',
};

function renderInvitation(handlers: Parameters<typeof fakeApi>[0]) {
  const fake = fakeApi({ 'POST /invitations/inspect': () => Response.json({ data: JULIANA_INVITATION }), ...handlers });
  const history = createMemoryHistory({ initialEntries: [`/convite/${TOKEN}`] });
  render(<App history={history} api={fake.api} />);

  return { ...fake, history };
}

async function createPassword(password = 'senha-ficticia-longa', confirmation = password) {
  await userEvent.type(await screen.findByLabelText('Senha'), password);
  await userEvent.type(screen.getByLabelText('Confirme a senha'), confirmation);
  await userEvent.click(screen.getByRole('button', { name: 'Criar acesso' }));
}

const byPath = (requests: Request[], path: string) => requests.filter((request) => new URL(request.url).pathname === path);

describe('RN-IAM-010: invitation acceptance', () => {
  it('RN-IAM-010: shows the clinic, the role, the name and the e-mail of the invitation, read-only', async () => {
    const { requests } = renderInvitation({});

    expect(await screen.findByRole('heading', { level: 1, name: 'Você foi convidado para a Clínica Sorriso Vivo' })).toBeInTheDocument();
    expect(screen.getByText('Colaborador')).toBeInTheDocument();
    expect(screen.getByLabelText('Seu nome')).toHaveValue('Juliana Prado');
    expect(screen.getByLabelText('Seu nome')).toHaveAttribute('readonly');
    expect(screen.getByLabelText('E-mail de acesso')).toHaveValue('juliana.prado@exemplo.com');
    expect(screen.getByLabelText('E-mail de acesso')).toHaveAttribute('readonly');
    expect(screen.getByText(/Este link é de uso único e vale até \d{2}\/\d{2}\/\d{4}, \d{2}:\d{2}\./)).toBeInTheDocument();
    expect(screen.getByLabelText('Senha')).toHaveAccessibleDescription('Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas.');
    expect(new URL(requests[0]?.url ?? '').pathname).toBe('/sanctum/csrf-cookie');
    expect(await bodyOf(byPath(requests, '/api/v1/invitations/inspect')[0])).toEqual({ token: TOKEN });
  });

  it('RN-IAM-010: creating the password sends the token and both fields, then points to the login', async () => {
    const { requests } = renderInvitation({
      'POST /invitations/accept': () => Response.json({ data: { user_id: '0193b4c2-0000-7000-8000-000000000003' } }, { status: 201 }),
    });

    await createPassword();

    expect(await screen.findByRole('heading', { level: 1, name: 'Acesso criado' })).toBeInTheDocument();
    expect(screen.getByText('Pronto, Juliana. Entre com juliana.prado@exemplo.com e a senha que você acabou de criar.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ir para o login' })).toHaveAttribute('href', '/entrar');
    expect(await bodyOf(byPath(requests, '/api/v1/invitations/accept')[0])).toEqual({
      token: TOKEN,
      password: 'senha-ficticia-longa',
      password_confirmation: 'senha-ficticia-longa',
    });
  });

  it('RN-IAM-012: every password violation shows on its field at once', async () => {
    renderInvitation({
      'POST /invitations/accept': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'password', code: 'PASSWORD_TOO_SHORT', message: 'A senha precisa ter pelo menos 8 caracteres.' },
          { field: 'password', code: 'PASSWORD_BREACHED', message: 'Esta senha aparece em vazamentos.' },
          { field: 'password_confirmation', code: 'PASSWORD_CONFIRMATION_MISMATCH', message: 'A confirmação não é igual à senha.' },
        ]),
    });

    await createPassword('curta', 'outra');

    expect(await screen.findByRole('alert')).toHaveTextContent('Corrija os campos indicados.');
    expect(screen.getByLabelText('Senha')).toHaveAccessibleDescription(
      'A senha precisa ter pelo menos 8 caracteres. Esta senha aparece em vazamentos. Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas.',
    );
    expect(screen.getByLabelText('Confirme a senha')).toHaveAccessibleDescription('A confirmação não é igual à senha.');
  });

  it.each(['INVITATION_EXPIRED', 'INVITATION_REVOKED', 'INVITATION_NOT_FOUND'])(
    'RN-IAM-010: an invitation that no longer counts (%s) says so and offers the login',
    async (code) => {
      renderInvitation({ 'POST /invitations/inspect': () => problem(code === 'INVITATION_NOT_FOUND' ? 404 : 422, code, 'Convite inválido.') });

      expect(await screen.findByRole('heading', { level: 1, name: 'Este convite não vale mais' })).toBeInTheDocument();
      expect(screen.getByText(/passou do prazo de 72 horas/)).toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'Já tenho acesso: entrar' })).toHaveAttribute('href', '/entrar');
    },
  );

  it('RN-IAM-010: an invitation already used sends the person to the login', async () => {
    renderInvitation({ 'POST /invitations/inspect': () => problem(409, 'INVITATION_ALREADY_USED', 'Este convite já foi usado.') });

    expect(await screen.findByRole('heading', { level: 1, name: 'Este convite já foi usado' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ir para o login' })).toHaveAttribute('href', '/entrar');
  });

  it('RN-IAM-010: an invitation revoked while the form was open ends on the same notice', async () => {
    renderInvitation({ 'POST /invitations/accept': () => problem(422, 'INVITATION_REVOKED', 'Este convite não vale mais.') });

    await createPassword();

    expect(await screen.findByRole('heading', { level: 1, name: 'Este convite não vale mais' })).toBeInTheDocument();
  });

  it('RN-IAM-011: an e-mail already in use shows the reason the API gives', async () => {
    renderInvitation({ 'POST /invitations/accept': () => problem(409, 'EMAIL_IN_USE', 'Este e-mail já tem acesso ao OdontoApp.') });

    await createPassword();

    expect(await screen.findByRole('alert')).toHaveTextContent('Este e-mail já tem acesso ao OdontoApp.');
  });
});
