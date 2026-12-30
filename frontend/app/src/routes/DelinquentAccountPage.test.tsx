import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { ACTIVE_ACCOUNT, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { DELINQUENT, DELINQUENT_FOR_OTHERS, INVOICES } from './subscriptionFixtures';

const TITLE = 'Acesso bloqueado por pendência financeira';

function renderAt(path: string, handlers: Parameters<typeof fakeApi>[0]) {
  const fake = fakeApi(handlers);
  const history = createMemoryHistory({ initialEntries: [path] });
  render(<App history={history} api={fake.api} />);

  return { ...fake, history };
}

const delinquent = (change: Partial<typeof DELINQUENT> = {}) => ({
  'GET /me': meResponse(MARIA),
  'GET /subscription/status': () => Response.json({ data: { ...DELINQUENT, ...change } }),
  'GET /subscription/invoices': () => Response.json({ data: INVOICES }),
});

describe('RN-ASS-062: the screen of the delinquent account', () => {
  it('RN-ASS-062: the titular sees the unpaid invoices, how to pay and the support', async () => {
    renderAt('/conta-bloqueada', delinquent());

    expect(await screen.findByRole('heading', { level: 1, name: TITLE })).toBeInTheDocument();
    expect(screen.getByText('Os dados da clínica estão guardados e nada foi apagado.')).toBeInTheDocument();
    const rows = within(await screen.findByRole('list', { name: 'Faturas em aberto' })).getAllByRole('listitem');
    expect(rows.map((row) => row.textContent?.replace('\u00a0', ' '))).toEqual([
      'Fatura nº 47Competência 05/12/2026 a 04/01/2027 · vence em 10/12/2026A vencerR$ 199,90',
      'Fatura nº 42Competência 05/11/2026 a 04/12/2026 · venceu em 10/11/202629 dias em atrasoR$ 199,90',
    ]);
    expect(screen.getByText('2 faturas')).toBeInTheDocument();
    expect(screen.getByText('Pix: financeiro@odontoapp.example')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'suporte@odontoapp.example' })).toHaveAttribute('href', 'mailto:suporte@odontoapp.example');
    expect(screen.queryByRole('navigation', { name: 'Menu principal' })).not.toBeInTheDocument();
  });

  it('RN-ASS-062: without the instructions and the e-mail of the support, the invoice e-mail is the way', async () => {
    renderAt('/conta-bloqueada', delinquent({ payment_instructions: null, support_email: null }));

    expect(await screen.findByText('As instruções de pagamento estão no e-mail da fatura.')).toBeInTheDocument();
    expect(screen.getByText('Responda ao e-mail da fatura.')).toBeInTheDocument();
  });

  it('RN-ASS-063: the other users are only told to look for the titular', async () => {
    const { requests } = renderAt('/conta-bloqueada', { 'GET /me': meResponse(JULIANA), 'GET /subscription/status': () => Response.json({ data: DELINQUENT_FOR_OTHERS }) });

    expect(await screen.findByRole('heading', { name: 'Fale com o titular da conta' })).toBeInTheDocument();
    expect(screen.queryByText('Como regularizar')).not.toBeInTheDocument();
    expect(requests.filter((request) => request.url.endsWith('/subscription/invoices'))).toHaveLength(0);
  });

  it('RN-ASS-062: any screen of the application leads to it, also one that asks nothing of the business', async () => {
    const { history } = renderAt('/minha-conta', delinquent());

    expect(await screen.findByRole('heading', { level: 1, name: TITLE })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/conta-bloqueada');
  });

  it('RN-ASS-062: a 402 in the middle of the use leads to it, whatever was known before', async () => {
    let status: typeof DELINQUENT = ACTIVE_ACCOUNT;
    const { history } = renderAt('/pacientes', {
      ...delinquent(),
      'GET /subscription/status': () => Response.json({ data: status }),
      'GET /patients': async () => {
        // The shell already knows the account as active when the block comes.
        await screen.findByRole('navigation', { name: 'Menu principal' });
        status = DELINQUENT;

        return problem(402, 'ACCOUNT_DELINQUENT', 'O acesso desta conta está bloqueado.');
      },
    });

    expect(await screen.findByRole('heading', { level: 1, name: TITLE })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/conta-bloqueada');
  });

  it('RN-ASS-065: paid, coming back to the tab opens the application', async () => {
    let status: typeof DELINQUENT = DELINQUENT;
    const { history } = renderAt('/conta-bloqueada', { ...delinquent(), 'GET /subscription/status': () => Response.json({ data: status }) });
    await screen.findByRole('heading', { level: 1, name: TITLE });

    status = ACTIVE_ACCOUNT;
    document.dispatchEvent(new Event('visibilitychange', { bubbles: true }));

    await waitFor(() => expect(history.location.pathname).toBe('/agenda'));
  });

  it('RN-ASS-062: leaving works while the account is blocked', async () => {
    const { requests, history } = renderAt('/conta-bloqueada', { ...delinquent(), 'POST /auth/logout': () => new Response(null, { status: 204 }) });
    await screen.findByRole('heading', { level: 1, name: TITLE });

    await userEvent.click(screen.getByRole('button', { name: 'Sair' }));

    await waitFor(() => expect(history.location.pathname).toBe('/entrar'));
    expect(requests.some((request) => request.method === 'POST' && request.url.endsWith('/auth/logout'))).toBe(true);
  });

  it('ADR-0006: a failure to read the situation offers another try', async () => {
    let fail = true;
    renderAt('/conta-bloqueada', { ...delinquent(), 'GET /subscription/status': () => (fail ? problem(422, 'X', 'Não deu certo.') : Response.json({ data: DELINQUENT })) });

    expect(await screen.findByRole('alert')).toHaveTextContent('Não deu certo.');
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));

    expect(await screen.findByRole('heading', { level: 1, name: TITLE })).toBeInTheDocument();
  });
});

describe('RN-BKO-023: the suspended account', () => {
  it('RN-BKO-023: the refusal of any request leads to the suspended account screen', async () => {
    const { history } = renderAt('/', { 'GET /me': () => problem(403, 'ACCOUNT_NOT_ACTIVE', 'Esta conta está suspensa.') });

    expect(await screen.findByRole('heading', { level: 1, name: 'Conta suspensa' })).toBeInTheDocument();
    expect(history.location.pathname).toBe('/conta-suspensa');
    expect(screen.getByRole('link', { name: 'Voltar ao login' })).toHaveAttribute('href', '/entrar');
  });
});
