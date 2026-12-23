import type { NoteTemplateCategory } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

const CATEGORIES: NoteTemplateCategory[] = [
  { id: 'c1', name: 'Cirurgia', phrases: ['Exodontia simples', 'Remoção de sutura'], version: 3 },
  { id: 'c2', name: 'Endodontia', phrases: ['Abertura endodôntica'], version: 1 },
];

function renderPage(keys: string[] = ['catalog.manage'], user = MARIA, extra: Parameters<typeof fakeApi>[0] = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /note-templates': () => Response.json({ data: CATEGORIES }),
    ...extra,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/modelos-prontuario'] })} api={fake.api} />);

  return fake;
}

const sent = async (fake: ReturnType<typeof fakeApi>, method: string) => bodyOf(fake.requests.filter((request) => request.method === method).at(-1));

describe('RN-PRO-003: evolution templates', () => {
  it('RN-PRO-003: lists the categories with how many phrases each has, and the phrases of the chosen one', async () => {
    renderPage();

    const nav = await screen.findByRole('navigation', { name: 'Categorias' });
    expect(within(nav).getByRole('button', { name: /^Cirurgia/ })).toHaveAttribute('aria-current', 'true');
    expect(within(nav).getByRole('button', { name: /^Cirurgia/ })).toHaveTextContent('Cirurgia2');
    expect(within(screen.getByRole('list', { name: 'Frases de Cirurgia' })).getAllByRole('listitem')).toHaveLength(2);

    await userEvent.click(within(nav).getByRole('button', { name: /^Endodontia/ }));
    expect(screen.getByRole('heading', { level: 2, name: 'Endodontia' })).toBeInTheDocument();
    expect(screen.getByText('Abertura endodôntica')).toBeInTheDocument();
  });

  it('RN-PRO-003: adding, editing and removing a phrase save the whole category with the version seen', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'PUT /note-templates/c1': () => Response.json({ data: CATEGORIES[0] }) });

    await userEvent.type(await screen.findByLabelText('Nova frase'), 'Sutura com fio de seda 4-0.');
    await userEvent.click(screen.getByRole('button', { name: '+ Adicionar frase' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 3, name: 'Cirurgia', phrases: ['Exodontia simples', 'Remoção de sutura', 'Sutura com fio de seda 4-0.'] });

    await userEvent.click(screen.getByRole('button', { name: 'Remover a frase: Exodontia simples' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 3, name: 'Cirurgia', phrases: ['Remoção de sutura'] });

    const rows = within(screen.getByRole('list', { name: 'Frases de Cirurgia' })).getAllByRole('listitem');
    await userEvent.click(within(rows[1] as HTMLElement).getByRole('button', { name: 'Editar' }));
    const field = screen.getByLabelText('Frase');
    await userEvent.clear(field);
    await userEvent.type(field, 'Remoção dos pontos');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 3, name: 'Cirurgia', phrases: ['Exodontia simples', 'Remoção dos pontos'] });
  });

  it('RN-PRO-003: a duplicated name comes back with its message', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /note-templates': () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'name', code: 'TEMPLATE_CATEGORY_DUPLICATED', message: 'Já existe uma categoria com este nome.' }]),
    });

    await userEvent.click(await screen.findByRole('button', { name: '+ Nova categoria' }));
    const form = screen.getByRole('form', { name: 'Nova categoria' });
    await userEvent.type(within(form).getByLabelText('Nome da categoria'), 'cirurgia');
    await userEvent.click(within(form).getByRole('button', { name: 'Criar' }));

    expect(await within(form).findByText('Já existe uma categoria com este nome.')).toBeInTheDocument();
    expect(await sent(fake, 'POST')).toEqual({ name: 'cirurgia', phrases: [] });
  });

  it('RN-PRO-003: removing a category asks first and sends the version seen', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'DELETE /note-templates/c1': () => new Response(null, { status: 204 }) });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir categoria' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Excluir a categoria Cirurgia?' });
    expect(within(dialog).getByText(/As 2 frases dela também saem\./)).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir categoria' }));

    expect(await sent(fake, 'DELETE')).toEqual({ version: 3 });
  });

  it('RN-PRO-003: without catalog.manage the templates are only read', async () => {
    renderPage([], JULIANA);

    expect(await screen.findByText('Exodontia simples')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Nova categoria' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Nova frase')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Editar' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Excluir categoria' })).not.toBeInTheDocument();
  });
});
