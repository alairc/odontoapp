import type { ClinicData, CurrentUser } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { addressLine, formatDocument } from './ClinicDataPage';

type Handlers = Parameters<typeof fakeApi>[0];

const CLINIC: ClinicData = {
  trade_name: 'Clínica Sorriso Vivo',
  commercial_phone: '(11) 3000-0000',
  time_zone: 'America/Sao_Paulo',
  commercial_address: { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: 'sala 12', district: 'Centro', city: 'São Paulo', state: 'SP' },
  contractor: {
    type: 'company',
    legal_name: 'Sorriso Vivo Odontologia Ltda.',
    document: '12345678000190',
    municipal_registration: null,
    fiscal_address: { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: null, district: 'Centro', city: 'São Paulo', state: 'SP' },
    invoice_email: 'financeiro@sorrisovivo.exemplo.com',
  },
  editable: true,
};

function renderClinic(user: CurrentUser, clinic: ClinicData, handlers: Handlers = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /clinic': () => Response.json({ data: clinic }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/clinica'] })} api={fake.api} />);

  return fake;
}

const sent = (requests: Request[], method: string, path: string) =>
  requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

async function retype(label: string, value: string) {
  const field = screen.getByLabelText(label);
  await userEvent.clear(field);
  if (value !== '') {
    await userEvent.type(field, value);
  }
}

describe('RN-IAM-007: clinic data', () => {
  it('RN-IAM-007: the titular sees the data to edit and the contractor read only', async () => {
    renderClinic(MARIA, CLINIC);

    expect(await screen.findByLabelText('Nome fantasia')).toHaveValue('Clínica Sorriso Vivo');
    expect(screen.getByRole('heading', { level: 1, name: 'Dados da clínica' })).toBeInTheDocument();
    expect(screen.getByLabelText('Telefone comercial')).toHaveValue('(11) 3000-0000');
    expect(screen.getByLabelText('Fuso horário')).toHaveValue('America/Sao_Paulo');
    expect(screen.getByLabelText('Fuso horário')).toHaveAccessibleDescription('Define o "hoje" da clínica: agenda, vencimentos e painel.');
    expect(screen.getByLabelText('CEP')).toHaveValue('01000-000');
    expect(screen.getByLabelText('Complemento (opcional)')).toHaveValue('sala 12');
    expect(screen.getByLabelText('UF')).toHaveValue('SP');
    expect(screen.getByLabelText('Nome fantasia')).not.toHaveAttribute('readonly');
    expect(screen.queryByText(/Só o titular da conta altera/)).not.toBeInTheDocument();

    const contractor = screen.getByRole('region', { name: 'Dados do contratante' });
    expect(within(contractor).getByText('Pessoa jurídica')).toBeInTheDocument();
    expect(within(contractor).getByText('12.345.678/0001-90')).toBeInTheDocument();
    expect(within(contractor).getByText('Não informada')).toBeInTheDocument();
    expect(within(contractor).getByText('Rua Exemplo, 100 · Centro · São Paulo/SP · 01000-000')).toBeInTheDocument();
    expect(within(contractor).queryByRole('textbox')).not.toBeInTheDocument();

    expect(screen.getByRole('region', { name: 'Salvar alterações' })).toHaveTextContent('Nenhuma alteração.');
    expect(screen.getByRole('button', { name: 'Salvar alterações' })).toBeDisabled();
  });

  it('RN-IAM-007: whoever is not the titular only reads, with no way to save', async () => {
    renderClinic(JULIANA, { ...CLINIC, editable: false });

    expect(await screen.findByText('Só o titular da conta altera estes dados. Você pode consultá-los.')).toBeInTheDocument();
    for (const label of ['Nome fantasia', 'Telefone comercial', 'CEP', 'Logradouro', 'Número', 'Complemento (opcional)', 'Bairro', 'Cidade']) {
      expect(screen.getByLabelText(label)).toHaveAttribute('readonly');
    }
    expect(screen.getByLabelText('Fuso horário')).toBeDisabled();
    expect(screen.getByLabelText('UF')).toBeDisabled();
    expect(screen.queryByRole('region', { name: 'Salvar alterações' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Salvar alterações' })).not.toBeInTheDocument();
  });

  it('RN-IAM-007: the titular changes the data; the bar counts the changes and the new name reaches the top', async () => {
    let current = CLINIC;
    let me = MARIA;
    const { requests } = renderClinic(MARIA, CLINIC, {
      'GET /clinic': () => Response.json({ data: current }),
      'GET /me': () => Response.json({ data: me, meta: { time_zone: current.time_zone } }),
      'PUT /clinic': async (request) => {
        const body = (await request.clone().json()) as Pick<ClinicData, 'trade_name' | 'commercial_phone' | 'time_zone' | 'commercial_address'>;
        current = { ...current, ...body };
        me = { ...me, clinic: { ...me.clinic, name: body.trade_name } };

        return new Response(null, { status: 204 });
      },
    });

    await screen.findByLabelText('Nome fantasia');
    await retype('Nome fantasia', 'Clínica Sorriso Vivo Centro');
    await retype('Complemento (opcional)', '');
    await userEvent.selectOptions(screen.getByLabelText('Fuso horário'), 'America/Manaus');
    await retype('Cidade', 'Manaus');
    await userEvent.selectOptions(screen.getByLabelText('UF'), 'AM');

    expect(screen.getByRole('region', { name: 'Salvar alterações' })).toHaveTextContent('5 alterações não salvas');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await screen.findByText('Dados salvos. O nome novo já aparece no topo da aplicação.')).toBeInTheDocument();
    expect(await bodyOf(sent(requests, 'PUT', '/clinic')[0])).toEqual({
      trade_name: 'Clínica Sorriso Vivo Centro',
      commercial_phone: '(11) 3000-0000',
      time_zone: 'America/Manaus',
      commercial_address: { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: null, district: 'Centro', city: 'Manaus', state: 'AM' },
    });
    expect(screen.getByLabelText('Nome fantasia')).toHaveValue('Clínica Sorriso Vivo Centro');
    expect(await screen.findByText('Clínica Sorriso Vivo Centro', { selector: 'header *' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Salvar alterações' })).toBeDisabled();
  });

  it('RN-IAM-007: "Descartar" brings back what is saved', async () => {
    const { requests } = renderClinic(MARIA, CLINIC);

    await screen.findByLabelText('Nome fantasia');
    await retype('Telefone comercial', '(11) 3999-9999');
    expect(screen.getByRole('region', { name: 'Salvar alterações' })).toHaveTextContent('1 alteração não salva');

    await userEvent.click(screen.getByRole('button', { name: 'Descartar' }));

    expect(screen.getByLabelText('Telefone comercial')).toHaveValue('(11) 3000-0000');
    expect(screen.getByRole('region', { name: 'Salvar alterações' })).toHaveTextContent('Nenhuma alteração.');
    expect(sent(requests, 'PUT', '/clinic')).toHaveLength(0);
  });

  it('RN-GER-008: every violation shows on its field at once, the address ones included', async () => {
    renderClinic(MARIA, CLINIC, {
      'PUT /clinic': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'trade_name', code: 'REQUIRED', message: 'Informe o nome fantasia.' },
          { field: 'commercial_phone', code: 'PHONE_INVALID', message: 'Telefone inválido.' },
          { field: 'time_zone', code: 'TIME_ZONE_INVALID', message: 'Fuso horário inválido.' },
          { field: 'commercial_address.cep', code: 'CEP_INVALID', message: 'CEP inválido.' },
          { field: 'commercial_address.state', code: 'STATE_INVALID', message: 'UF inválida.' },
        ]),
    });

    await screen.findByLabelText('Nome fantasia');
    await retype('Nome fantasia', 'X');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Corrija os campos indicados.');
    expect(screen.getByLabelText('Nome fantasia')).toHaveAccessibleDescription(expect.stringContaining('Informe o nome fantasia.'));
    expect(screen.getByLabelText('Telefone comercial')).toHaveAccessibleDescription('Telefone inválido.');
    expect(screen.getByLabelText('Fuso horário')).toHaveAccessibleDescription(expect.stringContaining('Fuso horário inválido.'));
    expect(screen.getByLabelText('CEP')).toHaveAccessibleDescription('CEP inválido.');
    expect(screen.getByLabelText('UF')).toHaveAccessibleDescription('UF inválida.');
    expect(screen.getByLabelText('CEP')).toHaveAttribute('aria-invalid', 'true');
  });

  it('RN-IAM-007: if the server refuses (no longer the titular), its message shows', async () => {
    renderClinic(MARIA, CLINIC, {
      'PUT /clinic': () => problem(403, 'CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.'),
    });

    await screen.findByLabelText('Nome fantasia');
    await retype('Bairro', 'Jardins');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Só o titular da conta altera os dados da clínica.');
  });

  it('RN-GER-003: a time zone outside the Brazilian list still shows as chosen', async () => {
    renderClinic(MARIA, { ...CLINIC, time_zone: 'Europe/Lisbon' });

    expect(await screen.findByLabelText('Fuso horário')).toHaveValue('Europe/Lisbon');
  });
});

describe('RN-IAM-007: contractor formatting', () => {
  it('RN-IAM-007: CPF and CNPJ get their mask; anything else stays as it came', () => {
    expect(formatDocument('individual', '12345678909')).toBe('123.456.789-09');
    expect(formatDocument('company', '12ABC34501DE35')).toBe('12.ABC.345/01DE-35');
    expect(formatDocument('company', '123')).toBe('123');
    expect(addressLine({ ...CLINIC.commercial_address })).toBe('Rua Exemplo, 100, sala 12 · Centro · São Paulo/SP · 01000-000');
  });
});
