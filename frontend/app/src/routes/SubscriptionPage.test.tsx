import type { PlanChange } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { ACTIVE_ACCOUNT, bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { planLimits, priceText } from '../subscription';
import { ESSENTIAL, GRACE, INVOICES, SITE_PLANS, TRIAL, USAGE } from './subscriptionFixtures';

type Handlers = Parameters<typeof fakeApi>[0];
const json = (data: unknown) => () => Response.json({ data });

function renderPage(handlers: Handlers = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(MARIA),
    'GET /subscription/status': json(TRIAL),
    'GET /subscription': json(ESSENTIAL),
    'GET /subscription/usage': json(USAGE),
    'GET /subscription/invoices': json([]),
    'GET /subscription/plan-changes': json([]),
    'GET /public/plans': json(SITE_PLANS),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/assinatura'] })} api={fake.api} />);

  return fake;
}

const change = (status: PlanChange['status']): PlanChange => ({ request_id: `r-${status}`, plan_id: 'p-clinica', plan_name: 'Clínica', price_cents: 39990, billing_period: 'monthly', status, requested_at: '2026-12-09T01:30:00+00:00', decided_at: null });
/** The card or the group with this name, with plain spaces. */
const textOf = async (role: 'region' | 'group', name: string) => (await screen.findByRole(role, { name })).textContent?.replaceAll('\u00a0', ' ');

afterEach(() => vi.restoreAllMocks());

describe('RN-ASS-072: the subscription of the clinic', () => {
  it('RN-ASS-042: in the trial, shows the plan, the days left and the day of the first invoice', async () => {
    renderPage();

    const card = await textOf('region', 'Essencial');
    expect(card).toContain('EssencialPeríodo de testeR$ 199,90 por mês');
    expect(card).toContain('Faltam no teste42 diasO teste termina em20/01/2027Primeira fatura21/01/2027');
    expect(await screen.findByText('Nenhuma fatura ainda')).toBeInTheDocument();
    expect(screen.getByText('Durante o teste não há cobrança.')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Pedidos de troca de plano' })).not.toBeInTheDocument();
  });

  it('RN-ASS-012: shows the use of each limit, with the notice above 80%', async () => {
    renderPage({ 'GET /subscription/usage': json({ ...USAGE, professionals: { used: 3, limit: 3, near_limit: true } }) });

    expect(await textOf('group', 'Dentistas')).toBe('DentistasLimite atingido3 de 3');
    expect(await textOf('group', 'Usuários')).toBe('UsuáriosAcima de 80%9 de 10Convites pendentes contam no limite.');
    expect(await textOf('group', 'Armazenamento de exames')).toBe('Armazenamento de exames12,4 GB de 20 GB');
  });

  it('RN-ASS-004: a limit the plan does not have is said, without a bar', async () => {
    renderPage({ 'GET /subscription/usage': json({ ...USAGE, users: { used: 9, limit: null, near_limit: false } }) });

    expect(await textOf('group', 'Usuários')).toContain('9, sem limite');
    expect(planLimits(SITE_PLANS[1]!)).toBe('1 dentista · usuários sem limite · 100 GB de exames');
  });

  it('RN-ASS-005: a price already announced comes with the day it starts', async () => {
    renderPage({ 'GET /subscription/status': json(ACTIVE_ACCOUNT), 'GET /subscription': json({ ...ESSENTIAL, new_price: { price_cents: 24990, from: '2027-02-15' } }) });

    const card = await textOf('region', 'Essencial');
    expect(card).toContain('EssencialAtiva');
    expect(card).toContain('R$ 249,90 por mês nas faturas emitidas a partir de 15/02/2027');
    expect(card).toContain('Próxima fatura21/01/2027');
    expect(card).not.toContain('Faltam no teste');
  });

  it('RN-ASS-071: in a yearly plan the new price comes at the renewal', async () => {
    renderPage({ 'GET /subscription': json({ ...ESSENTIAL, billing_period: 'yearly' }) });

    expect(await textOf('region', 'Essencial')).toContain('O preço novo vale na renovação');
    expect(priceText(199900, 'yearly').replace('\u00a0', ' ')).toBe('R$ 1.999,00 por ano');
  });

  it('RN-ASS-025: an account without a plan is told so, and has nothing to change', async () => {
    renderPage({ 'GET /subscription': json(null), 'GET /subscription/status': json(ACTIVE_ACCOUNT) });

    expect(await screen.findByText(/ainda não tem um plano definido/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Pedir troca de plano' })).not.toBeInTheDocument();
  });

  it('RN-ASS-072: lists the invoices, paid or not, and how to pay the overdue one', async () => {
    renderPage({ 'GET /subscription/status': json(GRACE), 'GET /subscription/invoices': json(INVOICES) });

    const rows = within(await screen.findByRole('list', { name: 'Faturas' })).getAllByRole('listitem');
    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent('29 dias em atraso');
    expect(rows[2]).toHaveTextContent('Paga em 08/10/2026');
    expect(rows[2]).not.toHaveTextContent('venceu');
    expect(rows[3]).toHaveTextContent('Cancelada');
    expect(screen.getByText('Pix: financeiro@odontoapp.example')).toBeInTheDocument();
  });

  it('RN-ASS-057: downloads the PDF or the XML of the fiscal note by a fresh link', async () => {
    const opened: string[] = [];
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      opened.push(this.href);
    });
    let answer = () => Response.json({ data: { url: 'http://app.test/nota.xml?signature=x', expires_at: '2026-12-09T10:05:00-03:00' } });
    renderPage({ 'GET /subscription/invoices': json(INVOICES), 'GET /subscription/invoices/i-38/fiscal-note/xml/link': () => answer() });
    const button = await screen.findByRole('button', { name: 'Baixar XML da nota fiscal nº 2026001' });

    await userEvent.click(button);
    await waitFor(() => expect(opened).toEqual(['http://app.test/nota.xml?signature=x']));

    answer = () => problem(404, 'FISCAL_NOTE_NOT_FOUND', 'Nota fiscal não encontrada.');
    await userEvent.click(button);
    expect(await screen.findByText('Nota fiscal não encontrada.')).toBeInTheDocument();
  });

  it('RN-ASS-072: shows the data of the contractor, read only (D-044)', async () => {
    const address = { cep: '01000-000', street: 'Rua Exemplo', number: '100', complement: null, district: 'Centro', city: 'São Paulo', state: 'SP' };
    renderPage({
      'GET /clinic': json({
        trade_name: 'Clínica Sorriso Vivo',
        commercial_phone: null,
        time_zone: 'America/Sao_Paulo',
        commercial_address: address,
        contractor: { type: 'company', legal_name: 'Sorriso Vivo Odontologia Ltda.', document: '12345678000190', municipal_registration: null, fiscal_address: address, invoice_email: 'financeiro@sorrisovivo.exemplo.com' },
        logo: null,
        document_settings: { paper_size: 'A5' },
        editable: true,
      }),
    });

    expect(await screen.findByText('Sorriso Vivo Odontologia Ltda.')).toBeInTheDocument();
    expect(screen.getByText('financeiro@sorrisovivo.exemplo.com')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Editar|Salvar/ })).not.toBeInTheDocument();
  });

  it('RN-ASS-072: only the titular sees the subscription and its tab', async () => {
    const { requests } = renderPage({ 'GET /me': meResponse(JULIANA) });

    expect(await screen.findByText('Só o titular da conta vê a assinatura.')).toBeInTheDocument();
    expect(within(screen.getByRole('navigation', { name: 'Configurações' })).queryByRole('link', { name: 'Assinatura' })).not.toBeInTheDocument();
    expect(requests.map((request) => new URL(request.url).pathname)).not.toContain('/api/v1/subscription');
  });
});

describe('RN-ASS-070: asking for another plan', () => {
  it('RN-ASS-070: the titular chooses among the other plans of the site and the request enters the history', async () => {
    let changes: PlanChange[] = [];
    const { requests } = renderPage({
      'GET /subscription/plan-changes': () => Response.json({ data: changes }),
      'POST /subscription/plan-changes': () => {
        changes = [change('open')];

        return Response.json({ data: { request_id: 'r-open' } }, { status: 201 });
      },
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Pedir troca de plano' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Pedir troca de plano' }));
    const options = await dialog.findAllByRole('radio');
    expect(options).toHaveLength(1); // not the plan it already has
    expect(dialog.getByRole('button', { name: 'Enviar pedido' })).toBeDisabled();
    await userEvent.click(options[0]!);
    await userEvent.click(dialog.getByRole('button', { name: 'Enviar pedido' }));

    expect(await screen.findByText(/Pedido enviado/)).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(await bodyOf(requests.find((request) => request.method === 'POST'))).toEqual({ plan_id: 'p-clinica' });
    // 22h30 of the 8th in São Paulo.
    expect(await textOf('region', 'Pedidos de troca de plano')).toContain('ClínicaR$ 399,90 por mês · pedido em 08/12/2026Aguardando nossa equipe');
  });

  it('RN-ASS-070: a new request says it takes the place of the open one', async () => {
    renderPage({ 'GET /subscription/plan-changes': json([change('open'), change('rejected'), change('confirmed'), change('replaced')]) });

    const history = await textOf('region', 'Pedidos de troca de plano');
    for (const text of ['Recusado', 'Confirmado', 'Trocado por outro pedido']) expect(history).toContain(text);
    await userEvent.click(screen.getByRole('button', { name: 'Pedir troca de plano' }));

    expect(screen.getByText('Você já tem um pedido em aberto. Este novo pedido fica no lugar dele.')).toBeInTheDocument();
  });

  it('RN-ASS-070: a refused request keeps the window open with the reason', async () => {
    renderPage({ 'POST /subscription/plan-changes': () => problem(409, 'VERSION_CONFLICT', 'Recarregue a página e tente de novo.') });

    await userEvent.click(await screen.findByRole('button', { name: 'Pedir troca de plano' }));
    await userEvent.click(await screen.findByRole('radio'));
    await userEvent.click(screen.getByRole('button', { name: 'Enviar pedido' }));

    expect(await screen.findByText('Recarregue a página e tente de novo.')).toBeInTheDocument();
    expect(screen.getByRole('dialog')).toBeInTheDocument();
  });

  it('RN-ASS-070: without another plan on the site there is nothing to choose', async () => {
    renderPage({ 'GET /public/plans': json([SITE_PLANS[0]]) });

    await userEvent.click(await screen.findByRole('button', { name: 'Pedir troca de plano' }));

    expect(await screen.findByText('Não há outro plano disponível no momento.')).toBeInTheDocument();
  });
});

describe('RN-ASS-060: the account on the shell', () => {
  it('RN-ASS-060: in the grace, every screen warns on top; the titular gets the way to the invoice', async () => {
    renderPage({ 'GET /subscription/status': json(GRACE) });

    const note = await screen.findByRole('note', { name: 'Fatura vencida' });
    expect(note).toHaveTextContent('Fatura vencida em 05/12/2026; regularize até 15/12/2026 para evitar o bloqueio.');
    expect(within(note).getByRole('link', { name: 'Ver fatura' })).toHaveAttribute('href', '/configuracoes/assinatura');
  });

  it('RN-ASS-060: whoever has reports.financial is warned without the link; the others are not', async () => {
    renderPage({ 'GET /me': meResponse(JULIANA), 'GET /subscription/status': json(GRACE) });

    expect(within(await screen.findByRole('note', { name: 'Fatura vencida' })).queryByRole('link')).not.toBeInTheDocument();
  });

  it.each([
    [42, 'Faltam 42 dias grátis.'],
    [1, 'Falta 1 dia grátis.'],
    [0, 'Hoje é o último dia grátis.'],
  ])('RN-ASS-042: with %i days left the sidebar says "%s"', async (daysLeft, text) => {
    renderPage({ 'GET /subscription/status': json({ ...TRIAL, trial: { ends_on: '2027-01-20', days_left: daysLeft } }) });

    expect(within(await screen.findByRole('navigation', { name: 'Menu principal' })).getByRole('link', { name: /Período de teste/ })).toHaveTextContent(text);
    expect(screen.queryByRole('note', { name: 'Fatura vencida' })).not.toBeInTheDocument();
  });
});
