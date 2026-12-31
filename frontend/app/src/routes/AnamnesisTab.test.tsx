import type { Patient, PatientAnamnesis } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { CLINIC_VERSION, PATIENT_VERSION, QUESTIONNAIRE, SUMMARIES } from './anamnesisFixtures';
import { whatsappNumber } from './AnamnesisTab';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const CLINICAL = [...ALL_KEYS, 'clinical.view', 'clinical.write'];
const ID = MARIANA_RECORD.patient_id;
const WITH_ANAMNESIS: PatientAnamnesis = { current: PATIENT_VERSION, versions: SUMMARIES, link: null };
const ISSUED = { id: '0193b4c2-0000-7000-8000-0000000ab001', url: 'http://app.test/anamnese/token-ficticio', issued_at: '2026-12-09T13:00:00Z', expires_at: '2026-12-12T13:00:00Z', emailed_to: null };

function renderTab({ anamnesis = WITH_ANAMNESIS, keys = CLINICAL, user = MARIA, record = MARIANA_RECORD, handlers = {} }: { anamnesis?: PatientAnamnesis; keys?: string[]; user?: typeof MARIA; record?: Patient; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: record }),
    [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: anamnesis }),
    'GET /anamnesis-questionnaire': () => Response.json({ data: QUESTIONNAIRE }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}`] })} api={fake.api} />);

  return fake;
}

async function openTab() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Anamnese' }));
}

const requestsTo = (requests: Request[], method: string, path: string) => requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

describe('RN-PRO-011: anamnesis alerts on the record', () => {
  it('RN-PRO-011: the alerts and the pending review show on top of the record', async () => {
    renderTab();

    const alerts = await screen.findByRole('list', { name: 'Alertas' });
    expect(await within(alerts).findByText('Alergia: penicilina')).toBeInTheDocument();
    expect(within(alerts).getByText('Anamnese não revisada')).toBeInTheDocument();
  });

  it('D-081: without clinical.view there is no anamnesis request and no alert', async () => {
    const fake = renderTab({ keys: ALL_KEYS });

    await screen.findByRole('heading', { level: 1, name: 'Mariana Lopes' });
    expect(screen.queryByRole('tab', { name: 'Anamnese' })).not.toBeInTheDocument();
    expect(screen.queryByText('Alergia: penicilina')).not.toBeInTheDocument();
    expect(requestsTo(fake.requests, 'GET', `/patients/${ID}/anamnesis`)).toHaveLength(0);
  });

  it('D-081: a removed patient has no anamnesis', async () => {
    const fake = renderTab({ record: { ...MARIANA_RECORD, removed_at: '2026-12-19T13:00:00.000Z' } });

    await openTab();
    expect(screen.getByText('Paciente excluído: a anamnese não fica disponível.')).toBeInTheDocument();
    expect(requestsTo(fake.requests, 'GET', `/patients/${ID}/anamnesis`)).toHaveLength(0);
  });
});

describe('RN-PRO-012: anamnesis tab', () => {
  it('RN-PRO-012: shows the current version, its source, its alerts and the answered questions', async () => {
    renderTab();
    await openTab();

    expect(await screen.findByText('Versão atual de 02/12/2026, pelo paciente (link)')).toBeInTheDocument();
    expect(screen.getByText('Não revisada')).toBeInTheDocument();
    expect(within(screen.getByRole('list', { name: 'Alertas desta versão' })).getByText('Alergia: penicilina')).toBeInTheDocument();
    const general = await screen.findByRole('region', { name: 'Estado de saúde geral' });
    expect(within(general).getByText('Sim: penicilina')).toBeInTheDocument();
    expect(within(general).getByText('Sim: Anticoncepcional oral')).toBeInTheDocument();
    expect(within(general).getByText('Normal')).toBeInTheDocument();
    expect(within(general).queryByText('Doenças (marque as que tem ou teve)')).not.toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Estado de saúde bucal' })).getByText('06/2026')).toBeInTheDocument();
  });

  it('RN-PRO-013: without anamnesis it says so and offers to fill or send the link', async () => {
    renderTab({ anamnesis: { current: null, versions: [], link: null } });
    await openTab();

    expect(await screen.findByText('Ainda não há anamnese.')).toBeInTheDocument();
    expect(screen.getByText('Preencha na clínica ou gere o link para o paciente responder pelo celular.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Gerar link' })).toBeInTheDocument();
  });

  it('RN-PRO-012: a new version starts from the current answers and sends only the filled ones with the declaration', async () => {
    const fake = renderTab({ handlers: { [`POST /patients/${ID}/anamnesis`]: () => Response.json({ data: CLINIC_VERSION }, { status: 201 }) } });
    await openTab();
    await userEvent.click(await screen.findByRole('tab', { name: 'Preencher nova versão' }));

    expect(await screen.findByText(/começa com as respostas da versão de 02\/12\/2026/)).toBeInTheDocument();
    const allergy = screen.getByRole('group', { name: 'Tem alergia a algum produto?' });
    expect(within(allergy).getByRole('button', { name: 'Sim' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByLabelText('A quê?')).toHaveValue('penicilina');
    await userEvent.click(within(screen.getByRole('group', { name: 'Está tomando algum medicamento?' })).getByRole('button', { name: 'Não' }));
    expect(screen.queryByLabelText('Qual?')).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Problemas cardíacos/ }));
    expect(screen.getByRole('button', { name: /Problemas cardíacos/ })).toHaveAttribute('aria-pressed', 'true');
    await userEvent.click(within(screen.getByRole('group', { name: 'Pressão arterial' })).getByRole('button', { name: 'Normal' }));
    await userEvent.clear(screen.getByRole('textbox', { name: 'Última visita ao dentista' }));
    await userEvent.type(screen.getByRole('textbox', { name: 'Última visita ao dentista' }), '  ');
    await userEvent.click(screen.getByLabelText('O paciente declarou que as informações acima são verdadeiras.'));
    await userEvent.click(screen.getByRole('button', { name: 'Salvar nova versão' }));

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'POST', `/patients/${ID}/anamnesis`)).toHaveLength(1));
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/patients/${ID}/anamnesis`)[0])).toEqual({
      answers: { medication: 'no', allergy: 'yes', allergy_detail: 'penicilina', diseases: ['heart_problems'] },
      declared: true,
    });
    expect(await screen.findByText('Versão salva. A versão anterior continua no histórico.')).toBeInTheDocument();
  });

  it('RN-PRO-015: the declaration and the answers are refused all at once, next to their fields', async () => {
    renderTab({
      anamnesis: { current: null, versions: [], link: null },
      handlers: {
        [`POST /patients/${ID}/anamnesis`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [
            { field: 'declared', code: 'ANAMNESIS_DECLARATION_REQUIRED', message: 'Marque a declaração do paciente.' },
            { field: 'answers.last_dental_visit', code: 'ANAMNESIS_ANSWER_TOO_LONG', message: 'Use até 500 caracteres.' },
          ]),
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('tab', { name: 'Preencher nova versão' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Salvar nova versão' }));

    expect(await screen.findByText('Corrija os campos indicados.')).toBeInTheDocument();
    expect(screen.getByText('Marque a declaração do paciente.')).toBeInTheDocument();
    expect(screen.getByText('Use até 500 caracteres.')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Última visita ao dentista' })).toHaveAttribute('aria-invalid', 'true');
  });

  it('RN-PRO-012: the versions list each filling, and an old one opens read-only', async () => {
    renderTab({ handlers: { [`GET /anamnesis/${CLINIC_VERSION.id}`]: () => Response.json({ data: CLINIC_VERSION }) } });
    await openTab();
    await userEvent.click(await screen.findByRole('tab', { name: 'Versões (2)' }));

    const list = screen.getByRole('list', { name: 'Versões da anamnese' });
    expect(within(list).getAllByRole('listitem')).toHaveLength(2);
    expect(within(list).getByText('Pelo paciente (link) · questionário v1')).toBeInTheDocument();
    expect(within(list).getByText('Na clínica · Dra. Maria Teles · questionário v1')).toBeInTheDocument();
    expect(within(list).getByText('Sem alertas')).toBeInTheDocument();
    await userEvent.click(within(list).getByRole('button', { name: 'Ver a versão de 10/06/2026' }));

    expect(await screen.findByText(/Ela não é a atual e não pode ser editada\./)).toBeInTheDocument();
    expect(within(await screen.findByRole('region', { name: 'Estado de saúde bucal' })).getByText('Sim')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Voltar às versões' }));
    expect(screen.getByRole('list', { name: 'Versões da anamnese' })).toBeInTheDocument();
  });

  it('RN-PRO-014: a professional marks the patient version as reviewed', async () => {
    let reviewed = false;
    const fake = renderTab({
      handlers: {
        [`GET /patients/${ID}/anamnesis`]: () =>
          Response.json({ data: reviewed ? { ...WITH_ANAMNESIS, current: { ...PATIENT_VERSION, needs_review: false, may_review: false, reviewed: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-12-09T13:00:00Z' } } } : WITH_ANAMNESIS }),
        [`POST /anamnesis/${PATIENT_VERSION.id}/review`]: () => {
          reviewed = true;

          return Response.json({ data: PATIENT_VERSION });
        },
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: 'Marcar como revisada' }));

    expect(await screen.findByText('Revisada por Dra. Maria Teles em 09/12/2026')).toBeInTheDocument();
    expect(requestsTo(fake.requests, 'POST', `/anamnesis/${PATIENT_VERSION.id}/review`)).toHaveLength(1);
    expect(screen.queryByRole('button', { name: 'Marcar como revisada' })).not.toBeInTheDocument();
  });

  it('D-081: without clinical.write the tab only reads: no new version, no link', async () => {
    renderTab({ keys: [...ALL_KEYS, 'clinical.view'], user: JULIANA, anamnesis: { ...WITH_ANAMNESIS, current: { ...PATIENT_VERSION, may_review: false } } });
    await openTab();

    await screen.findByText('Versão atual de 02/12/2026, pelo paciente (link)');
    expect(screen.queryByRole('tab', { name: 'Preencher nova versão' })).not.toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Link para o paciente responder' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Marcar como revisada' })).not.toBeInTheDocument();
  });
});

describe('RN-PRO-016: the patient link on the tab', () => {
  it('RN-PRO-016: generating shows the URL once, with copy and WhatsApp to the mobile of the record', async () => {
    const writeText = vi.fn(() => Promise.resolve());
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    let issued = false;
    const fake = renderTab({
      handlers: {
        [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { ...WITH_ANAMNESIS, link: issued ? { id: ISSUED.id, issued_at: ISSUED.issued_at, expires_at: ISSUED.expires_at, expired: false } : null } }),
        [`POST /patients/${ID}/anamnesis-links`]: () => {
          issued = true;

          return Response.json({ data: ISSUED }, { status: 201 });
        },
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: 'Gerar link' }));

    expect(await screen.findByLabelText('Link de Mariana, vale até 12/12/2026 às 10:00')).toHaveValue(ISSUED.url);
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/patients/${ID}/anamnesis-links`)[0])).toEqual({ send_email: false });
    const whatsapp = screen.getByRole('link', { name: 'Abrir no WhatsApp' });
    expect(whatsapp.getAttribute('href')).toContain('https://wa.me/5511987654321?text=');
    expect(decodeURIComponent(whatsapp.getAttribute('href') ?? '')).toContain(ISSUED.url);
    await userEvent.click(screen.getByRole('button', { name: 'Copiar link' }));
    expect(writeText).toHaveBeenCalledWith(ISSUED.url);
    expect(await screen.findByRole('button', { name: 'Link copiado' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Gerar outro link' })).toBeInTheDocument();
  });

  it('RN-PRO-016: generating and sending by e-mail says where it went', async () => {
    let issued = false;
    const fake = renderTab({
      handlers: {
        [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { ...WITH_ANAMNESIS, link: issued ? { id: ISSUED.id, issued_at: ISSUED.issued_at, expires_at: ISSUED.expires_at, expired: false } : null } }),
        [`POST /patients/${ID}/anamnesis-links`]: () => {
          issued = true;

          return Response.json({ data: { ...ISSUED, emailed_to: 'mariana.lopes@exemplo.com' } }, { status: 201 });
        },
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: 'Gerar e enviar para mariana.lopes@exemplo.com' }));

    expect(await screen.findByText('Link enviado para mariana.lopes@exemplo.com.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/patients/${ID}/anamnesis-links`)[0])).toEqual({ send_email: true });
  });

  it('RN-NOT-006: when the e-mail does not go out, the link stays on the screen to copy or open in WhatsApp', async () => {
    let issued = false;
    renderTab({
      handlers: {
        [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { ...WITH_ANAMNESIS, link: issued ? { id: ISSUED.id, issued_at: ISSUED.issued_at, expires_at: ISSUED.expires_at, expired: false } : null } }),
        [`POST /patients/${ID}/anamnesis-links`]: () => {
          issued = true;

          return Response.json({ data: { ...ISSUED, emailed_to: null, email_failed: true } }, { status: 201 });
        },
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: 'Gerar e enviar para mariana.lopes@exemplo.com' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('O link foi criado, mas o e-mail não saiu. Copie o link ou abra no WhatsApp.');
    expect(screen.getByRole('button', { name: 'Copiar link' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Abrir no WhatsApp' })).toBeInTheDocument();
    expect(screen.queryByText(/Link enviado para/)).not.toBeInTheDocument();
  });

  it('RN-PRO-016: without e-mail on the record there is no e-mail button, and the refusal is shown', async () => {
    renderTab({
      record: { ...MARIANA_RECORD, email: null, mobile: null },
      handlers: {
        [`POST /patients/${ID}/anamnesis-links`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Dados inválidos.', [{ field: 'send_email', code: 'ANAMNESIS_LINK_EMAIL_MISSING', message: 'O paciente não tem e-mail no cadastro.' }]),
      },
    });
    await openTab();

    expect(await screen.findByRole('button', { name: 'Gerar link' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Gerar e enviar/ })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Gerar link' }));
    expect(await screen.findByText('O paciente não tem e-mail no cadastro.')).toBeInTheDocument();
  });

  it('RN-PRO-017: an open link shows until when it is valid and can be cancelled', async () => {
    const fake = renderTab({
      anamnesis: { ...WITH_ANAMNESIS, link: { id: ISSUED.id, issued_at: ISSUED.issued_at, expires_at: ISSUED.expires_at, expired: false } },
      handlers: { [`POST /anamnesis-links/${ISSUED.id}/revoke`]: () => new Response(null, { status: 204 }) },
    });
    await openTab();

    expect(await screen.findByText(/Link enviado em 09\/12\/2026 às 10:00, vale até 12\/12\/2026 às 10:00\./)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Abrir no WhatsApp' })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Cancelar o link' }));

    await vi.waitFor(() => expect(requestsTo(fake.requests, 'POST', `/anamnesis-links/${ISSUED.id}/revoke`)).toHaveLength(1));
  });

  it('RN-PRO-016: a link past its validity says when it expired', async () => {
    renderTab({ anamnesis: { ...WITH_ANAMNESIS, link: { id: ISSUED.id, issued_at: ISSUED.issued_at, expires_at: ISSUED.expires_at, expired: true } } });
    await openTab();

    expect(await screen.findByText('O último link venceu em 12/12/2026 às 10:00 sem resposta.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Gerar link' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Cancelar o link' })).not.toBeInTheDocument();
  });

  it('D-081: the WhatsApp number gets the country code once', () => {
    expect(whatsappNumber('11987654321')).toBe('5511987654321');
    expect(whatsappNumber('(11) 3456-7890')).toBe('551134567890');
    expect(whatsappNumber('5511987654321')).toBe('5511987654321');
  });
});
