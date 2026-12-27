import type { PrescriptionTemplate } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

const item = (template: Omit<PrescriptionTemplate, 'as_item'>): PrescriptionTemplate => ({
  ...template,
  as_item: { medication: template.name, concentration: template.concentration, presentation: template.presentation, posology: template.posology, use: template.use },
});

const TEMPLATES: PrescriptionTemplate[] = [
  item({ id: 't1', name: 'Dipirona 500 mg', use: 'internal', concentration: '500 mg', presentation: 'Comprimido', posology: '1 comprimido a cada 6 h, se dor', description: 'Não exceder 4 comprimidos por dia.', version: 2 }),
  item({ id: 't2', name: 'Clorexidina 0,12%', use: 'external', concentration: null, presentation: null, posology: null, description: null, version: 1 }),
];

function renderPage(keys: string[] = ['catalog.manage'], user = MARIA, extra: Parameters<typeof fakeApi>[0] = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /note-templates': () => Response.json({ data: [] }),
    'GET /prescription-templates': () => Response.json({ data: TEMPLATES }),
    ...extra,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/modelos-prontuario'] })} api={fake.api} />);

  return fake;
}

const sent = async (fake: ReturnType<typeof fakeApi>, method: string) => bodyOf(fake.requests.filter((request) => request.method === method).at(-1));

async function openTab() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Receita' }));
}

describe('RN-PRO-040: prescription templates', () => {
  it('RN-PRO-040: the tab Receita lists each template with its use, posology, concentration, presentation and description', async () => {
    renderPage();
    await openTab();

    const list = await screen.findByRole('list', { name: 'Modelos de receita' });
    const dipirona = within(list).getByRole('listitem', { name: 'Dipirona 500 mg' });
    expect(within(dipirona).getByText('Uso interno')).toBeInTheDocument();
    expect(within(dipirona).getByText('1 comprimido a cada 6 h, se dor')).toBeInTheDocument();
    expect(within(dipirona).getByText('500 mg · Comprimido')).toBeInTheDocument();
    expect(within(dipirona).getByText('Não exceder 4 comprimidos por dia.')).toBeInTheDocument();
    expect(within(within(list).getByRole('listitem', { name: 'Clorexidina 0,12%' })).getByText('Uso externo')).toBeInTheDocument();
    expect(screen.getByText(/O atestado não é mais um modelo de receita/)).toBeInTheDocument();
  });

  it('RN-PRO-040: a new template sends every field, blank optional ones as null', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'POST /prescription-templates': () => Response.json({ data: TEMPLATES[0] }, { status: 201 }) });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo modelo' }));
    const dialog = screen.getByRole('dialog', { name: 'Novo modelo de receita' });
    await userEvent.type(within(dialog).getByLabelText('Nome'), 'Ibuprofeno 600 mg');
    await userEvent.click(within(dialog).getByRole('radio', { name: 'Externo' }));
    await userEvent.click(within(dialog).getByRole('radio', { name: 'Interno' }));
    await userEvent.type(within(dialog).getByLabelText('Concentração (opcional)'), '600 mg');
    await userEvent.type(within(dialog).getByLabelText(/^Posologia/), '1 comprimido a cada 8 h');
    await userEvent.type(within(dialog).getByLabelText(/^Apresentação/), '   ');
    expect(within(dialog).getByText('23 / 1.000 caracteres')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar modelo' }));

    expect(await sent(fake, 'POST')).toEqual({ name: 'Ibuprofeno 600 mg', use: 'internal', concentration: '600 mg', presentation: null, posology: '1 comprimido a cada 8 h', description: null });
    expect(await screen.findByRole('list', { name: 'Modelos de receita' })).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('RN-PRO-040: editing sends the version seen; every broken field shows its message at once', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'PUT /prescription-templates/t1': () =>
        problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
          { field: 'name', code: 'PRESCRIPTION_TEMPLATE_DUPLICATED', message: 'Já existe um modelo de receita com este nome.' },
          { field: 'posology', code: 'PRESCRIPTION_TEXT_TOO_LONG', message: 'O texto pode ter no máximo 1.000 caracteres.' },
        ]),
    });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Editar Dipirona 500 mg' }));
    const dialog = screen.getByRole('dialog', { name: 'Editar modelo' });
    expect(within(dialog).getByLabelText('Nome')).toHaveValue('Dipirona 500 mg');
    expect(within(dialog).getByRole('radio', { name: 'Interno' })).toBeChecked();
    await userEvent.click(within(dialog).getByRole('radio', { name: 'Externo' }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar modelo' }));

    expect(await within(dialog).findByText('Já existe um modelo de receita com este nome.')).toBeInTheDocument();
    expect(within(dialog).getByText('O texto pode ter no máximo 1.000 caracteres.')).toBeInTheDocument();
    expect(await sent(fake, 'PUT')).toEqual({
      name: 'Dipirona 500 mg',
      use: 'external',
      concentration: '500 mg',
      presentation: 'Comprimido',
      posology: '1 comprimido a cada 6 h, se dor',
      description: 'Não exceder 4 comprimidos por dia.',
      version: 2,
    });
  });

  it('RN-PRO-040: a refusal without violations shows the problem in the dialog', async () => {
    renderPage(['catalog.manage'], MARIA, { 'PUT /prescription-templates/t2': () => problem(409, 'VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.') });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Editar Clorexidina 0,12%' }));
    const dialog = screen.getByRole('dialog', { name: 'Editar modelo' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar modelo' }));

    expect(await within(dialog).findByText('Este registro foi alterado por outra pessoa. Recarregue e tente de novo.')).toBeInTheDocument();
  });

  it('RN-PRO-040: removing asks first, says it is for good, and sends the version seen', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'DELETE /prescription-templates/t1': () => new Response(null, { status: 204 }) });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Remover Dipirona 500 mg' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Remover o modelo Dipirona 500 mg?' });
    expect(within(dialog).getByText(/sai do catálogo de vez/)).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remover modelo' }));

    expect(await sent(fake, 'DELETE')).toEqual({ version: 2 });
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
  });

  it('RN-PRO-040: without catalog.manage the templates are only read', async () => {
    renderPage([], JULIANA);
    await openTab();

    expect(await screen.findByRole('list', { name: 'Modelos de receita' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Novo modelo' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Editar / })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Remover / })).not.toBeInTheDocument();
  });

  it('RN-PRO-040: an empty catalog says how to start', async () => {
    renderPage(['catalog.manage'], MARIA, { 'GET /prescription-templates': () => Response.json({ data: [] }) });
    await openTab();
    expect(await screen.findByText('Nenhum modelo de receita ainda. Crie o primeiro em "Novo modelo".')).toBeInTheDocument();
  });

  it('RN-PRO-040: a failure to load shows its message', async () => {
    renderPage([], JULIANA, { 'GET /prescription-templates': () => problem(403, 'FORBIDDEN', 'Você não tem permissão para esta ação.') });
    await openTab();
    expect(await screen.findByText('Você não tem permissão para esta ação.')).toBeInTheDocument();
  });
});
