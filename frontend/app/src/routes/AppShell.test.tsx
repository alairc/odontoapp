import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { initials, roleLabel } from '../currentUser';
import { fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

function renderApp(path: string, handlers: Parameters<typeof fakeApi>[0]) {
  const fake = fakeApi(handlers);
  const history = createMemoryHistory({ initialEntries: [path] });
  render(<App history={history} api={fake.api} />);

  return { ...fake, history };
}

describe('D-050: application shell', () => {
  it('D-050: the start page is the Agenda (T-189), with the clinic and the signed-in user on top', async () => {
    const { history } = renderApp('/', {
      'GET /me': meResponse(MARIA),
      'GET /professionals': () => Response.json({ data: [] }),
      'GET /agenda-preferences': () => Response.json({ data: { view: 'week', date: null, professional_id: null, side_by_side: [] } }),
    });

    expect(await screen.findByRole('heading', { level: 1, name: 'Agenda' })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/agenda');
    expect(screen.getByText('Clínica Sorriso Vivo')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Dra\. Maria Teles\s*Titular da conta/ })).toBeInTheDocument();
  });

  it('D-050: the sidebar shows only what exists, with the patient search, marking the current section', async () => {
    renderApp('/configuracoes/clinica', { 'GET /me': meResponse(MARIA) });

    const nav = await screen.findByRole('navigation', { name: 'Menu principal' });
    const links = within(nav).getAllByRole('link');
    expect(links.map((link) => link.textContent)).toEqual(['Agenda', 'Painel', 'Pacientes', 'Relatórios', 'Configurações']);
    expect(links[4]).toHaveAttribute('aria-current', 'page');
    expect(links[0]).not.toHaveAttribute('aria-current');
    expect(within(nav).getByRole('button', { name: /Buscar paciente/ })).toHaveAttribute('aria-keyshortcuts', 'Control+K Meta+K');
    expect(screen.queryByText('Planos')).not.toBeInTheDocument();
  });

  it('RN-PLA-005: "Planos" enters the sidebar only for whoever has plans.view', async () => {
    renderApp('/configuracoes/clinica', { 'GET /me': meResponse(MARIA), 'GET /me/permissions': () => Response.json({ data: ['plans.view'] }) });

    const nav = await screen.findByRole('navigation', { name: 'Menu principal' });
    expect(await within(nav).findByRole('link', { name: 'Planos' })).toHaveAttribute('href', '/planos');
    expect(within(nav).getAllByRole('link').map((link) => link.textContent)).toEqual(['Agenda', 'Painel', 'Pacientes', 'Planos', 'Relatórios', 'Configurações']);
  });

  it('RN-REL-002: "Relatórios" enters for whoever has a key of the reports, and for any professional', async () => {
    renderApp('/configuracoes/clinica', { 'GET /me': meResponse(JULIANA), 'GET /me/permissions': () => Response.json({ data: ['reports.view'] }) });

    const nav = await screen.findByRole('navigation', { name: 'Menu principal' });
    expect(await within(nav).findByRole('link', { name: 'Relatórios' })).toHaveAttribute('href', '/relatorios');
  });

  it('D-050: the settings tabs are Usuários and Dados da clínica, and switch the screen', async () => {
    renderApp('/configuracoes/usuarios', { 'GET /me': meResponse(MARIA) });

    const tabs = await screen.findByRole('navigation', { name: 'Configurações' });
    expect(within(tabs).getByRole('link', { name: 'Usuários' })).toHaveAttribute('aria-current', 'page');

    await userEvent.click(within(tabs).getByRole('link', { name: 'Dados da clínica' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Dados da clínica' })).toBeInTheDocument();
  });

  it('D-050: up to 800 px the menu button opens the drawer; choosing an option closes it', async () => {
    renderApp('/configuracoes/usuarios', { 'GET /me': meResponse(MARIA) });
    const open = await screen.findByRole('button', { name: 'Abrir menu' });
    const nav = screen.getByRole('navigation', { name: 'Menu principal' });
    expect(open).toHaveAttribute('aria-expanded', 'false');
    expect(open).toHaveAttribute('aria-controls', nav.id);

    await userEvent.click(open);
    expect(open).toHaveAttribute('aria-expanded', 'true');
    expect(nav.className).toContain('translate-x-0');

    await userEvent.click(within(nav).getByRole('link', { name: 'Configurações' }));
    expect(open).toHaveAttribute('aria-expanded', 'false');
  });

  it('D-050: the drawer also closes on the X and on a tap outside', async () => {
    renderApp('/configuracoes/usuarios', { 'GET /me': meResponse(MARIA) });
    const open = await screen.findByRole('button', { name: 'Abrir menu' });

    await userEvent.click(open);
    const closers = screen.getAllByRole('button', { name: 'Fechar menu' });
    expect(closers).toHaveLength(2); // the X in the drawer and the dark backdrop
    await userEvent.click(closers[0]!);
    expect(open).toHaveAttribute('aria-expanded', 'false');

    await userEvent.click(open);
    await userEvent.click(screen.getAllByRole('button', { name: 'Fechar menu' })[1]!);
    expect(open).toHaveAttribute('aria-expanded', 'false');
    expect(screen.getAllByRole('button', { name: 'Fechar menu' })).toHaveLength(1);
  });

  it('D-050: the user menu has Minha conta and Sair; Esc closes it and returns the focus', async () => {
    renderApp('/configuracoes/usuarios', { 'GET /me': meResponse(JULIANA) });
    const trigger = await screen.findByRole('button', { name: /Juliana Prado\s*Colaborador/ });

    await userEvent.click(trigger);
    const menu = screen.getByRole('menu', { name: 'Menu do usuário' });
    expect(within(menu).getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['Minha conta', 'Sair']);
    expect(within(menu).getByRole('menuitem', { name: 'Minha conta' })).toHaveFocus();

    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger).toHaveFocus();
  });

  it('D-050: Minha conta opens its screen and a click outside closes the menu', async () => {
    renderApp('/configuracoes/usuarios', { 'GET /me': meResponse(MARIA) });
    const trigger = await screen.findByRole('button', { name: /Dra\. Maria Teles/ });

    await userEvent.click(trigger);
    await userEvent.click(screen.getByText('Clínica Sorriso Vivo'));
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();

    await userEvent.click(trigger);
    await userEvent.click(screen.getByRole('menuitem', { name: 'Minha conta' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Minha conta' })).toBeInTheDocument();
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
  });

  it('RN-IAM-018: Sair ends the session on the server and goes to the login', async () => {
    const { requests, history } = renderApp('/configuracoes/usuarios', {
      'GET /me': meResponse(MARIA),
      'POST /auth/logout': () => new Response(null, { status: 204 }),
    });

    await userEvent.click(await screen.findByRole('button', { name: /Dra\. Maria Teles/ }));
    await userEvent.click(screen.getByRole('menuitem', { name: 'Sair' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Entrar' })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/entrar');
    expect(requests.some((request) => request.method === 'POST' && request.url.endsWith('/auth/logout'))).toBe(true);
  });

  it('RN-IAM-018: without a session (401 on /me) the application goes to the login', async () => {
    const { history } = renderApp('/configuracoes/usuarios', {
      'GET /me': () => problem(401, 'UNAUTHENTICATED', 'Sessão expirada.'),
    });

    await waitFor(() => expect(history.location.pathname).toBe('/entrar'));
  });
});

describe('D-050: user labels', () => {
  it.each([
    ['Dra. Maria Teles', 'MT'],
    ['Dr. Rafael Couto', 'RC'],
    ['Juliana Prado', 'JP'],
    ['Juliana', 'J'],
  ])('D-050: initials of %s are %s', (name, expected) => {
    expect(initials(name)).toBe(expected);
  });

  it('D-050: the role reads Titular da conta, Profissional or Colaborador', () => {
    expect(roleLabel({ kind: 'professional', titular: true })).toBe('Titular da conta');
    expect(roleLabel({ kind: 'professional', titular: false })).toBe('Profissional');
    expect(roleLabel({ kind: 'collaborator', titular: false })).toBe('Colaborador');
  });
});
