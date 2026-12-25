import type { ClinicData, CurrentUser, PaperSize } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

const CLINIC: ClinicData = {
  trade_name: 'Clínica Sorriso Vivo',
  commercial_phone: '(11) 3000-0000',
  time_zone: 'America/Sao_Paulo',
  commercial_address: { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: null, district: 'Centro', city: 'São Paulo', state: 'SP' },
  contractor: {
    type: 'company',
    legal_name: 'Sorriso Vivo Odontologia Ltda.',
    document: '12345678000190',
    municipal_registration: null,
    fiscal_address: { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: null, district: 'Centro', city: 'São Paulo', state: 'SP' },
    invoice_email: 'financeiro@sorrisovivo.exemplo.com',
  },
  logo: null,
  document_settings: { paper_size: 'A5' },
  editable: true,
};

function renderClinic(user: CurrentUser, clinic: ClinicData, put?: (request: Request) => Response) {
  let paper: PaperSize = clinic.document_settings.paper_size;
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /clinic': () => Response.json({ data: { ...clinic, document_settings: { paper_size: paper } } }),
    'PUT /clinic/document-settings': async (request) => {
      if (put) return put(request);
      paper = ((await bodyOf(request)) as { paper_size: PaperSize }).paper_size;

      return new Response(null, { status: 204 });
    },
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/clinica'] })} api={fake.api} />);

  return fake;
}

const card = async () => within(await screen.findByRole('region', { name: 'Impressão de documentos' }));

describe('RN-PRO-045: paper of the documents', () => {
  it('RN-PRO-045: shows the paper chosen, A5 by default, with a preview of the sheet', async () => {
    renderClinic(MARIA, CLINIC);

    const paper = await card();
    expect(paper.getByRole('radio', { name: /A5 retrato/ })).toBeChecked();
    expect(paper.getByRole('radio', { name: /A4 retrato/ })).not.toBeChecked();
    expect(paper.getByText('Meia folha. Padrão atual.')).toBeInTheDocument();
    expect(paper.getByText('Meia folha A5, só com o nome fantasia.')).toBeInTheDocument();
  });

  it('RN-PRO-045: the titular changes it at once, and the page reloads the clinic', async () => {
    const fake = renderClinic(MARIA, { ...CLINIC, logo: { id: 'l1', type: 'png', media_type: 'image/png', size_bytes: 1024, uploaded_at: '2026-12-20T12:00:00Z' } });

    const paper = await card();
    expect(paper.getByText('Meia folha A5, com logotipo.')).toBeInTheDocument();
    await userEvent.click(paper.getByRole('radio', { name: /A4 retrato/ }));

    expect(await paper.findByRole('status')).toHaveTextContent('Salvo. Os próximos PDFs já saem em A4.');
    expect(paper.getByRole('radio', { name: /A4 retrato/ })).toBeChecked();
    expect(paper.getByText('Folha A4, com logotipo.')).toBeInTheDocument();
    expect(await bodyOf(fake.requests.find((request) => request.method === 'PUT'))).toEqual({ paper_size: 'A4' });
    expect(fake.requests.filter((request) => request.method === 'GET' && new URL(request.url).pathname === '/api/v1/clinic')).toHaveLength(2);
  });

  it('RN-PRO-045: a refusal shows its message and keeps the paper as it was', async () => {
    renderClinic(MARIA, CLINIC, () => problem(403, 'CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.'));

    const paper = await card();
    await userEvent.click(paper.getByRole('radio', { name: /A4 retrato/ }));

    expect(await paper.findByText('Só o titular da conta altera os dados da clínica.')).toBeInTheDocument();
    expect(paper.getByRole('radio', { name: /A5 retrato/ })).toBeChecked();
    expect(paper.queryByRole('status')).not.toBeInTheDocument();
  });

  it('RN-PRO-045: whoever is not the titular sees the paper without changing it', async () => {
    renderClinic(JULIANA, { ...CLINIC, document_settings: { paper_size: 'A4' }, editable: false });

    const paper = await card();
    expect(paper.getByRole('radio', { name: /A4 retrato/ })).toBeChecked();
    expect(paper.getByRole('radio', { name: /A4 retrato/ })).toBeDisabled();
    expect(paper.getByRole('radio', { name: /A5 retrato/ })).toBeDisabled();
  });
});
