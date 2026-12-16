import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from './App';
import { fakeApi, MARIA, meResponse } from './fakeApi';

function renderAt(path: string) {
  const { api, requests } = fakeApi({ 'GET /me': meResponse(MARIA) });
  render(<App history={createMemoryHistory({ initialEntries: [path] })} api={api} />);

  return requests;
}

describe('ADR-0006: routes of the application', () => {
  it.each([
    ['/entrar', 'Entrar'],
    ['/conta-suspensa', 'Conta suspensa'],
    ['/nao-existe', 'Página não encontrada'],
  ])('ADR-0006: the public screen %s shows "%s" without asking for the session', async (path, title) => {
    const requests = renderAt(path);

    expect(await screen.findByRole('heading', { level: 1, name: title })).toBeInTheDocument();
    expect(requests).toHaveLength(0);
  });

  it.each([
    ['/configuracoes/usuarios', 'Usuários'],
    ['/configuracoes/clinica', 'Dados da clínica'],
    ['/minha-conta', 'Minha conta'],
  ])('ADR-0006: %s is a screen of the signed-in application ("%s")', async (path, title) => {
    const requests = renderAt(path);

    expect(await screen.findByRole('heading', { level: 1, name: title })).toBeInTheDocument();
    expect(requests.map((request) => new URL(request.url).pathname)).toEqual(['/api/v1/me']);
  });

  it('ADR-0006: the not found page leads back to the start', async () => {
    renderAt('/nao-existe');

    await userEvent.click(await screen.findByRole('link', { name: 'Voltar ao início' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Usuários' })).toBeInTheDocument();
  });
});
