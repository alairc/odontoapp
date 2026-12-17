import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { leadingZeroBits } from '../captcha';
import { bodyOf, fakeApi, MARIA, meResponse, problem } from '../fakeApi';

function renderLogin(handlers: Parameters<typeof fakeApi>[0], path = '/entrar') {
  const fake = fakeApi(handlers);
  const history = createMemoryHistory({ initialEntries: [path] });
  render(<App history={history} api={fake.api} />);

  return { ...fake, history };
}

async function fillAndSubmit(email = 'maria.teles@exemplo.com', password = 'senha-ficticia') {
  await userEvent.type(await screen.findByLabelText('E-mail'), email);
  await userEvent.type(screen.getByLabelText('Senha'), password);
  await userEvent.click(screen.getByRole('button', { name: 'Entrar' }));
}

const paths = (requests: Request[]) => requests.map((request) => `${request.method} ${new URL(request.url).pathname}`);

async function sha256(text: string): Promise<Uint8Array> {
  return new Uint8Array(await globalThis.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)));
}

describe('RN-IAM-017: login screen', () => {
  it('RN-IAM-017: asks the XSRF cookie, sends e-mail and password, and opens the application', async () => {
    const { requests, history } = renderLogin({
      'POST /auth/login': () => new Response(null, { status: 204 }),
      'GET /me': meResponse(MARIA),
    });

    expect(await screen.findByRole('heading', { level: 1, name: 'Entrar' })).toBeInTheDocument();
    await fillAndSubmit();

    expect(await screen.findByRole('heading', { level: 1, name: 'Usuários' })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/configuracoes/usuarios');
    expect(paths(requests).slice(0, 2)).toEqual(['GET /sanctum/csrf-cookie', 'POST /api/v1/auth/login']);
    expect(await bodyOf(requests[1])).toEqual({ email: 'maria.teles@exemplo.com', password: 'senha-ficticia' });
  });

  it('RN-IAM-017: wrong e-mail or password is said without telling which one', async () => {
    renderLogin({ 'POST /auth/login': () => problem(422, 'INVALID_CREDENTIALS', 'E-mail ou senha incorretos.') });

    await fillAndSubmit();

    expect(await screen.findByRole('alert')).toHaveTextContent('E-mail ou senha incorretos.');
    expect(screen.getByLabelText('Senha')).toHaveValue('senha-ficticia');
  });

  it('ADR-0002: every violation shows on its field at once', async () => {
    renderLogin({
      'POST /auth/login': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'email', code: 'REQUIRED', message: 'Informe o e-mail.' },
          { field: 'password', code: 'REQUIRED', message: 'Informe a senha.' },
        ]),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Entrar' }));

    expect(await screen.findByLabelText('E-mail')).toHaveAccessibleDescription('Informe o e-mail.');
    expect(screen.getByLabelText('Senha')).toHaveAccessibleDescription('Informe a senha.');
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('RN-IAM-017: a blocked login says how long to wait (Retry-After)', async () => {
    renderLogin({
      'POST /auth/login': () => problem(429, 'TOO_MANY_REQUESTS', 'Muitas tentativas.', [], { 'Retry-After': '60' }),
    });

    await fillAndSubmit();

    expect(await screen.findByRole('alert')).toHaveTextContent('Muitas tentativas seguidas. Aguarde 1 minuto e tente de novo.');
  });

  it('RN-IAM-017: when the API asks for the captcha, the browser solves the challenge and sends the login again; later attempts carry it', async () => {
    let attempts = 0;
    const { requests } = renderLogin({
      'POST /auth/login': async (request) => {
        attempts++;
        const body = (await request.clone().json()) as { captcha?: unknown };

        if (body.captcha === undefined) {
          return problem(422, 'CAPTCHA_REQUIRED', 'Confirme que você não é um robô.', [
            { field: 'captcha', code: 'CAPTCHA_REQUIRED', message: 'Resolva o desafio de segurança.' },
          ]);
        }

        return problem(422, 'INVALID_CREDENTIALS', 'E-mail ou senha incorretos.');
      },
      'GET /auth/captcha': () =>
        Response.json({ data: { challenge: `desafio-ficticio-${attempts}`, difficulty: 6, expires_at: '2026-12-16T15:00:00Z' } }),
    });

    await fillAndSubmit();
    expect(await screen.findByRole('alert')).toHaveTextContent('E-mail ou senha incorretos.');

    const logins = requests.filter((request) => new URL(request.url).pathname === '/api/v1/auth/login');
    expect(logins).toHaveLength(2);
    const second = (await bodyOf(logins[1])) as { captcha: { challenge: string; solution: string } };
    expect(second.captcha.challenge).toBe('desafio-ficticio-1');
    expect(leadingZeroBits(await sha256(`${second.captcha.challenge}:${second.captcha.solution}`))).toBeGreaterThanOrEqual(6);

    await userEvent.click(screen.getByRole('button', { name: 'Entrar' }));
    await waitFor(() => expect(attempts).toBe(3));
    const third = (await bodyOf(requests.filter((request) => new URL(request.url).pathname === '/api/v1/auth/login')[2])) as { captcha?: unknown };
    expect(third.captcha).toBeDefined();
  });

  it('RN-IAM-017: an account that is not active shows the reason the API gives', async () => {
    renderLogin({
      'POST /auth/login': () => problem(403, 'ACCOUNT_NOT_ACTIVE', 'Esta conta está suspensa. Fale com o suporte do OdontoApp.'),
    });

    await fillAndSubmit();

    expect(await screen.findByRole('alert')).toHaveTextContent('Esta conta está suspensa. Fale com o suporte do OdontoApp.');
  });

  it('D-050: the password can be shown and hidden, and the recovery link is beside it', async () => {
    renderLogin({});

    const password = await screen.findByLabelText('Senha');
    expect(password).toHaveAttribute('type', 'password');
    await userEvent.click(screen.getByRole('button', { name: 'Mostrar senha' }));
    expect(password).toHaveAttribute('type', 'text');
    await userEvent.click(screen.getByRole('button', { name: 'Ocultar senha' }));
    expect(password).toHaveAttribute('type', 'password');
    expect(screen.getByRole('link', { name: 'Esqueci minha senha' })).toHaveAttribute('href', '/recuperar-senha');
  });
});

describe('RN-IAM-018: session expired', () => {
  it('RN-IAM-018: a 401 after being signed in leads to the login saying the session expired', async () => {
    let expired = false;
    const { history } = renderLogin(
      { 'GET /me': (request) => (expired ? problem(401, 'UNAUTHENTICATED', 'Sessão expirada.') : meResponse(MARIA)(request)) },
      '/configuracoes/usuarios',
    );

    expect(await screen.findByRole('heading', { level: 1, name: 'Usuários' })).toBeInTheDocument();
    expired = true;
    window.dispatchEvent(new Event('offline'));
    window.dispatchEvent(new Event('online'));

    expect(await screen.findByText('Sua sessão expirou. Entre de novo para continuar.')).toBeInTheDocument();
    expect(history.location.pathname).toBe('/entrar');
    expect(history.location.search).toBe('?sessao=expirada');
  });

  it('RN-IAM-018: without a session from the start, the login does not speak of expiry', async () => {
    const { history } = renderLogin({ 'GET /me': () => problem(401, 'UNAUTHENTICATED', 'Não autenticado.') }, '/');

    expect(await screen.findByRole('heading', { level: 1, name: 'Entrar' })).toBeInTheDocument();
    expect(history.location.search).toBe('');
    expect(screen.queryByText(/sessão expirou/)).not.toBeInTheDocument();
  });
});
