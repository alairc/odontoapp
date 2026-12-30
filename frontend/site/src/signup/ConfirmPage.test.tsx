import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { fakeSite, problem, SIGNUP } from '../testing';
import { ConfirmPage, readLink } from './ConfirmPage';

const link = { signupId: SIGNUP, token: 'segredo' };
const heading = (name: string) => screen.findByRole('heading', { level: 1, name });
const confirm = () => userEvent.click(screen.getByRole('button', { name: 'Confirmar meu e-mail' }));

function open(handlers: Parameters<typeof fakeSite>[0], parts: typeof link | null = link) {
  const fake = fakeSite(handlers);
  render(<ConfirmPage api={fake.api} link={parts} />);

  return fake;
}

describe('RN-ASS-021: the link of the e-mail', () => {
  it('RN-ASS-021: reads the request and the secret after the #', () => {
    expect(readLink(`#${SIGNUP}.abc_DEF-1`)).toEqual({ signupId: SIGNUP, token: 'abc_DEF-1' });
    expect(['', '#', `#${SIGNUP}`, `#${SIGNUP}.`, '#x.abc', `#${SIGNUP}.a.b`].map(readLink)).toEqual([null, null, null, null, null, null]);
  });

  it('RN-ASS-024: opening the page confirms nothing; the button does, and the sign-up goes to analysis', async () => {
    const { sent } = open({ 'POST /signups/confirmation': () => new Response(null, { status: 204 }) });
    await heading('Confirme seu e-mail');
    expect(sent).toEqual([]);
    await confirm();

    await heading('Cadastro recebido, em análise');
    expect(sent).toEqual([{ path: 'POST /signups/confirmation', body: { signup_id: SIGNUP, token: 'segredo' } }]);
  });

  it('RN-ASS-021: an expired link offers another one', async () => {
    const { sent } = open({
      'POST /signups/confirmation': () => problem(422, 'SIGNUP_LINK_EXPIRED', 'Este link venceu.'),
      'POST /signups/confirmation-email': () => Response.json({ data: { emailed: false } }),
    });
    await confirm();
    await heading('Este link venceu');
    await userEvent.click(screen.getByRole('button', { name: 'Enviar outro link' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('O e-mail não saiu.');
    expect(sent.at(-1)?.body).toEqual({ signup_id: SIGNUP });
  });

  it.each([
    [problem(404, 'SIGNUP_NOT_FOUND', 'Cadastro não encontrado.'), 'Este cadastro já foi confirmado ou não existe mais.'],
    [problem(429, 'TOO_MANY_REQUESTS', 'Muitas tentativas.', [], { 'Retry-After': '60' }), 'Muitos pedidos seguidos. Aguarde 1 minuto e tente de novo.'],
  ])('RN-ASS-021: says why another link was not sent', async (answer, message) => {
    open({ 'POST /signups/confirmation': () => problem(422, 'SIGNUP_LINK_EXPIRED', 'Este link venceu.'), 'POST /signups/confirmation-email': () => answer });
    await confirm();
    await heading('Este link venceu');
    await userEvent.click(screen.getByRole('button', { name: 'Enviar outro link' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(message);
  });

  it('RN-ASS-021: a used, replaced or broken link has nothing to confirm', async () => {
    open({ 'POST /signups/confirmation': () => problem(422, 'SIGNUP_LINK_INVALID', 'Este link não vale mais.') });
    await confirm();
    await heading('Este link não vale mais');
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('RN-ASS-021: an address without the link says so at once', async () => {
    open({}, null);
    await heading('Este link não vale mais');
  });

  it('RN-ASS-022: a document taken since then is refused without saying why, with the support', async () => {
    open({ 'POST /signups/confirmation': () => problem(409, 'SIGNUP_NOT_POSSIBLE', 'Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp.') });
    await confirm();
    await heading('Não foi possível concluir o cadastro');
    expect(await screen.findByRole('link', { name: 'suporte@odontoapp.example' })).toBeInTheDocument();
  });

  it('ADR-0002: a failure keeps the button to try again', async () => {
    let down = true;
    open({ 'POST /signups/confirmation': () => (down ? problem(500, 'INTERNAL_ERROR', 'Erro inesperado.') : new Response(null, { status: 204 })) });
    await confirm();
    expect(await screen.findByRole('alert')).toHaveTextContent('Erro inesperado.');
    down = false;
    await confirm();
    await heading('Cadastro recebido, em análise');
  });
});
