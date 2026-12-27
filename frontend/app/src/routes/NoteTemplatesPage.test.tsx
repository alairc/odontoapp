import type { ExamGroup, NoteTemplateCategory } from '@odontoapp/api-client';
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

const GROUPS: ExamGroup[] = [
  {
    id: 'g1',
    name: 'Radiografias',
    version: 4,
    exams: [
      { id: 'e1', name: 'Radiografia panorâmica', active: true },
      { id: 'e2', name: 'Radiografia oclusal', active: false },
    ],
  },
  { id: 'g2', name: 'Cirúrgico', version: 1, exams: [] },
];

async function openExams(keys: string[] = ['catalog.manage'], extra: Parameters<typeof fakeApi>[0] = {}) {
  const fake = renderPage(keys, MARIA, { 'GET /exam-groups': () => Response.json({ data: GROUPS }), ...extra });
  await userEvent.click(await screen.findByRole('tab', { name: 'Exames' }));

  return fake;
}

describe('RN-PRO-020: exam catalog', () => {
  it('RN-PRO-020: lists the groups with their exams, situation and how many are active', async () => {
    await openExams();

    const group = await screen.findByRole('region', { name: 'Radiografias' });
    expect(within(group).getByText('1 de 2 ativos')).toBeInTheDocument();
    const rows = within(within(group).getByRole('list', { name: 'Exames de Radiografias' })).getAllByRole('listitem');
    const [active, inactive] = rows as [HTMLElement, HTMLElement];
    expect(active).toHaveTextContent('Radiografia panorâmicaAtivo');
    expect(inactive).toHaveTextContent('Radiografia oclusalInativo');
    expect(within(inactive).queryByRole('button', { name: 'Editar' })).not.toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Cirúrgico' })).getByText('Nenhum exame neste grupo ainda.')).toBeInTheDocument();
    expect(screen.getByText('Exame inativo some das novas solicitações e continua nas antigas.')).toBeInTheDocument();
  });

  it('D-082: an exam is inactivated or reactivated with the version of the group, never deleted', async () => {
    const fake = await openExams(['catalog.manage'], {
      'PUT /exam-groups/g1/exams/e1': () => Response.json({ data: GROUPS[0] }),
      'PUT /exam-groups/g1/exams/e2': () => Response.json({ data: GROUPS[0] }),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Inativar Radiografia panorâmica' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 4, name: 'Radiografia panorâmica', active: false });

    await userEvent.click(screen.getByRole('button', { name: 'Reativar Radiografia oclusal' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 4, name: 'Radiografia oclusal', active: true });
    expect(screen.queryByRole('button', { name: /Excluir .*panorâmica/ })).not.toBeInTheDocument();
  });

  it('RN-PRO-020: renaming an exam shows the server message when the name is refused', async () => {
    const fake = await openExams(['catalog.manage'], {
      'PUT /exam-groups/g1/exams/e1': () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'name', code: 'CATALOG_NAME_TOO_SHORT', message: 'O nome precisa ter pelo menos 5 caracteres.' }]),
    });

    const group = await screen.findByRole('region', { name: 'Radiografias' });
    await userEvent.click(within(group).getByRole('button', { name: 'Editar' }));
    await userEvent.clear(within(group).getByLabelText('Nome do exame'));
    await userEvent.type(within(group).getByLabelText('Nome do exame'), 'Rx');
    await userEvent.click(within(group).getByRole('button', { name: 'Salvar' }));

    expect(await within(group).findByText('O nome precisa ter pelo menos 5 caracteres.')).toBeInTheDocument();
    expect(await sent(fake, 'PUT')).toEqual({ version: 4, name: 'Rx', active: true });
  });

  it('RN-PRO-020: a new exam goes into the chosen group, with its version', async () => {
    const fake = await openExams(['catalog.manage'], { 'POST /exam-groups/g2/exams': () => Response.json({ data: GROUPS[1] }, { status: 201 }) });

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo exame' }));
    const dialog = screen.getByRole('dialog', { name: 'Novo exame' });
    await userEvent.selectOptions(within(dialog).getByLabelText('Grupo'), 'g2');
    await userEvent.type(within(dialog).getByLabelText('Nome do exame'), 'Biópsia incisional');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Adicionar exame' }));

    expect(await sent(fake, 'POST')).toEqual({ version: 1, name: 'Biópsia incisional' });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('D-082: a new group, a rename, and only an empty group can be removed', async () => {
    const fake = await openExams(['catalog.manage'], {
      'POST /exam-groups': () => Response.json({ data: { id: 'g3', name: 'Fotografias', version: 1, exams: [] } }, { status: 201 }),
      'PUT /exam-groups/g1': () => Response.json({ data: GROUPS[0] }),
      'DELETE /exam-groups/g2': () => new Response(null, { status: 204 }),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Novo grupo' }));
    const dialog = screen.getByRole('dialog', { name: 'Novo grupo de exames' });
    await userEvent.type(within(dialog).getByLabelText('Nome do grupo'), 'Fotografias');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Criar grupo' }));
    expect(await sent(fake, 'POST')).toEqual({ name: 'Fotografias' });

    const radiografias = screen.getByRole('region', { name: 'Radiografias' });
    expect(within(radiografias).queryByRole('button', { name: 'Excluir grupo' })).not.toBeInTheDocument();
    await userEvent.click(within(radiografias).getByRole('button', { name: 'Renomear' }));
    await userEvent.clear(within(radiografias).getByLabelText('Nome do grupo'));
    await userEvent.type(within(radiografias).getByLabelText('Nome do grupo'), 'Raios X');
    await userEvent.click(within(radiografias).getByRole('button', { name: 'Salvar' }));
    expect(await sent(fake, 'PUT')).toEqual({ version: 4, name: 'Raios X' });

    await userEvent.click(within(screen.getByRole('region', { name: 'Cirúrgico' })).getByRole('button', { name: 'Excluir grupo' }));
    await userEvent.click(within(screen.getByRole('alertdialog', { name: 'Excluir o grupo Cirúrgico?' })).getByRole('button', { name: 'Excluir grupo' }));
    expect(await sent(fake, 'DELETE')).toEqual({ version: 1 });
  });

  it('RN-PRO-020: without catalog.manage the catalog only reads', async () => {
    await openExams([]);

    await screen.findByRole('region', { name: 'Radiografias' });
    expect(screen.queryByRole('button', { name: 'Novo grupo' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Inativar/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Renomear' })).not.toBeInTheDocument();
  });
});
