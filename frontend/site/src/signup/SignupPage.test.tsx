import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { CLINIC, ESSENTIAL, fakeSite, problem, SIGNUP, sitePlans } from '../testing';
import { SignupPage } from './SignupPage';

const created = (emailed = true) => () => Response.json({ data: { signup_id: SIGNUP, email: 'maria.teles@sorrisovivo.example', emailed } }, { status: 201 });
const heading = (name: string) => screen.findByRole('heading', { level: 1, name });
const press = (name: string) => userEvent.click(screen.getByRole('button', { name }));

async function type(fields: Record<string, string>, scope: ReturnType<typeof within> = screen) {
  for (const [label, value] of Object.entries(fields)) {
    const field = scope.getByLabelText(label);
    await userEvent.clear(field);
    await userEvent.type(field, value);
  }
}

const ADDRESS = { CEP: '04101-000', Logradouro: 'Rua Exemplo', 'Número': '1500', Bairro: 'Vila Mariana', Cidade: 'São Paulo' };

function start(handlers: Parameters<typeof fakeSite>[0] = {}, plan: string | null = ESSENTIAL) {
  const fake = fakeSite({ 'POST /signups': created(), ...handlers });
  render(<SignupPage api={fake.api} initialPlan={plan} />);

  return fake;
}

async function toAccess() {
  await heading('Quem vai contratar?');
  await press('Continuar');
  await heading('Dados da clínica');
  await type({ 'Razão social': 'Sorriso Vivo Odontologia Ltda.', CNPJ: '11.222.333/0001-81', 'Inscrição municipal': '1.234.567-8', 'Nome fantasia': 'Clínica Sorriso Vivo', 'Telefone comercial': '(11) 3456-7890', ...ADDRESS });
  await userEvent.selectOptions(screen.getByLabelText('UF'), 'SP');
  await press('Continuar');
  await heading('Seu acesso');
}

async function toEnd() {
  await toAccess();
  await type({ 'Seu nome': 'Maria Teles', 'E-mail': 'maria.teles@sorrisovivo.example', Celular: '(11) 98765-4321' });
  await userEvent.click(screen.getByRole('checkbox', { name: /Li e aceito/ }));
  await press('Concluir cadastro');
}

describe('RN-ASS-020: sign-up of the site', { timeout: 20_000 }, () => {
  it('RN-ASS-020: sends the clinic, the titular and the accepted versions, with the captcha and no password, and asks to confirm the e-mail', async () => {
    const { sent } = start();
    await toEnd();

    expect(await heading('Confirme seu e-mail')).toHaveFocus();
    expect(screen.getByText('maria.teles@sorrisovivo.example')).toBeInTheDocument();
    const address = { cep: '04101-000', street: 'Rua Exemplo', number: '1500', complement: null, district: 'Vila Mariana', city: 'São Paulo', state: 'SP' };
    expect(sent).toEqual([
      {
        path: 'POST /signups',
        body: {
          plan_id: ESSENTIAL,
          contractor_type: 'company',
          legal_name: 'Sorriso Vivo Odontologia Ltda.',
          document: '11.222.333/0001-81',
          municipal_registration: '1.234.567-8',
          trade_name: 'Clínica Sorriso Vivo',
          commercial_phone: '(11) 3456-7890',
          invoice_email: null,
          fiscal_address: address,
          commercial_address: address,
          titular: { name: 'Maria Teles', email: 'maria.teles@sorrisovivo.example', mobile: '(11) 98765-4321' },
          terms_version: 'v1',
          privacy_version: 'v2',
          captcha: { challenge: 'desafio', solution: expect.stringMatching(/^\d+$/) },
        },
      },
    ]);
  });

  it('CA-ASS-011: tells every empty field of a step at once and stays on it', async () => {
    const { sent } = start();
    await heading('Quem vai contratar?');
    await press('Continuar');
    await heading('Dados da clínica');
    await press('Continuar');

    expect(screen.getByLabelText('Razão social')).toHaveAccessibleDescription('Informe a razão social.');
    expect(screen.getByLabelText('Inscrição municipal')).toHaveAccessibleDescription('Informe a inscrição municipal.');
    expect(screen.getByLabelText('CEP')).toHaveAccessibleDescription('Informe o CEP.');
    expect(screen.getByLabelText('Razão social')).toHaveFocus();
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Dados da clínica');
    await type({ 'Razão social': 'Sorriso Vivo' });
    expect(screen.getByLabelText('Razão social')).not.toHaveAccessibleDescription();
    expect(sent).toEqual([]);
  });

  it('RN-ASS-025a, RN-ASS-026: a dentist with a CPF has other fields, and the trade name follows the name until it is edited', async () => {
    start();
    await heading('Quem vai contratar?');
    await userEvent.click(screen.getByRole('radio', { name: /pessoa física/ }));
    await press('Continuar');
    await heading('Seus dados profissionais');

    expect(screen.queryByLabelText('CNPJ')).not.toBeInTheDocument();
    await type({ 'Nome completo': 'Maria Teles' });
    expect(screen.getByLabelText('Nome fantasia')).toHaveValue('Consultório Maria Teles');
    await type({ 'Nome fantasia': 'Consultório da Vila', 'Nome completo': 'Maria Teles Souza' });
    expect(screen.getByLabelText('Nome fantasia')).toHaveValue('Consultório da Vila');
    await press('Continuar');
    expect(screen.getByLabelText('CPF')).toHaveAccessibleDescription('Informe o CPF.');
    expect(screen.getByLabelText('Inscrição municipal (opcional)')).toBeValid();
    expect(screen.getByLabelText('Inscrição municipal (opcional)')).not.toHaveAccessibleDescription();
  });

  it('RN-ASS-029: another address for the service starts as a copy and changes alone', async () => {
    const { sent } = start();
    await toAccess();
    await press('Voltar');
    await userEvent.click(screen.getByRole('checkbox', { name: /mesmo do fiscal/ }));
    const commercial = within(screen.getByRole('group', { name: 'Endereço de atendimento' }));
    expect(commercial.getByLabelText('Logradouro')).toHaveValue('Rua Exemplo');
    await type({ 'Número': '200' }, commercial);
    await press('Continuar');
    await type({ 'Seu nome': 'Maria Teles', 'E-mail': 'maria.teles@sorrisovivo.example', Celular: '(11) 98765-4321' });
    await userEvent.click(screen.getByRole('checkbox', { name: /Li e aceito/ }));
    await press('Concluir cadastro');
    await heading('Confirme seu e-mail');

    expect(sent[0]?.body).toMatchObject({ fiscal_address: { number: '1500' }, commercial_address: { number: '200', street: 'Rua Exemplo' } });
  });

  it('RN-ASS-020: without the acceptance nothing is sent', async () => {
    const { sent } = start();
    await toAccess();
    await press('Concluir cadastro');

    expect(screen.getByRole('alert')).toHaveTextContent('Aceite os Termos de Uso e a Política de Privacidade para continuar.');
    expect(screen.getByRole('link', { name: 'Termos de Uso' })).toHaveAttribute('href', '/termos');
    expect(sent).toEqual([]);
  });

  it('ADR-0002: a refusal of the server opens the first step with a wrong field, and keeps what was typed', async () => {
    start({
      'POST /signups': () =>
        problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
          { field: 'document', code: 'CNPJ_INVALID', message: 'CNPJ inválido.' },
          { field: 'commercial_address.cep', code: 'CEP_INVALID', message: 'CEP inválido.' },
          { field: 'titular.mobile', code: 'MOBILE_INVALID', message: 'Informe um celular com DDD e 9 dígitos.' },
        ]),
    });
    await toEnd();

    await heading('Dados da clínica');
    expect(screen.getByText('Corrija os campos indicados.')).toBeInTheDocument();
    expect(screen.getByLabelText('CNPJ')).toHaveAccessibleDescription('CNPJ inválido.');
    expect(screen.getByLabelText('CNPJ')).toHaveValue('11.222.333/0001-81');
    await waitFor(() => expect(screen.getByLabelText('CNPJ')).toHaveFocus());
    await press('Continuar');
    await heading('Seu acesso');
  });

  it('RN-ASS-022: a refused sign-up says nothing about why and shows the support', async () => {
    start({ 'POST /signups': () => problem(409, 'SIGNUP_NOT_POSSIBLE', 'Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp.') });
    await toEnd();

    expect(await screen.findByRole('alert')).toHaveTextContent('Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp.');
    expect(screen.getByRole('link', { name: 'suporte@odontoapp.example' })).toHaveAttribute('href', 'mailto:suporte@odontoapp.example');
  });

  it('RN-ASS-023: says how long to wait after too many attempts, and asks again when the captcha expired', async () => {
    const answers = [problem(429, 'TOO_MANY_REQUESTS', 'Muitas tentativas.', [], { 'Retry-After': '120' }), problem(422, 'CAPTCHA_INVALID', 'Desafio inválido.')];
    start({ 'POST /signups': () => answers.shift() ?? created()() });
    await toEnd();

    expect(await screen.findByRole('alert')).toHaveTextContent('Muitas tentativas seguidas. Aguarde 2 minutos e tente de novo.');
    await press('Concluir cadastro');
    expect(await screen.findByText('A verificação de segurança expirou. Tente de novo.')).toBeInTheDocument();
    await press('Concluir cadastro');
    await heading('Confirme seu e-mail');
  });

  it('RN-ASS-020: when the legal texts changed, asks to accept the new versions and sends them', async () => {
    let version = 'v1';
    const { sent } = start({
      'GET /plans': () => Response.json(sitePlans({ terms_version: version })),
      'POST /signups': async (request) => {
        if (((await request.json()) as { terms_version: string }).terms_version === 'v3') {
          return created()();
        }

        version = 'v3';

        return problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'terms_version', code: 'TERMS_OUTDATED', message: 'Os Termos de Uso mudaram.' }]);
      },
    });
    await toEnd();

    expect(await screen.findByText('Os textos mudaram desde que você abriu a página. Leia e aceite de novo.')).toBeInTheDocument();
    expect(screen.getByRole('checkbox', { name: /Li e aceito/ })).not.toBeChecked();
    await userEvent.click(screen.getByRole('checkbox', { name: /Li e aceito/ }));
    await press('Concluir cadastro');
    await heading('Confirme seu e-mail');
    expect(sent.map(({ body }) => (body as { terms_version: string }).terms_version)).toEqual(['v1', 'v3']);
  });

  it('CA-ASS-009: a plan that left the site is chosen again, without losing the form', async () => {
    let gone = false;
    const { sent } = start({
      'GET /plans': () => Response.json({ ...sitePlans(), data: sitePlans().data.filter((plan) => !gone || plan.plan_id !== ESSENTIAL) }),
      'POST /signups': () => {
        if (gone) {
          return created()();
        }

        gone = true;

        return problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'plan_id', code: 'SUBSCRIPTION_PLAN_UNAVAILABLE', message: 'Este plano não está mais disponível. Escolha outro.' }]);
      },
    });
    await toEnd();

    await heading('Escolha o plano');
    expect(screen.getByRole('alert')).toHaveTextContent('Este plano não está mais disponível. Escolha outro.');
    expect(screen.queryByRole('button', { name: 'Escolher o plano Essencial' })).not.toBeInTheDocument();
    await press('Escolher o plano Clínica');
    expect(await screen.findByLabelText('Seu nome')).toHaveValue('Maria Teles');
    await press('Concluir cadastro');
    await heading('Confirme seu e-mail');
    expect(sent.at(-1)?.body).toMatchObject({ plan_id: CLINIC });
  });

  it('RN-ASS-020: without a plan in the address, starts by choosing one, and it can be changed', async () => {
    start({}, null);
    await heading('Escolha o plano');
    await press('Escolher o plano Clínica');

    await heading('Quem vai contratar?');
    expect(screen.getByText('R$ 3.999,00 por ano, depois de 60 dias grátis')).toBeInTheDocument();
    await press('Trocar plano');
    await heading('Escolha o plano');
    await press('Escolher o plano Essencial');
    expect(screen.getByText('R$ 199,90 por mês, depois de 60 dias grátis')).toBeInTheDocument();
  });

  it('ADR-0006: when the plans do not load, offers to try again', async () => {
    let down = true;
    start({ 'GET /plans': () => (down ? problem(503, 'SERVICE_UNAVAILABLE', 'Fora do ar') : Response.json(sitePlans())) });

    expect(await screen.findByRole('alert')).toHaveTextContent('Não foi possível carregar os planos agora.');
    down = false;
    await press('Tentar de novo');
    await heading('Quem vai contratar?');
  });

  it('RN-ASS-021: when the e-mail did not go out, says so and sends another link', async () => {
    const { sent } = start({ 'POST /signups': created(false), 'POST /signups/confirmation-email': () => Response.json({ data: { emailed: true } }) });
    await toEnd();
    await heading('Confirme seu e-mail');

    expect(screen.getByRole('alert')).toHaveTextContent('Guardamos o seu cadastro, mas o e-mail para maria.teles@sorrisovivo.example não saiu.');
    await press('Enviar outro link');
    expect(await screen.findByText('Enviamos outro link. O anterior não vale mais.')).toBeInTheDocument();
    expect(sent.at(-1)).toEqual({ path: 'POST /signups/confirmation-email', body: { signup_id: SIGNUP } });
  });
});
