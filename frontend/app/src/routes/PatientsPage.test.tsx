import type { CurrentUser } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, HELENA, MARIANA, MARIANA_RECORD, page } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

function renderList(user: CurrentUser = MARIA, handlers: Handlers = {}, keys: string[] = ALL_KEYS) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /patients': page([HELENA, MARIANA]),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/pacientes'] })} api={fake.api} />);

  return fake;
}

const queries = (requests: Request[]) =>
  requests.filter((request) => request.method === 'GET' && new URL(request.url).pathname === '/api/v1/patients').map((request) => new URL(request.url).searchParams);

describe('RN-PAC-022: patient list', () => {
  it('RN-PAC-022: lists the patients as the server orders them, with masked CPF, mobile and age', async () => {
    renderList();

    const list = await screen.findByRole('list', { name: 'Pacientes' });
    const rows = within(list).getAllByRole('listitem');
    expect(rows).toHaveLength(2);
    expect(within(rows[0]!).getByRole('link', { name: 'Helena Duarte' })).toHaveAttribute('href', `/pacientes/${HELENA.patient_id}`);
    expect(rows[0]).toHaveTextContent('Sem data de nascimento');
    expect(rows[1]).toHaveTextContent('38 anos');
    expect(rows[1]).toHaveTextContent('***.982.247-**');
    expect(rows[1]).toHaveTextContent('(11) 98765-4321');
    expect(screen.getByRole('heading', { level: 1, name: 'Pacientes' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Novo paciente' })).toHaveAttribute('href', '/pacientes/novo');
    expect(screen.getByText('Mostrando 2 pacientes · 25 por vez')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Mostrar mais pacientes' })).not.toBeInTheDocument();
    expect(within(screen.getByRole('navigation', { name: 'Menu principal' })).getByRole('link', { name: 'Pacientes' })).toHaveAttribute('aria-current', 'page');
  });

  it('RN-GER-007: the next 25 come by the cursor the server gave', async () => {
    let calls = 0;
    const fake = renderList(MARIA, {
      'GET /patients': (request) => {
        calls += 1;

        return new URL(request.url).searchParams.get('cursor') === 'c2' ? page([MARIANA])() : page([HELENA], 'c2')();
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Mostrar mais pacientes' }));

    expect(await screen.findByRole('link', { name: 'Mariana Lopes' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Helena Duarte' })).toBeInTheDocument();
    expect(queries(fake.requests).map((query) => query.get('cursor'))).toEqual([null, 'c2']);
    expect(calls).toBe(2);
    expect(screen.queryByRole('button', { name: 'Mostrar mais pacientes' })).not.toBeInTheDocument();
  });

  it('RN-PAC-020: the search goes to the server after a pause and says what it found', async () => {
    const fake = renderList(MARIA, {
      'GET /patients': (request) => (new URL(request.url).searchParams.get('q') === 'mari' ? page([MARIANA])() : page([HELENA, MARIANA])()),
    });
    await screen.findByRole('link', { name: 'Helena Duarte' });

    await userEvent.type(screen.getByRole('searchbox', { name: 'Buscar paciente' }), 'mari');

    expect(await screen.findByText('1 paciente encontrado para "mari". A busca ignora acentos e maiúsculas.')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Helena Duarte' })).not.toBeInTheDocument();
    expect(queries(fake.requests).map((query) => query.get('q'))).toEqual([null, 'mari']);
  });

  it('RN-PAC-020: a search without result says how to search and offers the registration', async () => {
    renderList(MARIA, { 'GET /patients': (request) => (new URL(request.url).searchParams.get('q') ? page([])() : page([HELENA])()) });
    await screen.findByRole('link', { name: 'Helena Duarte' });

    await userEvent.type(screen.getByRole('searchbox', { name: 'Buscar paciente' }), 'xavier');

    expect(await screen.findByText('Nenhum paciente encontrado para "xavier"')).toBeInTheDocument();
    expect(screen.getByText('Nenhum resultado. A busca aceita nome, CPF com ou sem pontuação, celular ou e-mail.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Cadastrar paciente' })).toHaveAttribute('href', '/pacientes/novo');
  });

  it('RN-PAC-002: a clinic without patients invites the first registration', async () => {
    renderList(MARIA, { 'GET /patients': page([]) });

    expect(await screen.findByText('Nenhum paciente cadastrado ainda')).toBeInTheDocument();
    expect(screen.getByText('Cadastre o primeiro paciente: só o nome é obrigatório.')).toBeInTheDocument();
  });

  it('RN-IAM-020: without patients.manage and patients.delete there is no registration nor removal', async () => {
    renderList(JULIANA, {}, ['users.view']);

    await screen.findByRole('link', { name: 'Helena Duarte' });
    expect(screen.queryByRole('link', { name: 'Novo paciente' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Excluir/ })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Abrir ficha de Helena Duarte' })).toBeInTheDocument();
  });

  it('RN-PAC-030: removing asks first, then the patient leaves the list', async () => {
    let removed = false;
    const fake = renderList(MARIA, {
      'GET /patients': () => (removed ? page([HELENA]) : page([HELENA, MARIANA]))(),
      'DELETE /patients/0193b4c2-0000-7000-8000-0000000000a1': () => {
        removed = true;

        return new Response(null, { status: 204 });
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir Mariana Lopes' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Excluir Mariana Lopes?' });
    expect(dialog).toHaveTextContent('O paciente some das listas e das buscas. A ficha e o prontuário continuam guardados pelo prazo legal.');

    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir paciente' }));

    expect(await screen.findByText('Mariana Lopes foi excluído. A ficha continua guardada.')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Mariana Lopes' })).not.toBeInTheDocument();
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(fake.requests.some((request) => request.method === 'DELETE')).toBe(true);
  });

  it('RN-PAC-030: canceling keeps the patient; an error of the server shows in the dialog', async () => {
    const fake = renderList(MARIA, {
      'DELETE /patients/0193b4c2-0000-7000-8000-0000000000a1': () => problem(409, 'PATIENT_REMOVED', 'Este paciente foi excluído.'),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir Mariana Lopes' }));
    await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(fake.requests.some((request) => request.method === 'DELETE')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Excluir Mariana Lopes' }));
    await userEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Excluir paciente' }));

    expect(await within(screen.getByRole('alertdialog')).findByText('Este paciente foi excluído.')).toBeInTheDocument();
  });

  it('RN-PAC-031: the dialog lists the appointments and the plans that stop the removal', async () => {
    const title = 'O paciente tem agendamentos futuros. Cancele ou remarque antes de excluir.';
    renderList(MARIA, {
      'DELETE /patients/0193b4c2-0000-7000-8000-0000000000a1': () =>
        Response.json(
          {
            type: 'about:blank',
            title: 'Regra de negócio',
            status: 422,
            detail: title,
            code: 'PATIENT_HAS_UPCOMING_APPOINTMENTS',
            violations: [],
            correlation_id: null,
            reasons: [
              { code: 'PATIENT_HAS_UPCOMING_APPOINTMENTS', message: title, appointment_id: 'x', professional_id: 'y', date: '2027-01-04', start: '09:00', end: '10:00' },
              { code: 'PATIENT_HAS_OPEN_INSTALLMENTS', message: 'O plano 2026-001 tem 3 parcelas em aberto.', plan_id: 'z', plan_number: '2026-001' },
            ],
          },
          { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
        ),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Excluir Mariana Lopes' }));
    const dialog = screen.getByRole('alertdialog');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir paciente' }));

    expect(await within(dialog).findByText(title)).toBeInTheDocument();
    expect(within(dialog).getByText('O plano 2026-001 tem 3 parcelas em aberto.')).toBeInTheDocument();
    expect(within(dialog).getByText(/^Agendamento em .*09:00–10:00\.$/)).toBeInTheDocument();
  });

  it('RN-PAC-022: a failure of the list says so', async () => {
    renderList(MARIA, { 'GET /patients': () => problem(422, 'CURSOR_INVALID', 'A página pedida não existe. Recarregue a lista.') });

    expect(await screen.findByText('A página pedida não existe. Recarregue a lista.')).toBeInTheDocument();
  });

  it('RN-PAC-023: the name opens the record', async () => {
    renderList(MARIA, { 'GET /patients/0193b4c2-0000-7000-8000-0000000000a1': () => Response.json({ data: MARIANA_RECORD }), 'GET /professionals': () => Response.json({ data: [] }) });

    await userEvent.click(await screen.findByRole('link', { name: 'Mariana Lopes' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' })).toBeInTheDocument();
  });
});
