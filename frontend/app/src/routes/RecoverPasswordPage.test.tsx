import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, problem } from '../fakeApi';

const TOKEN = 'recuperacao-ficticia-0193b4c2';

function renderAt(path: string, handlers: Parameters<typeof fakeApi>[0]) {
  const fake = fakeApi({ 'POST /auth/password/inspect': () => Response.json({ data: { name: 'Juliana Prado' } }), ...handlers });
  render(<App history={createMemoryHistory({ initialEntries: [path] })} api={fake.api} />);

  return fake;
}

const byPath = (requests: Request[], path: string) => requests.filter((request) => new URL(request.url).pathname === path);

async function askLink(email = 'juliana.prado@exemplo.com') {
  await userEvent.type(await screen.findByLabelText('E-mail'), email);
  await userEvent.click(screen.getByRole('button', { name: 'Enviar link' }));
}

async function savePassword(password = 'senha-ficticia-longa', confirmation = password) {
  await userEvent.type(await screen.findByLabelText('Nova senha'), password);
  await userEvent.type(screen.getByLabelText('Repita a nova senha'), confirmation);
  await userEvent.click(screen.getByRole('button', { name: 'Salvar nova senha' }));
}

const invalid = () => problem(422, 'PASSWORD_RESET_INVALID', 'Este link de recuperação não vale mais. Peça um novo na tela de login.');

describe('RN-IAM-035: asking for the recovery link', () => {
  it('RN-IAM-035: sends the e-mail with the XSRF cookie and answers the same whether the user exists or not', async () => {
    const { requests } = renderAt('/recuperar-senha', { 'POST /auth/password/forgot': () => new Response(null, { status: 202 }) });

    expect(await screen.findByRole('heading', { level: 1, name: 'Recuperar senha' })).toBeInTheDocument();
    expect(screen.getByText('1. Pedir link')).toHaveAttribute('aria-current', 'step');
    await askLink();

    expect(await screen.findByRole('heading', { level: 1, name: 'Confira seu e-mail' })).toBeInTheDocument();
    expect(screen.getByText(/Se houver um usuário com este e-mail, ele vai receber um link/)).toBeInTheDocument();
    expect(screen.getByText('2. Abrir e-mail')).toHaveAttribute('aria-current', 'step');
    expect(screen.getByRole('link', { name: 'Voltar para o login' })).toHaveAttribute('href', '/entrar');
    expect(new URL(requests[0]?.url ?? '').pathname).toBe('/sanctum/csrf-cookie');
    expect(await bodyOf(byPath(requests, '/api/v1/auth/password/forgot')[0])).toEqual({ email: 'juliana.prado@exemplo.com' });
  });

  it('RN-GER-008: a violation of the e-mail shows on its field', async () => {
    renderAt('/recuperar-senha', {
      'POST /auth/password/forgot': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'email', code: 'REQUIRED', message: 'Informe o e-mail.' }]),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Enviar link' }));

    expect(await screen.findByLabelText('E-mail')).toHaveAccessibleDescription('Informe o e-mail.');
    expect(screen.queryByRole('heading', { name: 'Confira seu e-mail' })).not.toBeInTheDocument();
  });

  it('RN-IAM-035: too many requests say how long to wait', async () => {
    renderAt('/recuperar-senha', {
      'POST /auth/password/forgot': () => problem(429, 'TOO_MANY_REQUESTS', 'Muitas tentativas.', [], { 'Retry-After': '120' }),
    });

    await askLink();

    expect(await screen.findByText('Muitos pedidos seguidos. Aguarde 2 minutos e tente de novo.')).toBeInTheDocument();
  });
});

describe('RN-IAM-035: creating the new password', () => {
  it('RN-IAM-035: the link shows whose password it is; saving sends the token and both fields, then points to the login', async () => {
    const { requests } = renderAt(`/redefinir-senha/${TOKEN}`, { 'POST /auth/password/reset': () => new Response(null, { status: 204 }) });

    expect(await screen.findByRole('heading', { level: 1, name: 'Criar nova senha' })).toBeInTheDocument();
    expect(screen.getByText('Para Juliana Prado')).toBeInTheDocument();
    expect(screen.getByText('3. Nova senha')).toHaveAttribute('aria-current', 'step');
    expect(screen.getByLabelText('Nova senha')).toHaveAccessibleDescription('Pelo menos 8 caracteres. Senhas muito comuns ou vazadas não são aceitas.');
    expect(screen.getByText('Ao salvar, você sai de todos os aparelhos em que estava conectado.')).toBeInTheDocument();
    expect(await bodyOf(byPath(requests, '/api/v1/auth/password/inspect')[0])).toEqual({ token: TOKEN });

    await savePassword();

    expect(await screen.findByRole('heading', { level: 1, name: 'Senha criada' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ir para o login' })).toHaveAttribute('href', '/entrar');
    expect(await bodyOf(byPath(requests, '/api/v1/auth/password/reset')[0])).toEqual({
      token: TOKEN,
      password: 'senha-ficticia-longa',
      password_confirmation: 'senha-ficticia-longa',
    });
  });

  it('RN-GER-008: every password violation shows on its field at once', async () => {
    renderAt(`/redefinir-senha/${TOKEN}`, {
      'POST /auth/password/reset': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'password', code: 'PASSWORD_TOO_COMMON', message: 'Esta senha é muito comum.' },
          { field: 'password_confirmation', code: 'PASSWORD_MISMATCH', message: 'As senhas não são iguais.' },
        ]),
    });

    await savePassword('12345678', '87654321');

    expect(await screen.findByText('Corrija os campos indicados.')).toBeInTheDocument();
    expect(screen.getByLabelText('Nova senha')).toHaveAccessibleDescription(expect.stringContaining('Esta senha é muito comum.'));
    expect(screen.getByLabelText('Repita a nova senha')).toHaveAccessibleDescription('As senhas não são iguais.');
  });

  it('RN-IAM-035: a link that was used, expired or replaced offers a new one', async () => {
    renderAt(`/redefinir-senha/${TOKEN}`, { 'POST /auth/password/inspect': invalid });

    expect(await screen.findByRole('heading', { level: 1, name: 'Este link não vale mais' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Pedir novo link' })).toHaveAttribute('href', '/recuperar-senha');
    expect(screen.queryByLabelText('Nova senha')).not.toBeInTheDocument();
  });

  it('RN-IAM-035: an unknown or malformed link (404) offers a new one too', async () => {
    renderAt(`/redefinir-senha/${TOKEN}`, {
      'POST /auth/password/inspect': () =>
        problem(404, 'PASSWORD_RESET_NOT_FOUND', 'Link de recuperação não encontrado. Confira o link ou peça um novo na tela de login.'),
    });

    expect(await screen.findByRole('heading', { level: 1, name: 'Este link não vale mais' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Pedir novo link' })).toHaveAttribute('href', '/recuperar-senha');
  });

  it('RN-IAM-035: a link that stops counting while the form is open says so on saving', async () => {
    renderAt(`/redefinir-senha/${TOKEN}`, { 'POST /auth/password/reset': invalid });

    await savePassword();

    expect(await screen.findByRole('heading', { level: 1, name: 'Este link não vale mais' })).toBeInTheDocument();
  });
});
