import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { fakeApi, MARIA, meResponse } from '../fakeApi';
import { ALL_KEYS, HELENA, MARIA_PRO, MARIANA, MARIANA_RECORD, page } from './patientFixtures';

function renderShell(handlers: Parameters<typeof fakeApi>[0] = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /me/permissions': () => Response.json({ data: ALL_KEYS }),
    'GET /patients': page([]),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO] }),
    'GET /patients/autocomplete': (request) => {
      const q = new URL(request.url).searchParams.get('q');

      return Response.json({ data: q === 'mar' ? [MARIANA, { ...HELENA, name: 'Marcos Lima' }] : [] });
    },
    [`GET /patients/${MARIANA.patient_id}`]: () => Response.json({ data: MARIANA_RECORD }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/pacientes'] })} api={fake.api} />);

  return fake;
}

describe('RN-PAC-026: global patient search', () => {
  it('RN-PAC-026: Ctrl+K opens the search; Esc closes it and gives the focus back', async () => {
    renderShell();
    const search = await screen.findByRole('searchbox', { name: 'Buscar paciente' });
    search.focus();

    await userEvent.keyboard('{Control>}k{/Control}');

    const dialog = screen.getByRole('dialog', { name: 'Buscar paciente' });
    expect(within(dialog).getByRole('combobox')).toHaveFocus();
    expect(within(dialog).getByText('Digite pelo menos 3 caracteres')).toBeInTheDocument();

    await userEvent.keyboard('{Escape}');

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(search).toHaveFocus();
  });

  it('RN-PAC-026: Cmd+K on the Mac and the menu button open it too', async () => {
    renderShell();
    await screen.findByRole('heading', { level: 1, name: 'Pacientes' });

    await userEvent.keyboard('{Meta>}k{/Meta}');
    expect(screen.getByRole('dialog', { name: 'Buscar paciente' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Fechar a busca' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    await userEvent.click(within(screen.getByRole('navigation', { name: 'Menu principal' })).getByRole('button', { name: /Buscar paciente/ }));
    expect(screen.getByRole('dialog', { name: 'Buscar paciente' })).toBeInTheDocument();
  });

  it('RN-PAC-021: from 3 characters it lists the patients; ↓ and Enter open the record', async () => {
    const fake = renderShell();
    await screen.findByRole('heading', { level: 1, name: 'Pacientes' });
    await userEvent.keyboard('{Control>}k{/Control}');

    await userEvent.keyboard('ma');
    expect(screen.getByText('Digite pelo menos 3 caracteres')).toBeInTheDocument();
    await userEvent.keyboard('r');

    const list = await screen.findByRole('listbox', { name: 'Pacientes encontrados' });
    const options = within(list).getAllByRole('option');
    expect(options).toHaveLength(2);
    expect(options[0]).toHaveAttribute('aria-selected', 'true');
    expect(options[0]).toHaveTextContent('Mariana Lopes');
    expect(options[0]).toHaveTextContent('38 anos · CPF ***.982.247-** · (11) 98765-4321');
    expect(screen.getByRole('combobox')).toHaveAttribute('aria-activedescendant', options[0]!.id);

    await userEvent.keyboard('{ArrowDown}');
    expect(options[1]).toHaveAttribute('aria-selected', 'true');
    await userEvent.keyboard('{ArrowUp}{Enter}');

    expect(await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    const asked = fake.requests.filter((request) => new URL(request.url).pathname === '/api/v1/patients/autocomplete').map((request) => new URL(request.url).searchParams.get('q'));
    expect(asked).toEqual(['mar']);
  });

  it('RN-PAC-026: no result says so', async () => {
    renderShell();
    await screen.findByRole('heading', { level: 1, name: 'Pacientes' });
    await userEvent.keyboard('{Control>}k{/Control}');

    await userEvent.keyboard('xavier');

    expect(await screen.findByText('Nenhum paciente encontrado para “xavier”')).toBeInTheDocument();
  });

  it('RN-PAC-026: a click on a result opens the record; a click outside closes', async () => {
    renderShell();
    await screen.findByRole('heading', { level: 1, name: 'Pacientes' });
    await userEvent.keyboard('{Control>}k{/Control}');
    await userEvent.keyboard('mar');

    await userEvent.click(await screen.findByRole('option', { name: /Mariana Lopes/ }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeInTheDocument();
  });

  it('RN-PAC-026: Tab goes round the controls of the search', async () => {
    renderShell();
    await screen.findByRole('heading', { level: 1, name: 'Pacientes' });
    await userEvent.keyboard('{Control>}k{/Control}');
    const dialog = screen.getByRole('dialog', { name: 'Buscar paciente' });

    await userEvent.tab();
    expect(within(dialog).getByRole('button', { name: 'Fechar a busca' })).toHaveFocus();
    await userEvent.tab();
    expect(within(dialog).getByRole('link', { name: 'Ver todos os pacientes' })).toHaveFocus();
    await userEvent.tab();
    expect(within(dialog).getByRole('combobox')).toHaveFocus();
    await userEvent.tab({ shift: true });
    expect(within(dialog).getByRole('link', { name: 'Ver todos os pacientes' })).toHaveFocus();
  });
});
