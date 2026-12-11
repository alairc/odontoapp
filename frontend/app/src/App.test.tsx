import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from './App';

function renderAt(path: string) {
  render(<App history={createMemoryHistory({ initialEntries: [path] })} />);
}

describe('ADR-0006: routes of the application', () => {
  it.each([
    ['/', 'OdontoApp'],
    ['/entrar', 'Entrar'],
    ['/conta-suspensa', 'Conta suspensa'],
    ['/nao-existe', 'Página não encontrada'],
  ])('ADR-0006: %s shows "%s"', async (path, title) => {
    renderAt(path);

    expect(await screen.findByRole('heading', { level: 1, name: title })).toBeInTheDocument();
  });

  it('ADR-0006: the not found page leads back to the start, and the brand links home', async () => {
    renderAt('/nao-existe');

    await userEvent.click(await screen.findByRole('link', { name: 'Voltar ao início' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'OdontoApp' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'OdontoApp' })).toHaveAttribute('href', '/');
  });
});
