import type { AnamnesisLinkPage } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, problem } from '../fakeApi';
import { QUESTIONNAIRE } from './anamnesisFixtures';

const TOKEN = 'link-ficticio-0193b4c2';
const PAGE: AnamnesisLinkPage = { first_name: 'Mariana', clinic_name: 'Clínica Sorriso Vivo', expires_at: '2026-12-11T16:40:00-03:00', questionnaire: QUESTIONNAIRE };

function renderLink(handlers: Parameters<typeof fakeApi>[0] = {}) {
  const fake = fakeApi({ 'POST /anamnesis-link/inspect': () => Response.json({ data: PAGE }), ...handlers });
  render(<App history={createMemoryHistory({ initialEntries: [`/anamnese/${TOKEN}`] })} api={fake.api} />);

  return fake;
}

const requestsTo = (requests: Request[], path: string) => requests.filter((request) => new URL(request.url).pathname === `/api/v1${path}`);
const expired = () => problem(404, 'ANAMNESIS_LINK_EXPIRED', 'Este link expirou.');
const next = () => userEvent.click(screen.getByRole('button', { name: 'Continuar' }));

describe('RN-PRO-016: anamnesis by the patient link', () => {
  it('RN-PRO-016: opens with the first name, the clinic and the deadline, without login', async () => {
    const fake = renderLink();

    expect(await screen.findByRole('heading', { level: 1, name: 'Olá, Mariana!' })).toBeInTheDocument();
    expect(screen.getByText('Suas respostas vão só para a Clínica Sorriso Vivo.')).toBeInTheDocument();
    expect(screen.getByText('Este link é pessoal, vale uma vez e expira em 11/12 às 16:40.')).toBeInTheDocument();
    expect(screen.getByText('Leva uns 3 minutos, em 5 etapas curtas.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, '/anamnesis-link/inspect')[0])).toEqual({ token: TOKEN });
  });

  it('D-081: a used, revoked or expired link shows only "Este link expirou", without clinic nor patient', async () => {
    renderLink({ 'POST /anamnesis-link/inspect': expired });

    expect(await screen.findByRole('heading', { level: 1, name: 'Este link expirou' })).toBeInTheDocument();
    expect(screen.queryByText(/Clínica Sorriso Vivo/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Mariana/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('RN-PRO-015: goes step by step, reviews, requires the declaration and sends only the answers given', async () => {
    const fake = renderLink({ 'POST /anamnesis-link/submit': () => Response.json({ data: { first_name: 'Mariana', clinic_name: 'Clínica Sorriso Vivo' } }, { status: 201 }) });

    await userEvent.click(await screen.findByRole('button', { name: 'Começar' }));
    expect(screen.getByRole('heading', { level: 1, name: 'Sua saúde hoje' })).toBeInTheDocument();
    expect(screen.getByText('Etapa 1 de 5')).toBeInTheDocument();
    expect(screen.queryByText('A quê?')).not.toBeInTheDocument();
    await userEvent.click(within(screen.getByRole('group', { name: 'Tem alergia a algum produto?' })).getByRole('button', { name: 'Sim' }));
    await userEvent.type(screen.getByLabelText('A quê?'), 'Penicilina');
    await next();

    expect(screen.getByRole('heading', { level: 1, name: 'Doenças' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Gastrite' }));
    await userEvent.click(screen.getByRole('button', { name: 'Nenhuma destas' }));
    expect(screen.getByRole('button', { name: 'Gastrite' })).toHaveAttribute('aria-pressed', 'false');
    await next();
    await next();
    expect(screen.getByRole('heading', { level: 1, name: 'Boca e dentes' })).toBeInTheDocument();
    await next();
    expect(screen.getByRole('heading', { level: 1, name: 'Quase lá' })).toBeInTheDocument();
    await next();

    expect(screen.getByRole('heading', { level: 1, name: 'Confira suas respostas' })).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Sua saúde hoje' })).getByText('Sim: Penicilina')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Doenças' })).getByText('Sem respostas.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Enviar respostas' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Marque a declaração para enviar.');
    expect(requestsTo(fake.requests, '/anamnesis-link/submit')).toHaveLength(0);

    await userEvent.click(screen.getByLabelText('Declaro que as informações que dei são verdadeiras.'));
    await userEvent.click(screen.getByRole('button', { name: 'Enviar respostas' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Obrigado, Mariana!' })).toBeInTheDocument();
    expect(screen.getByText('Suas respostas chegaram à Clínica Sorriso Vivo. Você já pode fechar esta página.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, '/anamnesis-link/submit')[0])).toEqual({ token: TOKEN, answers: { allergy: 'yes', allergy_detail: 'Penicilina' }, declared: true });
  });

  it('RN-PRO-016: "Alterar" goes back to the step, and "Voltar" walks back', async () => {
    renderLink();

    await userEvent.click(await screen.findByRole('button', { name: 'Começar' }));
    for (let step = 0; step < 5; step += 1) await next();
    await userEvent.click(screen.getByRole('button', { name: 'Alterar Pressão e gravidez' }));
    expect(screen.getByRole('heading', { level: 1, name: 'Pressão e gravidez' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(screen.getByRole('heading', { level: 1, name: 'Doenças' })).toBeInTheDocument();
  });

  it('RN-PRO-016: a link used meanwhile turns into "Este link expirou" on sending', async () => {
    renderLink({ 'POST /anamnesis-link/submit': expired });

    await userEvent.click(await screen.findByRole('button', { name: 'Começar' }));
    for (let step = 0; step < 5; step += 1) await next();
    await userEvent.click(screen.getByLabelText('Declaro que as informações que dei são verdadeiras.'));
    await userEvent.click(screen.getByRole('button', { name: 'Enviar respostas' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Este link expirou' })).toBeInTheDocument();
  });

  it('RN-PRO-010: invalid answers keep the page open and ask to correct', async () => {
    const fake = renderLink({
      'POST /anamnesis-link/submit': () => problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'answers.last_dental_visit', code: 'ANAMNESIS_ANSWER_TOO_LONG', message: 'Use até 500 caracteres.' }]),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Começar' }));
    for (let step = 0; step < 5; step += 1) await next();
    await userEvent.click(screen.getByLabelText('Declaro que as informações que dei são verdadeiras.'));
    await userEvent.click(screen.getByRole('button', { name: 'Enviar respostas' }));

    expect(await screen.findByText('Algumas respostas precisam de ajuste. Toque em "Alterar" para corrigir.')).toBeInTheDocument();
    await vi.waitFor(() => expect(requestsTo(fake.requests, '/anamnesis-link/submit')).toHaveLength(1));
    await userEvent.click(screen.getByRole('button', { name: 'Alterar Quase lá' }));
    expect(screen.getByText('Use até 500 caracteres.')).toBeInTheDocument();
  });
});
